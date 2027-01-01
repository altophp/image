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
use Alto\Image\Exception\DriverException as RuntimeDriverException;
use Alto\Image\Focus;
use Alto\Image\Format;
use Alto\Image\Internal\Window;
use Alto\Image\Limits;
use Alto\Image\Metadata;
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
use Alto\Image\Operation\PortableOperationInterface;
use Alto\Image\Operation\Resize;
use Alto\Image\Operation\Rotate;
use Alto\Image\Operation\Sharpen;
use Alto\Image\Operation\Solvable;
use Alto\Image\Operation\Tint;
use Alto\Image\Operation\Trim;
use Alto\Image\Size;
use Alto\Image\Source;
use Jcupitt\Vips\BlendMode;
use Jcupitt\Vips\Direction;
use Jcupitt\Vips\Image;
use Jcupitt\Vips\Interesting;
use Jcupitt\Vips\Interpretation;
use Jcupitt\Vips\VipsOperation;

/**
 * Executes a negotiated operation sequence with libvips.
 *
 * @internal
 *
 * @author Simon André <smn.andre@gmail.com>
 */
final class VipsPipeline
{
    /**
     * @param list<OperationInterface> $operations
     *
     * @return array{Image, array<int, string>} notes keyed by operation index
     */
    public function run(Image $image, array $operations, Limits $limits = new Limits()): array
    {
        $degradations = [];

        foreach ($operations as $index => $operation) {
            if ($operation instanceof PortableOperationInterface) {
                $projected = $operation->project(new Metadata($this->size($image), Format::Png));
                $limits->checkOutput($projected, 'intermediate ' . $operation::class);
            }

            $placement = $operation instanceof Solvable ? $operation->solve($this->size($image)) : null;

            [$image, $note] = match (true) {
                $operation instanceof Resize => [$this->place($image, $placement, $operation->background, $this->focus($operation)), null],
                $operation instanceof Crop => [$this->place($image, $placement, Color::TRANSPARENT, $this->focus($operation)), null],
                $operation instanceof Extend => [$this->place($image, $placement, $operation->background, null), null],
                $operation instanceof Trim => [$this->trim($image, $operation), null],
                $operation instanceof Rotate => $this->rotate($image, $operation),
                $operation instanceof Flip => [$this->flip($image, $operation), null],
                $operation instanceof Orient => [$image, null],
                $operation instanceof Flatten => [$this->flatten($image, $operation->background), null],
                $operation instanceof Overlay => [$this->overlay($image, $operation, $limits), null],
                $operation instanceof Blur => [$this->blur($image, $operation), null],
                $operation instanceof Sharpen => $this->sharpen($image, $operation),
                $operation instanceof Adjust => $this->adjust($image, $operation),
                $operation instanceof Grayscale => [$this->grayscale($image), null],
                $operation instanceof Invert => [$this->invert($image), null],
                $operation instanceof Pixelate => [$this->pixelate($image, $operation), null],
                $operation instanceof Tint => $this->tint($image, $operation),
                $operation instanceof IccConvert => $this->icc($image, $operation),
                $operation instanceof Escape => [$this->escape($image, $operation), null],
                default => throw RuntimeDriverException::failed('vips', 'walking the transform', \sprintf(
                    'It reached %s, which VipsDriver::supports() should have refused. That is a bug in this driver.',
                    $operation::class,
                )),
            };

            if (null !== $note) {
                $degradations[$index] = $note;
            }
        }

        return [$image, $degradations];
    }

