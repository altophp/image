# Invert

`invert()` reverses every color channel and keeps alpha unchanged.

## Example

| Source | Inverted |
| --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Inverted image](../assets/examples/invert.webp) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->invert()
    ->save('invert.webp');
```

## Options

No options.

## Edge cases

- Dimensions and alpha do not change.

## Driver support

GD, Imagick, and Vips support `invert()` exactly.
