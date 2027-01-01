# Grayscale

`grayscale()` removes color while preserving luminance.

## Example

| Source | Grayscale |
| --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Grayscale image](../assets/examples/grayscale.webp) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->grayscale()
    ->save('grayscale.webp');
```

## Options

No options.

## Edge cases

- Dimensions and alpha do not change.

## Driver support

GD, Imagick, and Vips support `grayscale()` exactly.
