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

namespace Alto\Image\Driver\Vips;

use Alto\Image\Color;
use Alto\Image\Driver\Capabilities;
use Alto\Image\Driver\DriverInterface;
use Alto\Image\Driver\Encoding;
use Alto\Image\Driver\Plan;
use Alto\Image\Driver\Support;
use Alto\Image\Effort;
use Alto\Image\Exception\CorruptImageException;
use Alto\Image\Exception\DriverException;
use Alto\Image\Exception\LimitExceededException;
use Alto\Image\Exception\UnmeasurableException;
use Alto\Image\Format;
use Alto\Image\Internal\QualitySearch;
use Alto\Image\Limits;
use Alto\Image\Metadata;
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
use Jcupitt\Vips\Config;
use Jcupitt\Vips\ForeignKeep;
use Jcupitt\Vips\Image;
use Jcupitt\Vips\VipsOperation;

/**
 * Processes negotiated image plans with libvips through PHP FFI.
 *
 * @author Simon André <smn.andre@gmail.com>
 */
final class VipsDriver implements DriverInterface
{
    private ?Capabilities $capabilities = null;
    private readonly VipsPipeline $pipeline;

    /**
     * @var array{list<Format>, list<Format>}|null
     */
    private static ?array $formats = null;

    /**
     * @var array<string, bool>
     */
    private static array $readCache = [];

    /**
     * @var array<string, bool>
     */
    private static array $writeCache = [];

    /**
     * @var array<string, bool>
     */
    private static array $writeProbed = [];

    private static ?int $cacheMaxMem = null;

    public function __construct()
    {
        $this->pipeline = new VipsPipeline();
    }

    public static function isAvailable(): bool
    {
        if (!\extension_loaded('ffi') || !class_exists(Image::class)) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        // @codeCoverageIgnoreStart
        try {
            return '' !== Config::version() && Config::atLeast(8, 15);
        } catch (\Throwable) {
            return false;
        }
        // @codeCoverageIgnoreEnd
    }

    public function name(): string
    {
        return 'vips';
    }

    public function capabilities(): Capabilities
    {
        return $this->capabilities ??= $this->probe();
    }

    public function supports(OperationInterface $operation): Support
    {
        return match (true) {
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
            $operation instanceof Blur,
            $operation instanceof Escape => Support::Exact,

            $operation instanceof Rotate => $operation->isQuarterTurn() ? Support::Exact : Support::Approximate,
            $operation instanceof Sharpen,
            $operation instanceof Adjust,
            $operation instanceof Tint => Support::Approximate,

            $operation instanceof IccConvert => $this->supportsIccConvert($operation),

            default => Support::No,
        };
    }

    public function canDecode(Format $format): Support
    {
        if (!self::reads($format)) {
            return Support::No;
        }

        if ($format->isVector() || $format->supportsAnimation()) {
            return Support::Approximate;
        }

        return Support::Exact;
    }

    public function canEncode(Encoding $encoding, ?\Alto\Image\Metadata $source = null): Support
    {
        $format = $encoding->format;

        if (null !== $format && !self::writes($format, true)) {
            return Support::No;
        }

        $support = Support::Exact;

        if (null !== $source && $source->frames > 1) {
            $support = Support::Approximate;
        }

        if (Effort::Balanced !== $encoding->effort && null !== $format && !\in_array($format, [
            Format::Png,
            Format::Webp,
            Format::Avif,
            Format::Heic,
            Format::Gif,
            Format::Jxl,
        ], true)) {
            $support = $support->and(Support::Approximate);
        }

        return $support;
    }

    public function process(Plan $plan): array
    {
        $frames = $plan->source->metadata()->frames;

        if ($frames > $plan->limits->maxFrames) {
            throw LimitExceededException::frames($frames, $plan->limits->maxFrames, $plan->source->origin());
        }

        $master = null;
        $transformed = [];
        $details = [];
        $results = [];

        foreach (array_keys($plan->requests) as $index) {
            if ($plan->isPassThrough($index)) {
                $results[] = $plan->source->contents();
                $plan->onOutput?->__invoke($index, $plan->input, [], true);

                continue;
            }

            $master ??= $this->decode($plan);

            try {
                $signature = $plan->requests[$index]->transform->signature();
            } catch (UnmeasurableException) {
                $signature = 'output:' . $index;
            }

            if (!isset($transformed[$signature])) {
                [$transformed[$signature], $notes] = $this->pipeline->run($master, $plan->operations($index), $plan->limits);
                if (null !== $plan->onOutput) {
                    $details[$signature] = $notes;
                }
            }

            $results[] = $this->render($plan, $index, $transformed[$signature], $details[$signature] ?? []);
        }

        return $results;
    }

