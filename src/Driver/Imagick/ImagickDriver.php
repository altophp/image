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

namespace Alto\Image\Driver\Imagick;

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
use Alto\Image\Format;
use Alto\Image\Internal\QualitySearch;
use Alto\Image\Limits;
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
use Alto\Image\Operation\Placement;
use Alto\Image\Operation\Resize;
use Alto\Image\Operation\Rotate;
use Alto\Image\Operation\Sharpen;
use Alto\Image\Operation\Solvable;
use Alto\Image\Operation\Tint;
use Alto\Image\Operation\Trim;
use Alto\Image\Size;

/**
 * Processes negotiated image plans with the Imagick extension.
 *
 * @author Simon André <smn.andre@gmail.com>
 */
final class ImagickDriver implements DriverInterface
{
    private ?Capabilities $capabilities = null;
    private readonly ImagickPipeline $pipeline;

    public function __construct()
    {
        $this->pipeline = new ImagickPipeline();
    }

    public static function isAvailable(): bool
    {
        return \extension_loaded('imagick') && class_exists(\Imagick::class);
    }

    public function name(): string
    {
        return 'imagick';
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
            $operation instanceof Tint,
            $operation instanceof Escape,

            // The parameters these carry are the parameters ImageMagick takes,
            // which is exactly what GD cannot say about the same three.
            $operation instanceof Blur,
            $operation instanceof Sharpen,
            $operation instanceof Adjust => Support::Exact,

            $operation instanceof IccConvert => $this->hasLcms() ? Support::Exact : Support::No,

            // ImageMagick's rotation bounding box is its own, and this driver
            // conforms it to the projection. Exact for quarter turns, a pixel or
            // two of edge for anything else.
            $operation instanceof Rotate => $operation->isQuarterTurn() ? Support::Exact : Support::Approximate,

            default => Support::No,
        };
    }

    /**
     * Avoids querying the full coder registry during normal negotiation.
     *
     * Unsupported builds fail during decode. capabilities() performs the full
     * probe for diagnostics.
     */
    public function canDecode(Format $format): Support
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return Support::No;
            // @codeCoverageIgnoreEnd
        }

        // Vectors are rasterised at their declared size only. Animated rasters
        // are coalesced and transformed frame by frame.
        return $format->isVector() ? Support::Approximate : Support::Exact;
    }

    public function canEncode(Encoding $encoding, ?\Alto\Image\Metadata $source = null): Support
    {
        $format = $encoding->format;

        if ($encoding->lossless && null !== $format && Format::Webp !== $format) {
            return Support::No;
        }

        if (null !== $format && ($format->isVector() || !$this->writesFormat($format))) {
            return Support::No;
        }

        // ImageMagick does not provide a reliable AVIF or HEIC effort option.
        // Report non-default effort as approximate instead of ignoring it.
        if (Effort::Balanced !== $encoding->effort && !\in_array($format, [Format::Png, Format::Webp], true)) {
            return Support::Approximate;
        }

        return Support::Exact;
    }

    public function process(Plan $plan): array
    {
        return ResourcePolicy::withFrameLimit($plan->limits, fn(): array => $this->processWithinFrameLimit($plan));
    }

    /**
     * @return list<string>
     */
    private function processWithinFrameLimit(Plan $plan): array
    {
        if ($plan->input->format->supportsAnimation()) {
            $probe = new \Imagick();

            try {
                if (null !== $plan->source->path) {
                    $probe->pingImage($plan->source->path);
                } else {
                    $probe->pingImageBlob($plan->source->contents());
                }
                $this->checkFrames($probe, $plan);
            } catch (\ImagickException $error) {
                $this->throwReadError($plan, $error);
            } finally {
                $probe->clear();
            }
        }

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
        $lastInGroup = [];

        foreach ($rendering as $index) {
            $spec = $plan->requests[$index];
            $encoding = $spec->encoding->resolve($plan->input->format);
            $format = $encoding->formatOr($plan->input->format);
            $key = ($spec->transform->contains(Escape::class) ? 'unique:' . $index : $spec->transform->signature())
                . ':' . ($format->supportsAnimation() ? 'anim' : 'still');
            $groupKeys[$index] = $key;
            $firstInGroup[$key] ??= $index;
            $lastInGroup[$key] = $index;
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

                $master ??= $this->decode($plan);
                $key = $groupKeys[$index];
                $spec = $plan->requests[$index];
                $encoding = $spec->encoding->resolve($plan->input->format);
                $format = $encoding->formatOr($plan->input->format);

                if (!isset($transformedCache[$key])) {
                    $expected = $plan->outputs[$index];
                    $isLastMasterConsumer = $index === $lastMasterConsumer;
                    $image = $isLastMasterConsumer ? $master : clone $master;

                    if ($image->getNumberImages() > 1 && !$format->supportsAnimation()) {
                        $image->setFirstIterator();
                        $first = $image->getImage();
                        if ($image !== $master) {
                            $image->clear();
                        }
                        $image = $first;
                    }

                    try {
                        [$transformed, $notes] = $this->transform($image, $plan->operations($index), $plan->limits);
                        $actual = $this->pipeline->size($transformed);

                        if ($spec->transform->isMeasurable() && !$actual->equals($expected->size)) {
                            // @codeCoverageIgnoreStart
                            throw DriverException::failed('imagick', 'checking its own work', \sprintf(
                                'The plan projected %s and the pipeline produced %s for "%s". That is a bug in this driver.',
                                $expected->size,
                                $actual,
                                $spec,
                            ));
                            // @codeCoverageIgnoreEnd
                        }

                        $transformedCache[$key] = $transformed;
                        if (null !== $plan->onOutput) {
                            $details[$key] = [$actual, $notes];
                        }
                    } catch (\Throwable $error) {
                        if ($image !== $master) {
                            $image->clear();
                        }

                        throw $error;
                    }
                }

                $isLastUse = $index === $lastInGroup[$key];
                $cached = $transformedCache[$key];
                $toEncode = $isLastUse ? $cached : clone $cached;

                if ($isLastUse) {
                    unset($transformedCache[$key]);
                }

                try {
                    // Remove alpha only when the projection guarantees that no transparent
                    // pixels can reach the encoder.
                    $carriesAlpha = $spec->transform->estimate($plan->input)->hasAlpha;
                    $results[] = $this->encode($toEncode, $encoding, $format, $carriesAlpha);
                    if (null !== $plan->onOutput) {
                        [$size, $notes] = $details[$key];
                        $metadata = $plan->output($index)->with(size: $size, frames: $toEncode->getNumberImages());
                        ($plan->onOutput)($index, $metadata, $notes, false);
                    }
                } finally {
                    if ($toEncode !== $master) {
                        $toEncode->clear();
                    }
                }
            }
        } finally {
            $this->pipeline->resetCache();

            foreach ($transformedCache as $cached) {
                if ($cached !== $master) {
                    $cached->clear();
                }
            }
            $master?->clear();
        }

        return $results;
    }

    private function checkFrames(\Imagick $image, Plan $plan): void
    {
        $count = $image->getNumberImages();

        if ($count > $plan->limits->maxFrames) {
            throw LimitExceededException::frames($count, $plan->limits->maxFrames, $plan->source->origin());
        }
    }

    private function decode(Plan $plan): \Imagick
    {
        ResourcePolicy::apply($plan->limits);

        $placements = $this->firstPlacements($plan);
        $hint = ShrinkOnLoad::hint(
            $plan->input,
            $placements,
            fn(Size $decoded): bool => $this->preservesGeometry($plan, $decoded),
        );
        $image = $this->read($plan, $hint);

        // Trust nothing about a decoder's idea of "about this size". If the rung
        // it picked is smaller than the geometry needs, the resize would clamp
        // and produce a box the header already promised would be bigger. If it
        // is another rung than the one asked for, the resize may round to another
        // size than the plan promised. Either way the shrink is thrown away and
        // the file is read again in full.
        if (null !== $hint && ($this->tooSmall($image, $placements) || !$this->preservesGeometry($plan, $this->decodedSize($image, $plan)))) {
            // @codeCoverageIgnoreStart
            $image->clear();
            $image = $this->read($plan, null);
            // @codeCoverageIgnoreEnd
        }

        $this->checkFrames($image, $plan);

        // Coalescing turns frame-local rectangles into full canvases before the
        // same transform is applied to every frame.
        if ($image->getNumberImages() > 1) {
            $coalesced = $image->coalesceImages();
            $image->clear();
            $image = $coalesced;
        }

        // The Plan already oriented the metadata, so this puts the pixels where
        // the projection assumed they were, then spends the tag.
        foreach ($image as $frame) {
            $this->orient($frame, $plan->source->metadata()->orientation);
            $frame->setImagePage(0, 0, 0, 0);
        }

        $image->setFirstIterator();

        // jpeg:size decodes to at least the hint, never exactly it, so whatever
        // came back is now the truth the pipeline resizes from.
        return $image;
    }

    /**
     * @param list<OperationInterface> $operations
     *
     * @return array{\Imagick, array<int, string>} notes keyed by operation index
     */
    private function transform(\Imagick $image, array $operations, Limits $limits): array
    {
        if ($image->getNumberImages() <= 1) {
            return $this->pipeline->run($image, $operations, $limits);
        }

        $sequence = new \Imagick();
        $iterations = $image->getImageIterations();
        $notes = [];

        foreach ($image as $source) {
            $delay = $source->getImageDelay();
            $dispose = $source->getImageDispose();
            $ticks = $source->getImageTicksPerSecond();
            $frame = $source->getImage();
            [$frame, $frameNotes] = $this->pipeline->run($frame, $operations, $limits);
            $frame->setImageDelay($delay);
            $frame->setImageDispose($dispose);
            $frame->setImageTicksPerSecond($ticks);
            $sequence->addImage($frame);
            $frame->clear();
            $notes += $frameNotes;
        }

        $image->clear();
        $sequence->setFirstIterator();
        $sequence->setImageIterations($iterations);

        return [$sequence, $notes];
    }

    /**
     * Spends the EXIF orientation, in eight explicit steps.
     *
     * Not autoOrientImage(), which several shipped builds of the extension do
     * not have, including the one this was written against. Eight lines beat a
     * feature test and a fallback, and they read the same way the GD driver's
     * eight do, which is how a reviewer can check that the two agree.
     */
    private function orient(\Imagick $image, int $orientation): void
    {
        if (1 === $orientation) {
            return;
        }

        // rotateImage() measures clockwise, which is the same direction EXIF
        // names its values in, so unlike the GD driver these angles are literal.
        if (\in_array($orientation, [2, 4, 5, 7], true)) {
            $image->flopImage();
        }

        $degrees = match ($orientation) {
            3, 4 => 180.0,
            5, 8 => 270.0,
            6, 7 => 90.0,
            default => 0.0,
        };

        if (0.0 !== $degrees) {
            $image->rotateImage($this->pipeline->pixel(Color::BLACK), $degrees);
        }

        if (\defined(\Imagick::class . '::ORIENTATION_TOPLEFT')) {
            $image->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
        }
    }

    /**
     * @throws CorruptImageException
     */
    private function read(Plan $plan, ?string $hint): \Imagick
    {
        $image = new \Imagick();

        if (null !== $hint) {
            // Before readImage(), which is the entire point. After it, libjpeg
            // has already reconstructed every DCT block and the option is inert.
            $image->setOption('jpeg:size', $hint);
        }

        try {
            if (null !== $plan->source->path) {
                $image->readImage($plan->source->path);
            } else {
                $image->readImageBlob($plan->source->contents(), $plan->source->origin());
            }
        } catch (\ImagickException $error) {
            $image->clear();

            $this->throwReadError($plan, $error);
        }

        return $image;
    }

    private function throwReadError(Plan $plan, \ImagickException $error): never
    {
        if (str_contains(strtolower($error->getMessage()), 'list length exceeds limit')) {
            throw new LimitExceededException('ImageMagick rejected the sequence at its native frame limit: ' . $error->getMessage(), 0, $error);
        }

        // canDecode() answered optimistically to keep queryFormats() off the
        // hot path, so this is where a build that really cannot read the
        // format has to say so, and say where the true list is.
        if (!$this->writesFormat($plan->input->format) && !$this->knowsFormat($plan->input->format)) {
            throw new DriverException(\sprintf(
                "This ImageMagick has no coder for %s.\n"
                . "  Run vendor/bin/image doctor for the available formats.\n"
                . '  It said: %s',
                $plan->input->format->value,
                $error->getMessage(),
            ), 0, $error);
        }

        throw CorruptImageException::unreadableHeader($plan->source->origin() . ': ' . $error->getMessage());
    }

    /**
     * The decoded raster as the plan sees it: stored axes, turned by the EXIF orientation.
     */
    private function decodedSize(\Imagick $image, Plan $plan): Size
    {
        $size = $this->pipeline->size($image);

        return $plan->source->metadata()->isTransposed() ? $size->transposed() : $size;
    }

    /**
     * @param list<Placement> $placements
     */
    private function tooSmall(\Imagick $image, array $placements): bool
    {
        $size = $this->pipeline->size($image);

        foreach ($placements as $placement) {
            if ($placement->scaleWidth > $size->width || $placement->scaleHeight > $size->height) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a decode at this size still lands on every size the plan promised.
     *
     * The pipeline solves each geometry step against the raster it is handed, so
     * a shrunk decode has to round the way the projection did. Re-projecting the
     * transform from the smaller source is the same arithmetic the plan ran, so
     * it answers with the size that decode would actually produce.
     */
    private function preservesGeometry(Plan $plan, Size $decoded): bool
    {
        $shrunk = $plan->input->with(size: $decoded);

        foreach (array_keys($plan->requests) as $index) {
            $spec = $plan->requests[$index];

            // An unmeasurable output promised nothing, so no rounding betrays it.
            if ($spec->transform->isMeasurable() && !$spec->estimate($shrunk)->size->equals($plan->outputs[$index]->size)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The first geometry step of every output, which is what shrink-on-load needs
     * to know how small it is allowed to decode.
     *
     * @return list<Placement>
     */
    private function firstPlacements(Plan $plan): array
    {
        $placements = [];

        foreach (array_keys($plan->requests) as $index) {
            foreach ($plan->requests[$index]->transform->operations as $operation) {
                if ($operation instanceof Solvable) {
                    $placements[] = $operation->solve($plan->input->size);

                    continue 2;
                }
            }

            // An output with no geometry at all needs every pixel.
            return [];
        }

        return $placements;
    }

    /**
     * The resolved format is explicit because Encoding::$format may retain the
     * source format.
     *
     * @return string
     */
    private function encode(\Imagick $image, Encoding $encoding, Format $format, bool $carriesAlpha): string
    {
        foreach ($image as $frame) {
            $this->applyMetadataPolicy($frame, $encoding->metadata);
            $frame->setImageFormat($this->magickName($format));
            $this->applyFormatOptions($frame, $format, $encoding);

            if (!$carriesAlpha) {
                $frame->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            }
        }

        $image->setFirstIterator();

        if (null === $encoding->maxBytes || !$format->isLossy() || $encoding->lossless) {
            // Lower qualities allow WebP to alter pixels even in lossless mode.
            $bytes = $this->write($image, $format, $encoding->lossless ? 100 : $encoding->qualityFor($format), $carriesAlpha);

            if (null !== $encoding->maxBytes && \strlen($bytes) > $encoding->maxBytes) {
                throw DriverException::failed('imagick', 'encoding within the byte ceiling', \sprintf(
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
            fn(int $q): string => $this->write($image, $format, $q, $carriesAlpha),
        );

        if (!$met) {
            throw DriverException::failed('imagick', 'encoding within the byte ceiling', \sprintf(
                'could not reach %d bytes: %s at quality %d is %d bytes, and going lower stops being the same picture',
                $encoding->maxBytes,
                $format->value,
                $quality,
                \strlen($bytes),
            ));
        }

        return $bytes;
    }

    private function write(\Imagick $image, Format $format, int $quality, bool $carriesAlpha): string
    {
        if ($format->isLossy()) {
            $image->setImageCompressionQuality($quality);
        }

        // Only when there is something to flatten. An opaque source going to an
        // opaque format has nothing to composite, and saying so is free.
        if ($carriesAlpha && !$format->supportsAlpha()) {
            $image->setImageBackgroundColor(new \ImagickPixel('white'));
            $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
        }

        $optimised = null;

        try {
            // Coalesced frames are full canvases. GIF stores deltas efficiently,
            // so reconstruct those frame-local rectangles before writing.
            if (Format::Gif === $format && $image->getNumberImages() > 1) {
                $optimised = $image->deconstructImages();
            }

            $bytes = ($optimised ?? $image)->getImagesBlob();
            // @codeCoverageIgnoreStart
        } catch (\ImagickException $error) {
            throw DriverException::failed('imagick', 'encoding to ' . $format->value, $error->getMessage());
        } finally {
            $optimised?->clear();
            // @codeCoverageIgnoreEnd
        }

        if ('' === $bytes) {
            // @codeCoverageIgnoreStart
            throw DriverException::failed('imagick', 'encoding to ' . $format->value, 'The encoder produced nothing.');
            // @codeCoverageIgnoreEnd
        }

        return $bytes;
    }

    private function applyFormatOptions(\Imagick $image, Format $format, Encoding $encoding): void
    {
        match ($format) {
            Format::Jpeg => $this->jpegOptions($image, $encoding),
            Format::Png => $image->setOption('png:compression-level', (string) $encoding->effort->compression()),
            Format::Webp => $this->webpOptions($image, $encoding),
            // No reliable speed option is available for AVIF or HEIC. Effort is
            // reported as approximate by canEncode().
            Format::Avif, Format::Heic => null,
            Format::Bmp => $this->bmpOptions($image),
            default => null,
        };
    }

    private function bmpOptions(\Imagick $image): void
    {
        $image->setImageCompression(\Imagick::COMPRESSION_NO);
        $image->setImageType(\Imagick::IMGTYPE_TRUECOLOR);
        $image->setOption('bmp:format', 'bmp3');
    }

    private function jpegOptions(\Imagick $image, Encoding $encoding): void
    {
        $image->setInterlaceScheme($encoding->progressive ? \Imagick::INTERLACE_PLANE : \Imagick::INTERLACE_NO);
        $image->setImageCompression(\Imagick::COMPRESSION_JPEG);
        $image->setSamplingFactors($encoding->qualityFor(Format::Jpeg) >= 90 ? ['1x1', '1x1', '1x1'] : ['2x2', '1x1', '1x1']);
    }

    private function webpOptions(\Imagick $image, Encoding $encoding): void
    {
        $image->setOption('webp:lossless', $encoding->lossless ? 'true' : 'false');
        $image->setOption('webp:method', (string) (Effort::Best === $encoding->effort ? 6 : 4));
    }

    private function applyMetadataPolicy(\Imagick $image, MetadataPolicy $policy): void
    {
        if (MetadataPolicy::Keep === $policy) {
            return;
        }

        // stripImage() removes the color profile along with everything else, so
        // a policy that keeps the profile has to put it back.
        $profile = $policy->keepsProfile() ? $this->readProfile($image) : null;
        $image->stripImage();

        if (null !== $profile) {
            $image->profileImage('icc', $profile);
        }
    }

    private function readProfile(\Imagick $image): ?string
    {
        try {
            $profiles = $image->getImageProfiles('icc', true);
            // @codeCoverageIgnoreStart
        } catch (\ImagickException) {
            return null;
            // @codeCoverageIgnoreEnd
        }

        $profile = $profiles['icc'] ?? null;

        return \is_string($profile) && '' !== $profile ? $profile : null;
    }

    /**
     * Probes the formats supported by the installed ImageMagick build.
     */
    private function probe(): Capabilities
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return Capabilities::missing($this->name());
            // @codeCoverageIgnoreEnd
        }

        $reads = [];
        $writes = [];

        foreach (Format::cases() as $format) {
            if (!$this->knowsFormat($format)) {
                continue;
            }

            $reads[] = $format;

            // SVG is read-only here on purpose: ImageMagick will write one, and
            // what it writes is a raster wrapped in an <image> tag, which is not
            // what anyone asking for an SVG means.
            if ($this->writesFormat($format)) {
                $writes[] = $format;
            }
        }

        $version = \Imagick::getVersion();
        $notes = ResourcePolicy::overridden(ResourcePolicy::apply(new Limits()));

        if (!$this->hasLcms()) {
            // @codeCoverageIgnoreStart
            $notes[] = 'built without lcms: ICC conversion is unavailable.';
            // @codeCoverageIgnoreEnd
        }

        return new Capabilities(
            $this->name(),
            \is_string($version['versionString'] ?? null) ? $version['versionString'] : 'imagick',
            $reads,
            $writes,
            $this->operationSupport(),
            $notes,
        );
    }

    /**
     * Whether this build can write a format, established by writing one pixel.
     *
     * queryFormats() does not distinguish readable from writable coders. Cache a
     * one-pixel encode so the capability table does not overstate write support.
     *
     * @var array<string, bool>
     */
    private static array $writable = [];

    /**
     * The coder list, which is the same for the life of the process.
     *
     * @var list<string>|null
     */
    private static ?array $known = null;

    private function knowsFormat(Format $format): bool
    {
        self::$known ??= array_values(array_map(strtoupper(...), \Imagick::queryFormats()));

        return \in_array($this->magickName($format), self::$known, true);
    }

    /**
     * Probes one format with a one-pixel encode and caches the result.
     */
    private function writesFormat(Format $format): bool
    {
        if ($format->isVector() || !self::isAvailable()) {
            return false;
        }

        $magick = $this->magickName($format);

        if (isset(self::$writable[$magick])) {
            return self::$writable[$magick];
        }

        try {
            $probe = new \Imagick();
            $probe->newImage(1, 1, new \ImagickPixel('white'));
            $probe->setImageFormat($magick);
            $written = '' !== $probe->getImagesBlob();
            $probe->clear();
        } catch (\Throwable) {
            $written = false;
        }

        return self::$writable[$magick] = $written;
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
            Tint::class => Support::Exact,
            Escape::class => Support::Exact,
            Blur::class => Support::Exact,
            Sharpen::class => Support::Exact,
            Adjust::class => Support::Exact,
            IccConvert::class => $this->hasLcms() ? Support::Exact : Support::No,
            Rotate::class => Support::Approximate,
        ];
    }

    private function hasLcms(): bool
    {
        if (!self::isAvailable()) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        $features = \Imagick::getVersion()['versionString'] ?? '';

        return \is_string($features) && (str_contains($features, 'lcms') || $this->delegatesSayLcms());
    }

    private function delegatesSayLcms(): bool
    {
        // When the version string omits delegates, probe with a one-pixel color
        // space conversion.
        try {
            $probe = new \Imagick();
            $probe->newImage(1, 1, new \ImagickPixel('white'));
            $probe->transformImageColorspace(\Imagick::COLORSPACE_SRGB);
            $probe->clear();

            return true;
            // @codeCoverageIgnoreStart
        } catch (\ImagickException) {
            return false;
            // @codeCoverageIgnoreEnd
        }
    }

    /**
     * What ImageMagick calls a format, which is not always what anyone else does.
     */
    private function magickName(Format $format): string
    {
        return match ($format) {
            Format::Jpeg => 'JPEG',
            Format::Tiff => 'TIFF',
            Format::Jxl => 'JXL',
            Format::Heic => 'HEIC',
            default => strtoupper($format->value),
        };
    }
}