    public function place(Image $image, ?Placement $placement, int $background, ?Focus $focus): Image
    {
        if (null === $placement) {
            return $image;
        }

        $source = $this->size($image);

        if ($placement->isNoop($source)) {
            return $image;
        }

        if ($placement->cropIsDeferred()) {
            $window = Window::of($placement, $source, 0, 0);

            if ($window->sourceWidth !== $source->width || $window->sourceHeight !== $source->height) {
                $image = $image->smartcrop($window->sourceWidth, $window->sourceHeight, [
                    'interesting' => Focus::Entropy === ($focus ?? Focus::Attention)
                        ? Interesting::ENTROPY
                        : Interesting::ATTENTION,
                ]);
            }

            if ($window->sourceWidth !== $window->width || $window->sourceHeight !== $window->height) {
                $image = $this->resize($image, $window->width, $window->height);
            }
        } else {
            $window = Window::of($placement, $source, $placement->cropX ?? 0, $placement->cropY ?? 0);

            if ($window->sourceWidth !== $source->width || $window->sourceHeight !== $source->height || 0 !== $window->sourceX || 0 !== $window->sourceY) {
                $image = $image->extract_area($window->sourceX, $window->sourceY, $window->sourceWidth, $window->sourceHeight);
            }

            if ($window->sourceWidth !== $window->width || $window->sourceHeight !== $window->height) {
                $image = $this->resize($image, $window->width, $window->height);
            }
        }

        return $placement->hasPad() ? $this->pad($image, $placement, $background) : $image;
    }

    public function conform(Image $image, Size $wanted, int $background): Image
    {
        $size = $this->size($image);

        if ($size->equals($wanted)) {
            return $image;
        }

        if ($size->width > $wanted->width || $size->height > $wanted->height) {
            $cropWidth = min($size->width, $wanted->width);
            $cropHeight = min($size->height, $wanted->height);
            $image = $image->extract_area(
                intdiv($size->width - $cropWidth, 2),
                intdiv($size->height - $cropHeight, 2),
                $cropWidth,
                $cropHeight,
            );
            $size = $this->size($image);
        }

        if ($size->equals($wanted)) {
            return $image;
        }

        if (!Color::isOpaque($background) && !$image->hasAlpha()) {
            $image = $image->bandjoin(255);
        }

        return $image->embed(
            intdiv($wanted->width - $size->width, 2),
            intdiv($wanted->height - $size->height, 2),
            $wanted->width,
            $wanted->height,
            [
                'extend' => 'background',
                'background' => $this->backgroundForCompose($image, $background),
            ],
        );
    }

    public function orient(Image $image, int $orientation): Image
    {
        if (1 === $orientation) {
            return $image;
        }

        if (\in_array($orientation, [2, 4, 5, 7], true)) {
            $image = $image->flip(Direction::HORIZONTAL);
        }

        return match ($orientation) {
            3, 4 => $image->rot180(),
            5, 8 => $image->rot270(),
            6, 7 => $image->rot90(),
            default => $image,
        };
    }

    public function flatten(Image $image, int $background): Image
    {
        if (!$image->hasAlpha()) {
            return $image;
        }

        if (Color::isOpaque($background)) {
            return $image->flatten(['background' => $this->backgroundForFlatten($background)]);
        }

        $under = Image::black($image->width, $image->height, ['bands' => 4])
            ->newFromImage($this->rgba($background));

        $top = $image;

        return $under->composite2($top, BlendMode::OVER);
    }

    public function size(Image $image): Size
    {
        return new Size($image->width, $image->height);
    }

    private function pad(Image $image, Placement $placement, int $background): Image
    {
        if (!Color::isOpaque($background) && !$image->hasAlpha()) {
            $image = $image->bandjoin(255);
        }

        return $image->embed(
            $placement->padLeft,
            $placement->padTop,
            $image->width + $placement->padLeft + $placement->padRight,
            $image->height + $placement->padTop + $placement->padBottom,
            [
                'extend' => 'background',
                'background' => $this->backgroundForCompose($image, $background),
            ],
        );
    }

    private function trim(Image $image, Trim $operation): Image
    {
        $background = null === $operation->background
            ? $image->getpoint(0, 0)
            : $this->backgroundForCompose($image, $operation->background);

        // Compare alpha as a channel instead of letting find_trim flatten the image.
        // Crop the original below to preserve its color interpretation.
        $bands = $image->hasAlpha() ? $image->copy(['interpretation' => Interpretation::MULTIBAND]) : $image;

        /** @var array{left:int, top:int, width:int, height:int} $box */
        $box = VipsOperation::call('find_trim', $bands, [], [
            'threshold' => (float) $operation->threshold,
            'background' => $background,
        ]);

        if (($box['width'] ?? 0) < 1 || ($box['height'] ?? 0) < 1) {
            return $image;
        }

        if (0 === $box['left'] && 0 === $box['top'] && $box['width'] === $image->width && $box['height'] === $image->height) {
            return $image;
        }

        return $image->extract_area($box['left'], $box['top'], $box['width'], $box['height']);
    }