    /**
     * @param array<int, string> $notes keyed by operation index
     */
    private function render(Plan $plan, int $index, Image $image, array $notes): string
    {
        $spec = $plan->requests[$index];
        $expected = $plan->outputs[$index];
        $actual = $this->pipeline->size($image);

        if ($spec->transform->isMeasurable() && !$actual->equals($expected->size)) {
            // @codeCoverageIgnoreStart
            throw DriverException::failed('vips', 'checking its own work', \sprintf(
                'The plan projected %s and the pipeline produced %s for "%s". That is a bug in this driver.',
                $expected->size,
                $actual,
                $spec,
            ));
            // @codeCoverageIgnoreEnd
        }

        $plan->limits->checkOutput($expected, $plan->source->origin() . ' projected output');

        $encoding = $spec->encoding->resolve($plan->input->format);
        $format = $encoding->formatOr($plan->input->format);
        $carriesAlpha = $spec->transform->estimate($plan->input)->hasAlpha;

        $bytes = $this->encode($image, $encoding, $format, $carriesAlpha);
        $plan->onOutput?->__invoke($index, $expected->with(size: $actual, frames: 1), $notes, false);

        return $bytes;
    }

    private function decode(Plan $plan): Image
    {
        $this->applyResourcePolicy($plan->limits);

        [$bufferLoader, $fileLoader] = self::loadersFor($plan->input->format);
        $options = ['access' => 'random', 'fail_on' => $plan->limits->failOn->value];

        if (null === $bufferLoader && null === $fileLoader) {
            throw new DriverException(\sprintf(
                "This libvips has no loader for %s.\n"
                . "  Run vendor/bin/image doctor for the available formats.",
                $plan->input->format->value,
            ));
        }

        try {
            if (null !== $bufferLoader) {
                $decoded = VipsOperation::call($bufferLoader, null, [$plan->source->contents()], $options);
            } else {
                $decoded = $this->readThroughTemporaryFile($plan, (string) $fileLoader, $options);
            }
        } catch (\Throwable $error) {
            $lower = strtolower($error->getMessage());

            if (str_contains($lower, 'operation not found')
                || str_contains($lower, 'no loader')
                || str_contains($lower, 'not supported')
                || str_contains($lower, 'unable to load')
                || str_contains($lower, 'unknown format')
            ) {
                // @codeCoverageIgnoreStart
                throw DriverException::failed('vips', 'loading ' . $plan->input->format->value, $error->getMessage());
                // @codeCoverageIgnoreEnd
            }

            throw CorruptImageException::unreadableHeader($plan->source->origin() . ': ' . $error->getMessage());
        }

        if (!$decoded instanceof Image) {
            // @codeCoverageIgnoreStart
            throw DriverException::failed('vips', 'loading ' . $plan->input->format->value, 'The loader did not return an image.');
            // @codeCoverageIgnoreEnd
        }

        $image = $decoded;

        $plan->limits->check(
            new Metadata(new Size($image->width, $image->height), $plan->input->format, $image->hasAlpha()),
            $plan->source->origin() . ' decoded raster',
        );

        $orientation = $plan->source->metadata()->orientation;

        if (1 === $orientation) {
            return $image;
        }

        // @codeCoverageIgnoreStart
        try {
            return self::operationExists('autorot')
                ? $image->autorot()
                : $this->pipeline->orient($image, $orientation);
        } catch (\Throwable $error) {
            throw DriverException::failed('vips', 'applying the EXIF orientation', $error->getMessage());
        }
        // @codeCoverageIgnoreEnd
    }

