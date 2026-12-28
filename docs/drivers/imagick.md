# Imagick

Imagick exposes ImageMagick formats, delegates, and color management to PHP.

## Installation

Install ImageMagick and `ext-imagick` 3.7 or later, then inspect the delegates:

```console
$ php -m | grep '^imagick$'
$ vendor/bin/image doctor
```

Format support belongs to the installed ImageMagick build. LCMS is required for
ICC conversion.

## Capabilities

| Area | Support |
| --- | --- |
| Read | JPEG, PNG, WebP, AVIF, HEIC, TIFF, GIF, BMP, SVG when delegates exist |
| Write | Raster formats provided by the build |
| Geometry and composition | Exact, except free-angle rotation |
| Blur, sharpen, adjust, tint | Exact |
| Metadata preservation | Supported when the delegate permits it |
| ICC conversion | Supported with LCMS |
| Animated images | Frame-by-frame for animated output; first frame for static output |

Use `vendor/bin/image doctor` to inspect the current machine.

## Limits

- SVG is rasterized at its declared size.
- Animated input is coalesced and transformed frame by frame. Frame timing,
  disposal and loop count are retained when the output format supports
  animation; a static output uses the first frame.
- Free-angle rotation can differ by one or two edge pixels.
- Available formats vary with ImageMagick delegates.

Imagick can shrink supported sources during decode to reduce memory use.

## Usage

ALTO checks Imagick first and may choose a different driver when it can
perform the request more accurately. To convert a TIFF file to WebP with
Imagick, select the driver with `using()`. Check that your build supports
both formats with `vendor/bin/image doctor`.

```php
use Alto\Image\Driver\Imagick\ImagickDriver;
use Alto\Image\Image;

$bytes = Image::open('photo.tiff')
    ->using(new ImagickDriver())
    ->fit(1200, 1200)
    ->webp()
    ->bytes();
```