    /**
     * @return array{Image, string|null}
     */
    private function rotate(Image $image, Rotate $operation): array
    {
        if (0.0 === $operation->degrees) {
            return [$image, null];
        }

        $wanted = $operation->boundingBox($this->size($image));

        if ($operation->isQuarterTurn()) {
            $turned = match ((int) fmod($operation->degrees + 360.0, 360.0)) {
                90 => $image->rot90(),
                180 => $image->rot180(),
                270 => $image->rot270(),
                default => $image,
            };

            return [$this->conform($turned, $wanted, $operation->background), null];
        }

        if (!Color::isOpaque($operation->background) && !$image->hasAlpha()) {
            $image = $image->bandjoin(255);
        }

        $rotated = $image->similarity([
            'angle' => $operation->degrees,
            'background' => $this->backgroundForCompose($image, $operation->background),
        ]);
        $produced = $this->size($rotated);

        if ($produced->equals($wanted)) {
            return [$rotated, null];
        }

        return [$this->conform($rotated, $wanted, $operation->background), \sprintf(
            'vips rotated %s degrees into a %s box and it was conformed to the projected %s',
            $operation->degrees,
            $produced,
            $wanted,
        )];
    }

    private function flip(Image $image, Flip $operation): Image
    {
        return $image->flip($operation->vertical ? Direction::VERTICAL : Direction::HORIZONTAL);
    }

    private function overlay(Image $image, Overlay $operation, Limits $limits): Image
    {
        if (str_contains($operation->path, '://')) {
            throw RuntimeDriverException::failed('vips', 'reading the overlay', \sprintf(
                '"%s" is not a local file path.',
                $operation->path,
            ));
        }

        $path = $this->overlayPath($operation->path);

        if (!is_file($path) || !is_readable($path)) {
            throw RuntimeDriverException::failed('vips', 'reading the overlay', \sprintf(
                '"%s" is not a readable file.',
                $operation->path,
            ));
        }

        $source = Source::file($path);
        $metadata = $source->metadata($limits->maxBytes);
        $limits->check($metadata, $operation->path);
        $loader = match ($metadata->format) {
            Format::Jpeg => 'jpegload_buffer',
            Format::Png => 'pngload_buffer',
            Format::Webp => 'webpload_buffer',
            Format::Avif, Format::Heic => 'heifload_buffer',
            Format::Tiff => 'tiffload_buffer',
            Format::Gif => 'gifload_buffer',
            Format::Bmp => 'bmpload_buffer',
            Format::Svg => 'svgload_buffer',
            Format::Jxl => 'jxlload_buffer',
        };

        try {
            $mark = VipsOperation::call($loader, null, [$source->contents()], [
                'access' => 'random',
                'fail_on' => $limits->failOn->value,
            ]);
        } catch (\Throwable $error) {
            throw RuntimeDriverException::failed('vips', 'reading the overlay', \sprintf(
                '"%s": %s',
                $operation->path,
                $error->getMessage(),
            ));
        }

        if (!$mark instanceof Image) {
            // @codeCoverageIgnoreStart
            throw RuntimeDriverException::failed('vips', 'reading the overlay', \sprintf(
                '"%s": loader did not return an image.',
                $operation->path,
            ));
            // @codeCoverageIgnoreEnd
        }

        $limits->check(
            new Metadata(new Size($mark->width, $mark->height), $metadata->format, $mark->hasAlpha()),
            $operation->path,
        );

        if (1.0 !== $operation->opacity) {
            $mark = $this->applyOpacity($mark, $operation->opacity);
        }

        $inner = new Size($mark->width, $mark->height);
        $outer = new Size(
            max(1, $image->width - 2 * $operation->margin),
            max(1, $image->height - 2 * $operation->margin),
        );
        [$x, $y] = $operation->gravity->offsetIn($outer, $inner);

        return $image->composite2($mark, BlendMode::OVER, [
            'x' => $x + $operation->margin,
            'y' => $y + $operation->margin,
        ]);
    }