    private function encode(Image $image, Encoding $encoding, Format $format, bool $carriesAlpha): string
    {
        if ($image->hasAlpha() && (!$format->supportsAlpha() || !$carriesAlpha)) {
            $image = $this->pipeline->flatten($image, Color::WHITE);
        }

        if (null === $encoding->maxBytes || !$format->isLossy() || $encoding->lossless) {
            $bytes = $this->write($image, $format, $encoding, $encoding->qualityFor($format));

            if (null !== $encoding->maxBytes && \strlen($bytes) > $encoding->maxBytes) {
                throw DriverException::failed('vips', 'encoding within the byte ceiling', \sprintf(
                    '%s is %d bytes, exceeding the %d byte ceiling',
                    $format->value,
                    \strlen($bytes),
                    $encoding->maxBytes,
                ));
            }

            return $bytes;
        }

        // @codeCoverageIgnoreStart
        try {
            $image = $image->copyMemory();
        } catch (\Throwable $error) {
            throw DriverException::failed('vips', 'materialising the render pipeline', $error->getMessage());
        }
        // @codeCoverageIgnoreEnd

        [$bytes, $quality, $met] = QualitySearch::under(
            $encoding->maxBytes,
            $encoding->qualityFor($format),
            fn(int $q): string => $this->write($image, $format, $encoding, $q),
        );

        if (!$met) {
            throw DriverException::failed('vips', 'encoding within the byte ceiling', \sprintf(
                'could not reach %d bytes: %s at quality %d is %d bytes, and going lower stops being the same picture',
                $encoding->maxBytes,
                $format->value,
                $quality,
                \strlen($bytes),
            ));
        }

        return $bytes;
    }

    private function write(Image $image, Format $format, Encoding $encoding, int $quality): string
    {
        try {
            $bytes = $image->writeToBuffer(
                self::suffix($format),
                $this->optionsFor($format, $encoding, $quality),
            );
        } catch (\Throwable $error) {
            throw DriverException::failed('vips', 'encoding to ' . $format->value, $error->getMessage());
        }

        if ('' === $bytes) {
            // @codeCoverageIgnoreStart
            throw DriverException::failed('vips', 'encoding to ' . $format->value, 'The encoder produced nothing.');
            // @codeCoverageIgnoreEnd
        }

        return $bytes;
    }

    /**
     * @return array{?string, ?string}
     */
    private static function loadersFor(Format $format): array
    {
        [$buffer, $file] = match ($format) {
            Format::Jpeg => ['jpegload_buffer', 'jpegload'],
            Format::Png => ['pngload_buffer', 'pngload'],
            Format::Webp => ['webpload_buffer', 'webpload'],
            Format::Avif, Format::Heic => ['heifload_buffer', 'heifload'],
            Format::Tiff => ['tiffload_buffer', 'tiffload'],
            Format::Gif => ['gifload_buffer', 'gifload'],
            Format::Bmp => ['bmpload_buffer', 'bmpload'],
            Format::Svg => ['svgload_buffer', 'svgload'],
            Format::Jxl => ['jxlload_buffer', 'jxlload'],
        };

        return [
            self::operationExists($buffer) ? $buffer : null,
            self::operationExists($file) ? $file : null,
        ];
    }

    /**
     * libvips parses "[...]" as inline loader options. Append [] to force
     * option-neutral parsing for trusted filesystem paths.
     */
    private function neutralizePath(string $path): string
    {
        return $path . '[]';
    }

    /**
     * @param array<string, string> $options
     */
    private function readThroughTemporaryFile(Plan $plan, string $loader, array $options): Image
    {
        $path = tempnam(sys_get_temp_dir(), 'alto-vips-');

        if (false === $path) {
            // @codeCoverageIgnoreStart
            throw DriverException::failed('vips', 'reading the source', 'Could not allocate a temporary file.');
            // @codeCoverageIgnoreEnd
        }

        if (false === file_put_contents($path, $plan->source->contents())) {
            // @codeCoverageIgnoreStart
            @unlink($path);

            throw DriverException::failed('vips', 'reading the source', 'Could not stage source bytes for decode.');
            // @codeCoverageIgnoreEnd
        }

        try {
            $decoded = VipsOperation::call($loader, null, [$this->neutralizePath($path)], $options);
        } finally {
            @unlink($path);
        }

        // @codeCoverageIgnoreStart
        if (!$decoded instanceof Image) {
            throw DriverException::failed('vips', 'reading the source', 'The loader did not return an image.');
        }
        return $decoded;
        // @codeCoverageIgnoreEnd
    }

