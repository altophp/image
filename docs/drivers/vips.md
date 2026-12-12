# Vips

Vips exposes libvips formats, streaming pipelines, and color management to PHP through `ext-ffi` and `jcupitt/vips`.

## Installation

Install `libvips`, enable PHP's `ffi` extension, and install `jcupitt/vips`:

```console
$ php -m | grep '^FFI$'
$ composer require jcupitt/vips
$ vendor/bin/image doctor
```

Format support depends on the installed `libvips` build and its compiled loaders and savers.

## Capabilities

| Area | Support |
| --- | --- |
| Read | JPEG, PNG, WebP, AVIF, JXL, HEIC, TIFF, GIF, BMP, SVG when built in |
| Write | JPEG, PNG, WebP, AVIF, JXL, HEIC, TIFF, GIF, BMP when built in |
| Geometry and composition | Exact, except free-angle rotation |
| Blur, gray, invert, pixelate | Exact |
| Sharpen, adjust, tint | Approximate |
| Metadata preservation | Supported where the saver permits it |
| ICC conversion | Supported (`srgb`, `gray`, `cmyk`, or named profiles with `icc_transform`) |
| Animated images | First frame |

Use `vendor/bin/image doctor` to inspect the current machine.

## Limits

- Animated input is decoded as a single frame.
- SVG is rasterized at its declared size when built with `rsvg` support.
- Free-angle rotation can differ by one or two edge pixels.
- `ext-ffi` parses libvips headers on PHP process startup unless preloaded, so cold CLI/FPM requests pay an initialization cost.

## Usage

ALTO Image selects Vips automatically after Imagick when it is available. Select it explicitly with `using()`:

```php
use Alto\Image\Driver\Vips\VipsDriver;
use Alto\Image\Image;

$bytes = Image::open('photo.jpg')
    ->using(new VipsDriver())
    ->fit(1200, 1200)
    ->webp()
    ->bytes();
```