    private function overlayPath(string $path): string
    {
        if (is_file($path)) {
            return $path;
        }

        if (1 !== preg_match('/^(.+)\[[^\]]*]$/', $path, $parts)) {
            return $path;
        }

        return is_file($parts[1]) ? $parts[1] : $path;
    }

    private function blur(Image $image, Blur $operation): Image
    {
        return $image->gaussblur($operation->sigma);
    }

    /**
     * @return array{Image, string}
     */
    private function sharpen(Image $image, Sharpen $operation): array
    {
        return [$image->sharpen([
            'sigma' => $operation->sigma,
            'm2' => max(0.0, 3.0 * $operation->amount),
        ]), \sprintf(
            'vips approximated unsharp amount %s through sharpen()',
            $operation->amount,
        )];
    }

    /**
     * @return array{Image, string|null}
     */
    private function adjust(Image $image, Adjust $operation): array
    {
        if ($operation->isNoop()) {
            return [$image, null];
        }

        [$color, $alpha] = $this->splitAlpha($image);

        if (0 !== $operation->brightness || 0 !== $operation->contrast) {
            $factor = max(0.0, 1.0 + $operation->contrast / 100);
            $offset = $operation->brightness * 2.55;
            $color = $color->linear(
                array_fill(0, $color->bands, $factor),
                array_fill(0, $color->bands, $offset),
            );
        }

        if (0 !== $operation->saturation && 3 === $color->bands) {
            $strength = 1.0 + $operation->saturation / 100;
            $gray = $this->toGrayRgb($color);
            $boosted = $color->linear(
                array_fill(0, 3, $strength),
                [0.0, 0.0, 0.0],
            );
            $restored = $gray->linear(
                array_fill(0, 3, 1.0 - $strength),
                [0.0, 0.0, 0.0],
            );
            $color = $boosted->add($restored);
        }

        if (1.0 !== $operation->gamma) {
            $color = $color->gamma(['exponent' => 1.0 / max(0.1, $operation->gamma)]);
        }

        return [$this->joinAlpha($color, $alpha), 'vips approximated adjust() through linear, gamma and grayscale mixing'];
    }

    private function grayscale(Image $image): Image
    {
        [$color, $alpha] = $this->splitAlpha($image);

        return $this->joinAlpha($this->toGrayRgb($color), $alpha);
    }

    private function invert(Image $image): Image
    {
        [$color, $alpha] = $this->splitAlpha($image);

        return $this->joinAlpha($color->invert(), $alpha);
    }

    private function pixelate(Image $image, Pixelate $operation): Image
    {
        $size = $this->size($image);
        $smallWidth = max(1, intdiv($size->width, $operation->size));
        $smallHeight = max(1, intdiv($size->height, $operation->size));
        $small = $this->resize($image, $smallWidth, $smallHeight, 'nearest');

        return $this->resize($small, $size->width, $size->height, 'nearest');
    }

    /**
     * @return array{Image, string}
     */
    private function tint(Image $image, Tint $operation): array
    {
        [$color, $alpha] = $this->splitAlpha($image);

        if (3 === $color->bands) {
            $strength = $operation->strength;
            $base = $this->toGrayRgb($color);
            $tinted = $base->linear(
                array_fill(0, 3, 1.0 - $strength),
                [
                    Color::red($operation->color) * $strength,
                    Color::green($operation->color) * $strength,
                    Color::blue($operation->color) * $strength,
                ],
            );

            return [$this->joinAlpha($tinted, $alpha), 'vips approximated tint by mixing grayscale with the target color'];
        }

        return [$image, 'vips left tint unchanged for non-RGB data'];
    }

