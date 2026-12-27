<?php

declare(strict_types=1);

/*
 * This file is part of the ALTO library.
 *
 * © 2026-present Simon André
 *
 * For full copyright and license information, please see
 * the LICENSE file distributed with this source code.
 */

namespace Alto\Image\Driver\Gd;

use Alto\Image\Color;
use Alto\Image\Driver\Capabilities;
use Alto\Image\Driver\DriverInterface;
use Alto\Image\Driver\Encoding;
use Alto\Image\Driver\Plan;
use Alto\Image\Driver\Support;
use Alto\Image\Exception\CorruptImageException;
use Alto\Image\Exception\DriverException;
use Alto\Image\Format;
use Alto\Image\Internal\QualitySearch;
use Alto\Image\MetadataPolicy;
use Alto\Image\Operation\Adjust;
use Alto\Image\Operation\Blur;
use Alto\Image\Operation\Crop;
use Alto\Image\Operation\Escape;
use Alto\Image\Operation\Extend;
use Alto\Image\Operation\Flatten;
use Alto\Image\Operation\Flip;
use Alto\Image\Operation\Grayscale;
use Alto\Image\Operation\IccConvert;
use Alto\Image\Operation\Invert;
use Alto\Image\Operation\OperationInterface;
use Alto\Image\Operation\Orient;
use Alto\Image\Operation\Overlay;
use Alto\Image\Operation\Pixelate;
use Alto\Image\Operation\Resize;
use Alto\Image\Operation\Rotate;
use Alto\Image\Operation\Sharpen;
use Alto\Image\Operation\Tint;
use Alto\Image\Operation\Trim;
use Alto\Image\Size;

/**
 * Processes negotiated image plans with the GD extension.
 *
 * @author Simon André <smn.andre@gmail.com>
 */
final class GdDriver implements DriverInterface
{
    private ?Capabilities $capabilities = null;
    private readonly GdPipeline $pipeline;

    public function __construct()
    {
        $this->pipeline = new GdPipeline();
    }

    public static function isAvailable(): bool
    {
        return \extension_loaded('gd');
    }

    public function name(): string
    {
        return 'gd';
    }

    public function capabilities(): Capabilities
    {
        return $this->capabilities ??= $this->probe();
    }

    public function supports(OperationInterface $operation): Support
    {
        return match (true) {
            // Geometry is resolved above this driver, so it executes ten integers.
            $operation instanceof Resize,
            $operation instanceof Crop,
            $operation instanceof Extend,
            $operation instanceof Trim,
            $operation instanceof Flip,
            $operation instanceof Orient,
            $operation instanceof Flatten,
            $operation instanceof Overlay,
            $operation instanceof Grayscale,
            $operation instanceof Invert,
            $operation instanceof Pixelate,
            $operation instanceof Escape,

            // GD uses the same ceil(w|cos| + h|sin|) bounding box as Rotate.
            $operation instanceof Rotate => Support::Exact,

            // imagefilter(IMG_FILTER_GAUSSIAN_BLUR) takes no radius at all, so a
            // sigma is approximated by repeating a fixed 3x3 kernel. This is the
            // case that made Support three-valued: a boolean would force GD to
            // either claim an accuracy it does not have or refuse work it can
            // very nearly do.
            $operation instanceof Blur,
            $operation instanceof Sharpen,
            $operation instanceof Adjust,
            $operation instanceof Tint => Support::Approximate,

            // GD has no concept of a color profile. Answering anything but No
            // here would let a CMYK photograph reach a browser as inverted mud
            // while the library reported success.
            $operation instanceof IccConvert => Support::No,

            default => Support::No,
        };
    }

    public function canDecode(Format $format): Support
    {
        if (!self::reads($format)) {
            return Support::No;
        }

        // GD decodes the first frame and discards the rest, which is a real
        // answer to "can you read this" but not an exact one.
        return Format::Gif === $format || Format::Webp === $format ? Support::Approximate : Support::Exact;
    }

    public function canEncode(Encoding $encoding, ?\Alto\Image\Metadata $source = null): Support
    {
        $format = $encoding->format;

        if (null !== $format && !self::writes($format)) {
            return Support::No;
        }

        // Preserving a profile is a requirement, not an approximation GD can honour.
        if (null !== $source?->icc && $encoding->metadata->keepsProfile()) {
            return Support::No;
        }

        if (MetadataPolicy::Keep === $encoding->metadata) {
            return Support::Approximate;
        }

        if (\Alto\Image\Effort::Balanced !== $encoding->effort && !\in_array($format, [Format::Png, Format::Avif], true)) {
            return Support::Approximate;
        }

        // Lossless is a WebP flag and a PNG default; asking any other format for
        // it gets the nearest thing rather than a refusal.
        if ($encoding->lossless && null !== $format && Format::Webp !== $format && Format::Png !== $format) {
            return Support::Approximate;
        }

        return Support::Exact;
    }