    private function applyResourcePolicy(Limits $limits): void
    {
        $pixels = $limits->maxPixels > intdiv(\PHP_INT_MAX, 8)
            ? \PHP_INT_MAX
            : $limits->maxPixels * 8;
        $target = min(512 * 1024 * 1024, max(64 * 1024 * 1024, $pixels));

        if (self::$cacheMaxMem === $target) {
            return;
        }

        Config::cacheSetMaxMem($target);
        self::$cacheMaxMem = $target;
    }

    /**
     * @return array<string, int|bool|string>
     */
    private function optionsFor(Format $format, Encoding $encoding, int $quality): array
    {
        $options = [
            'keep' => match ($encoding->metadata) {
                MetadataPolicy::Strip => ForeignKeep::NONE,
                MetadataPolicy::ColorProfile => ForeignKeep::ICC,
                MetadataPolicy::Keep => ForeignKeep::ALL,
            },
        ];

        if ($format->isLossy() && !$encoding->lossless) {
            $options['Q'] = $quality;
        }

        match ($format) {
            Format::Jpeg => $options += [
                'interlace' => $encoding->progressive,
                'optimize_coding' => Effort::Best === $encoding->effort,
            ],
            Format::Png => $options += [
                'compression' => $encoding->effort->compression(),
            ],
            Format::Webp => $options += [
                'lossless' => $encoding->lossless,
                'effort' => $this->webpEffort($encoding->effort),
            ],
            Format::Avif => $options += [
                'compression' => 'av1',
                'lossless' => $encoding->lossless,
                'effort' => $this->heifEffort($encoding->effort),
            ],
            Format::Heic => $options += [
                'compression' => 'hevc',
                'lossless' => $encoding->lossless,
                'effort' => $this->heifEffort($encoding->effort),
            ],
            Format::Tiff => null,
            Format::Gif => $options += [
                'effort' => $this->quantisationEffort($encoding->effort),
            ],
            Format::Bmp => null,
            Format::Jxl => $options += [
                'lossless' => $encoding->lossless,
                'effort' => $this->quantisationEffort($encoding->effort),
            ],
            Format::Svg => null,
        };

        return $options;
    }

    private function webpEffort(Effort $effort): int
    {
        return match ($effort) {
            Effort::Fast => 1,
            Effort::Balanced => 4,
            Effort::Best => 6,
        };
    }

    private function heifEffort(Effort $effort): int
    {
        return match ($effort) {
            Effort::Fast => 1,
            Effort::Balanced => 4,
            Effort::Best => 9,
        };
    }

