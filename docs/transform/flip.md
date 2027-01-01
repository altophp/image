# Flip

`flipHorizontal()` and `flipVertical()` mirror an image on one axis.

## Example

| Source | Horizontal | Vertical |
| --- | --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Horizontal flip](../assets/examples/flip-horizontal.webp) | ![Vertical flip](../assets/examples/flip-vertical.webp) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->flipHorizontal()
    ->save('flip-horizontal.webp');

Image::open('source-landscape.webp')
    ->flipVertical()
    ->save('flip-vertical.webp');
```

## Options

No options.

## Edge cases

- Width and height do not change.

## Driver support

GD, Imagick, and Vips support both flips exactly.