    public function process(Plan $plan): array
    {
        $master = null;
        $results = [];
        $transformedCache = [];
        $details = [];

        $rendering = array_values(array_filter(
            array_keys($plan->requests),
            fn(int $index): bool => !$plan->isPassThrough($index),
        ));

        $groupKeys = [];
        $firstInGroup = [];

        foreach ($rendering as $index) {
            $spec = $plan->requests[$index];
            $key = $spec->transform->contains(Escape::class) ? 'unique:' . $index : $spec->transform->signature();
            $groupKeys[$index] = $key;

            if (!isset($firstInGroup[$key])) {
                $firstInGroup[$key] = $index;
            }
        }

        $lastMasterConsumer = [] === $firstInGroup ? false : max($firstInGroup);
        $this->pipeline->resetCache();

        try {
            foreach (array_keys($plan->requests) as $index) {
                if ($plan->isPassThrough($index)) {
                    $results[] = $plan->source->contents();
                    $plan->onOutput?->__invoke($index, $plan->input, [], true);

                    continue;
                }

                // Decode on the first output that needs pixels and reuse the result.
                $master ??= $this->decode($plan);
                $key = $groupKeys[$index];

                if (!isset($transformedCache[$key])) {
                    $spec = $plan->requests[$index];
                    $expected = $plan->outputs[$index];

                    // The pipeline preserves the shared master until an operation either
                    // detaches into a new raster or genuinely needs a private copy.
                    [$image, $notes] = $this->pipeline->run($master, $plan->operations($index), $index !== $lastMasterConsumer, $plan->limits);

                    $actual = new Size(imagesx($image), imagesy($image));

                    // Enforce the projected size at runtime to prevent silent layout drift.
                    if ($spec->transform->isMeasurable() && !$actual->equals($expected->size)) {
                        // @codeCoverageIgnoreStart
                        throw DriverException::failed('gd', 'checking its own work', \sprintf(
                            'The plan projected %s and the pipeline produced %s for "%s". That is a bug in this driver.',
                            $expected->size,
                            $actual,
                            $spec,
                        ));
                        // @codeCoverageIgnoreEnd
                    }

                    $transformedCache[$key] = $image;
                    if (null !== $plan->onOutput) {
                        $details[$key] = [$actual, $notes];
                    }
                }

                $results[] = $this->encodeOutput($plan, $index, $transformedCache[$key]);
                if (null !== $plan->onOutput) {
                    [$size, $notes] = $details[$key];
                    $metadata = $plan->output($index)->withoutIcc()->with(size: $size, frames: 1, hasMetadata: false);
                    ($plan->onOutput)($index, $metadata, $notes, false);
                }
            }
        } finally {
            $this->pipeline->resetCache();
        }

        return $results;
    }

    private function encodeOutput(Plan $plan, int $index, \GdImage $image): string
    {
        $spec = $plan->requests[$index];

        // The projection determines whether transparent pixels can reach the
        // encoder, avoiding an unnecessary alpha channel or flattening pass.
        $carriesAlpha = $spec->transform->estimate($plan->input)->hasAlpha;

        if (!$carriesAlpha) {
            imagesavealpha($image, false);
        }

        $encoding = $spec->encoding->resolve($plan->input->format);

        return $this->encode(
            $image,
            $encoding,
            $encoding->formatOr($plan->input->format),
            $carriesAlpha,
        );
    }

    private function decode(Plan $plan): \GdImage
    {
        $path = $plan->source->path;

        [$image, $warnings] = $this->quietly(static function () use ($plan, $path): \GdImage|false {
            if (null === $path) {
                return imagecreatefromstring($plan->source->contents());
            }

            return match ($plan->input->format) {
                Format::Jpeg => imagecreatefromjpeg($path),
                Format::Png => imagecreatefrompng($path),
                Format::Webp => imagecreatefromwebp($path),
                Format::Avif => imagecreatefromavif($path),
                Format::Gif => imagecreatefromgif($path),
                Format::Bmp => imagecreatefrombmp($path),
                default => imagecreatefromstring($plan->source->contents()),
            };
        });

        if (false === $image) {
            throw CorruptImageException::unreadableHeader($plan->source->origin());
        }

        $this->judge($warnings, $plan);

        // A palette image cannot hold the intermediate colors a resample
        // produces, so everything is promoted before anything touches it.
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $this->orient($image, $plan->source->metadata()->orientation);
    }

