# Crop

`crop()` extracts a rectangle without scaling the source.

## Example

| Source: 768 x 432 | Center: 320 x 320 | Top left: 320 x 320 |
| --- | --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Centered crop](../assets/examples/crop-center.webp) | ![Top-left crop](../assets/examples/crop-top-left.webp) |

```php
use Alto\Image\Anchor;
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->crop(320, 320)
    ->save('crop-center.webp');

Image::open('source-landscape.webp')
    ->crop(320, 320, gravity: Anchor::TopLeft)
    ->save('crop-top-left.webp');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `width`, `height` | required | Crop size |
| `gravity` | `Anchor::Center` | Crop placement |
| `x`, `y` | `null` | Explicit top-left position |

`gravity` accepts an `Anchor`, `Focus`, or `FocalPoint`.

## Edge cases

- A crop larger than the source is clamped to the source size.
- A different crop ratio removes pixels; it never stretches them.
- Explicit `x` and `y` values are clamped inside the source.
- Pass both coordinates or neither. Coordinates and gravity are mutually exclusive.

An oversized 1200 x 900 crop returns the complete 768 x 432 source:

![Oversized crop clamped to the source](../assets/examples/crop-oversize.webp)

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->crop(1200, 900)
    ->save('crop-oversize.webp');
```

## Driver support

GD, Imagick, and Vips support `crop()` exactly.