    /**
     * @return array{Image, string|null}
     */
    private function icc(Image $image, IccConvert $operation): array
    {
        $named = match (strtolower($operation->profile)) {
            'srgb' => Interpretation::SRGB,
            'gray', 'grey' => Interpretation::B_W,
            'cmyk' => Interpretation::CMYK,
            default => null,
        };

        if (null !== $named) {
            return [$image->colourspace($named), null];
        }

        if (!is_file($operation->profile) || !is_readable($operation->profile)) {
            throw RuntimeDriverException::failed('vips', 'reading the ICC profile', \sprintf(
                '"%s" is neither a known name nor a readable file.',
                $operation->profile,
            ));
        }

        return [$image->icc_transform($operation->profile, ['embedded' => true]), null];
    }

    private function escape(Image $image, Escape $operation): Image
    {
        $returned = ($operation->handler)($image);

        if (!$returned instanceof Image) {
            throw RuntimeDriverException::failed('vips', 'running the "' . $operation->label . '" Escape', \sprintf(
                'The closure returned %s. A Vips escape takes a %s and returns one.',
                get_debug_type($returned),
                Image::class,
            ));
        }

        return $returned;
    }

    private function resize(Image $image, int $width, int $height, string $kernel = 'lanczos3'): Image
    {
        return $image->resize(
            $width / max(1, $image->width),
            [
                'vscale' => $height / max(1, $image->height),
                'kernel' => $kernel,
            ],
        );
    }

    private function applyOpacity(Image $image, float $opacity): Image
    {
        if (1.0 === $opacity) {
            return $image;
        }

        if (!$image->hasAlpha()) {
            $image = $image->bandjoin(255);
        }

        $alpha = $image->extract_band($image->bands - 1)->linear($opacity, 0.0);
        $color = $image->extract_band(0, ['n' => $image->bands - 1]);

        return $color->bandjoin($alpha);
    }

    /**
     * @return array{Image, Image|null}
     */
    private function splitAlpha(Image $image): array
    {
        if (!$image->hasAlpha() || $image->bands < 2) {
            return [$image, null];
        }

        return [
            $image->extract_band(0, ['n' => $image->bands - 1]),
            $image->extract_band($image->bands - 1),
        ];
    }

    private function joinAlpha(Image $color, ?Image $alpha): Image
    {
        return null === $alpha ? $color : $color->bandjoin($alpha);
    }

    private function toGrayRgb(Image $image): Image
    {
        if ($image->bands < 3) {
            return $image;
        }

        return $image->colourspace(Interpretation::B_W)->colourspace(Interpretation::SRGB);
    }

    /**
     * @return list<float>
     */
    private function backgroundForCompose(Image $image, int $packed): array
    {
        $bands = $image->bands;

        if ($bands <= 1) {
            return [$this->luma($packed)];
        }

        if (2 === $bands) {
            return [$this->luma($packed), (float) Color::alpha($packed)];
        }

        $background = [
            (float) Color::red($packed),
            (float) Color::green($packed),
            (float) Color::blue($packed),
        ];

        if ($bands >= 4) {
            $background[] = (float) Color::alpha($packed);
        }

        while (\count($background) < $bands) {
            $background[] = 0.0;
        }

        return $background;
    }

    /**
     * @return list<float>
     */
    private function backgroundForFlatten(int $packed): array
    {
        return [
            (float) Color::red($packed),
            (float) Color::green($packed),
            (float) Color::blue($packed),
        ];
    }

    /**
     * @return list<float>
     */
    private function rgba(int $packed): array
    {
        return [
            (float) Color::red($packed),
            (float) Color::green($packed),
            (float) Color::blue($packed),
            (float) Color::alpha($packed),
        ];
    }

    private function luma(int $packed): float
    {
        return 0.2126 * Color::red($packed)
            + 0.7152 * Color::green($packed)
            + 0.0722 * Color::blue($packed);
    }

    private function focus(Resize|Crop $operation): ?Focus
    {
        return $operation->gravity instanceof Focus ? $operation->gravity : null;
    }
}