    /**
     * Runs a decode and collects warnings for the resulting exception.
     *
     * GD reports a truncated JPEG as a warning and hands back the rows it did
     * manage to reconstruct, which is a real answer for a thumbnail and a
     * disaster for a print job. Which of those you have is Limits::$failOn.
     *
     * @template T
     *
     * @param \Closure(): T $decode
     *
     * @return array{T, list<string>}
     */
    private function quietly(\Closure $decode): array
    {
        $warnings = [];

        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            return [$decode(), $warnings];
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @param list<string> $warnings
     */
    private function judge(array $warnings, Plan $plan): void
    {
        foreach ($warnings as $warning) {
            if ($plan->limits->failOn->rejects($warning)) {
                throw CorruptImageException::unreadableHeader(\sprintf(
                    '%s: the decoder said "%s", and Limits::$failOn is %s',
                    $plan->source->origin(),
                    trim($warning),
                    $plan->limits->failOn->value,
                ));
            }
        }
    }

    /**
     * Spends the EXIF orientation, which is why Orient the operation is a no-op
     * in the ordinary path: a Plan orients before it projects, so this puts the
     * pixels where the projection already assumed they were.
     */
    private function orient(\GdImage $image, int $orientation): \GdImage
    {
        if (1 === $orientation) {
            return $image;
        }

        // EXIF names each value as a mirror followed by a clockwise rotation, and
        // GD rotates anticlockwise, so every angle here is the complement of the
        // one the tag is named after. 5 is "mirror and 270 clockwise" and 7 is
        // "mirror and 90 clockwise"; getting those two the same way round is the
        // whole reason fixtures/corpus carries all eight.
        $rotation = match ($orientation) {
            3, 4 => 180.0,
            6, 7 => 270.0,
            5, 8 => 90.0,
            default => 0.0,
        };

        if (\in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, \IMG_FLIP_HORIZONTAL);
        }

        if (0.0 === $rotation) {
            return $image;
        }

        $rotated = imagerotate($image, $rotation, 0);

        if (false === $rotated) {
            // @codeCoverageIgnoreStart
            throw DriverException::failed('gd', 'applying the EXIF orientation');
            // @codeCoverageIgnoreEnd
        }

        imagealphablending($rotated, false);
        imagesavealpha($rotated, true);

        return $rotated;
    }

    /**
     * The resolved format is explicit because Encoding::$format may retain the
     * source format.
     *
     * @return string
     */
    private function encode(\GdImage $image, Encoding $encoding, Format $format, bool $carriesAlpha): string
    {
        if (null === $encoding->maxBytes || !$format->isLossy() || $encoding->lossless) {
            $bytes = $this->write($image, $format, $encoding, $encoding->qualityFor($format), $carriesAlpha);

            if (null !== $encoding->maxBytes && \strlen($bytes) > $encoding->maxBytes) {
                throw DriverException::failed('gd', 'encoding within the byte ceiling', \sprintf(
                    '%s is %d bytes, exceeding the %d byte ceiling',
                    $format->value,
                    \strlen($bytes),
                    $encoding->maxBytes,
                ));
            }

            return $bytes;
        }

        [$bytes, $quality, $met] = QualitySearch::under(
            $encoding->maxBytes,
            $encoding->qualityFor($format),
            fn(int $q): string => $this->write($image, $format, $encoding, $q, $carriesAlpha),
        );

        if (!$met) {
            throw DriverException::failed('gd', 'encoding within the byte ceiling', \sprintf(
                'could not reach %d bytes: %s at quality %d is %d bytes, and going lower stops being the same picture',
                $encoding->maxBytes,
                $format->value,
                $quality,
                \strlen($bytes),
            ));
        }

        return $bytes;
    }