    private function quantisationEffort(Effort $effort): int
    {
        return match ($effort) {
            Effort::Fast => 3,
            Effort::Balanced => 7,
            Effort::Best => 10,
        };
    }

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
            'libvips ' . Config::version(),
            $reads,
            $writes,
            $this->operationSupport(),
            $this->notes(),
        );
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
            Blur::class => Support::Exact,
            Escape::class => Support::Exact,
            Rotate::class => Support::Approximate,
            Sharpen::class => Support::Approximate,
            Adjust::class => Support::Approximate,
            Tint::class => Support::Approximate,
            IccConvert::class => $this->hasIccTransform() ? Support::Exact : Support::Approximate,
        ];
    }

    /**
     * @return list<string>
     */
    private function notes(): array
    {
        $notes = [
            'animated formats are decoded as a single frame.',
        ];

        if (!$this->hasIccTransform()) {
            // @codeCoverageIgnoreStart
            $notes[] = 'built without icc_transform: file-profile conversion is unavailable.';
            // @codeCoverageIgnoreEnd
        }

        if (!self::reads(Format::Svg)) {
            // @codeCoverageIgnoreStart
            $notes[] = 'built without rsvg support: SVG decode is unavailable.';
            // @codeCoverageIgnoreEnd
        }

        return $notes;
    }

    private function supportsIccConvert(IccConvert $operation): Support
    {
        if (\in_array(strtolower($operation->profile), ['srgb', 'gray', 'grey', 'cmyk'], true)) {
            return Support::Exact;
        }

        // @codeCoverageIgnoreStart
        return $this->hasIccTransform() ? Support::Exact : Support::No;
        // @codeCoverageIgnoreEnd
    }

    private function hasIccTransform(): bool
    {
        return self::operationExists('icc_transform');
    }

    private static function reads(Format $format): bool
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        return self::$readCache[$format->value] ??= self::formatReadable($format);
    }

    private static function writes(Format $format, bool $probe = false): bool
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        $supported = self::$writeCache[$format->value] ??= self::formatWritable($format);

        if ($probe
            && !isset(self::$writeProbed[$format->value])
            && \in_array($format, [Format::Avif, Format::Heic, Format::Bmp], true)
        ) {
            $supported = self::$writeCache[$format->value] = self::probeWritable($format);
            self::$writeProbed[$format->value] = true;
        }

        return $supported;
    }

    /**
     * @return array{list<Format>, list<Format>}
     */
    private static function formats(): array
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return [[], []];
            // @codeCoverageIgnoreEnd
        }

        if (null !== self::$formats) {
            return self::$formats;
        }

        $reads = [];
        $writes = [];

        foreach (Format::cases() as $format) {
            if (self::reads($format)) {
                $reads[] = $format;
            }

            if (self::writes($format, true)) {
                $writes[] = $format;
            }
        }

        return self::$formats = [$reads, $writes];
    }

    private static function formatReadable(Format $format): bool
    {
        return match ($format) {
            Format::Jpeg => self::operationExists('jpegload') || self::operationExists('jpegload_buffer'),
            Format::Png => self::operationExists('pngload') || self::operationExists('pngload_buffer'),
            Format::Webp => self::operationExists('webpload') || self::operationExists('webpload_buffer'),
            Format::Avif, Format::Heic => self::operationExists('heifload') || self::operationExists('heifload_buffer'),
            Format::Tiff => self::operationExists('tiffload') || self::operationExists('tiffload_buffer'),
            Format::Gif => self::operationExists('gifload') || self::operationExists('gifload_buffer'),
            Format::Bmp => self::operationExists('bmpload') || self::operationExists('bmpload_buffer'),
            Format::Svg => self::operationExists('svgload') || self::operationExists('svgload_buffer'),
            Format::Jxl => self::operationExists('jxlload') || self::operationExists('jxlload_buffer'),
        };
    }

    private static function formatWritable(Format $format): bool
    {
        return match ($format) {
            Format::Jpeg => self::operationExists('jpegsave_buffer') || self::operationExists('jpegsave'),
            Format::Png => self::operationExists('pngsave_buffer') || self::operationExists('pngsave'),
            Format::Webp => self::operationExists('webpsave_buffer') || self::operationExists('webpsave'),
            Format::Avif, Format::Heic => self::operationExists('heifsave_buffer') || self::operationExists('heifsave'),
            Format::Tiff => self::operationExists('tiffsave_buffer') || self::operationExists('tiffsave'),
            Format::Gif => self::operationExists('gifsave_buffer') || self::operationExists('gifsave'),
            Format::Bmp => self::operationExists('bmpsave_buffer')
                || self::operationExists('bmpsave')
                || self::operationExists('magicksave_buffer')
                || self::operationExists('magicksave'),
            Format::Jxl => self::operationExists('jxlsave_buffer') || self::operationExists('jxlsave'),
            Format::Svg => false,
        };
    }

    private static function probeWritable(Format $format): bool
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        $options = match ($format) {
            Format::Avif => ['compression' => 'av1'],
            Format::Heic => ['compression' => 'hevc'],
            default => [],
        };

        try {
            Image::black(1, 1)->writeToBuffer(self::suffix($format), $options);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function operationExists(string $operation): bool
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        try {
            VipsOperation::newFromName($operation);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function suffix(Format $format): string
    {
        return '.' . $format->extension();
    }
}