    private function write(\GdImage $image, Format $format, Encoding $encoding, int $quality, bool $carriesAlpha): string
    {
        // JPEG and BMP cannot encode alpha. Flatten only sources that may contain
        // transparent pixels and use white as the explicit background.
        if ($carriesAlpha && !$format->supportsAlpha()) {
            $image = $this->flattenForOpaqueFormat($image);
        }

        ob_start();

        try {
            $written = match ($format) {
                Format::Jpeg => imagejpeg($image, null, $quality),
                Format::Png => imagepng($image, null, $encoding->effort->compression()),
                Format::Webp => imagewebp($image, null, $encoding->lossless ? \IMG_WEBP_LOSSLESS : $quality),
                Format::Avif => imageavif($image, null, $encoding->lossless ? -1 : $quality, $encoding->effort->speed()),
                Format::Gif => imagegif($image),
                Format::Bmp => imagebmp($image, null, false),
                // @codeCoverageIgnoreStart
                default => throw DriverException::failed('gd', 'encoding', \sprintf(
                    'It reached %s, which GdDriver::canEncode() should have refused.',
                    $format->value,
                )),
                // @codeCoverageIgnoreEnd
            };

            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (!$written || false === $bytes || '' === $bytes) {
            // @codeCoverageIgnoreStart
            throw DriverException::failed('gd', 'encoding to ' . $format->value, 'The encoder produced nothing.');
            // @codeCoverageIgnoreEnd
        }

        return $bytes;
    }

    private function flattenForOpaqueFormat(\GdImage $image): \GdImage
    {
        $canvas = $this->pipeline->canvas(imagesx($image), imagesy($image), Color::WHITE);
        imagealphablending($canvas, true);
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imagealphablending($canvas, false);

        return $canvas;
    }

    /**
     * What gd_info() said, read once.
     *
     * Negotiation asks these two questions on every render, so neither of them
     * may go through capabilities(): building the whole table is what a doctor
     * run is for, not what a web request should pay for.
     *
     * @var array<string, bool>|null
     */
    private static ?array $info = null;

    private static function reads(Format $format): bool
    {
        return \in_array($format, self::formats()[0], true);
    }

    private static function writes(Format $format): bool
    {
        return \in_array($format, self::formats()[1], true);
    }

    /**
     * @return array{list<Format>, list<Format>} what this libgd reads and writes
     */
    private static function formats(): array
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return [[], []];
            // @codeCoverageIgnoreEnd
        }

        if (null === self::$info) {
            $flags = [];

            foreach (gd_info() as $key => $value) {
                $flags[(string) $key] = true === $value;
            }

            self::$info = $flags;
        }

        $reads = [];
        $writes = [];

        foreach ([
            'JPEG Support' => Format::Jpeg,
            'PNG Support' => Format::Png,
            'GIF Read Support' => Format::Gif,
            'WebP Support' => Format::Webp,
            'AVIF Support' => Format::Avif,
            'BMP Support' => Format::Bmp,
        ] as $key => $format) {
            if (self::$info[$key] ?? false) {
                $reads[] = $format;

                if (Format::Gif !== $format || (self::$info['GIF Create Support'] ?? false)) {
                    $writes[] = $format;
                }
            }
        }

        return [$reads, $writes];
    }

    /**
     * Probes the formats supported by the installed libgd build.
     */
    private function probe(): Capabilities
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return Capabilities::missing($this->name());
            // @codeCoverageIgnoreEnd
        }

        [$reads, $writes] = self::formats();

        return new Capabilities(
            $this->name(),
            'libgd ' . self::version(gd_info()),
            $reads,
            $writes,
            $this->operationSupport(),
            $this->notes(),
        );
    }

    /**
     * @param array<array-key, mixed> $info what gd_info() hands back
     */
    private static function version(array $info): string
    {
        $version = $info['GD Version'] ?? null;

        return \is_string($version) ? $version : 'unknown';
    }

    /**
     * @return array<class-string<OperationInterface>, Support>
     */
    private function operationSupport(): array
    {
        return [
            Resize::class => Support::Exact,
            Crop::class => Support::Exact,
            Extend::class => Support::Exact,
            Trim::class => Support::Exact,
            Flip::class => Support::Exact,
            Orient::class => Support::Exact,
            Flatten::class => Support::Exact,
            Overlay::class => Support::Exact,
            Grayscale::class => Support::Exact,
            Invert::class => Support::Exact,
            Pixelate::class => Support::Exact,
            Escape::class => Support::Exact,
            Rotate::class => Support::Exact,
            Blur::class => Support::Approximate,
            Sharpen::class => Support::Approximate,
            Adjust::class => Support::Approximate,
            Tint::class => Support::Approximate,
            IccConvert::class => Support::No,
        ];
    }

    /**
     * @return list<string>
     */
    private function notes(): array
    {
        $notes = ['no HEIC, TIFF, SVG or animated WebP support.'];

        if (self::isLinkedExternally()) {
            $notes[] = 'linked EXTERNALLY: pixel buffers use plain malloc and escape memory_limit entirely. '
                . 'Limits::maxPixels is your only decompression-bomb guard.';
        }

        return $notes;
    }

    /**
     * Whether this build uses the system libgd rather than the one bundled with PHP.
     *
     * It matters because the bundled build allocates through PHP and the external
     * one does not, so on the external build a 48 MB pixel buffer reports as
     * 2 MB and a 64 MB memory_limit does not stop it.
     */
    public static function isLinkedExternally(): bool
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        // The bundled libgd reports a version string of the form "bundled (2.1.0 compatible)".
        return !str_contains(self::version(gd_info()), 'bundled');
    }
}
