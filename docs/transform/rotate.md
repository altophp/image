# Rotate

`rotate()` turns an image and expands the canvas to keep every corner.

## Example

| Source: 768 x 432 | Result: 882 x 759 |
| --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Image rotated 30 degrees](../assets/examples/rotate.webp) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->rotate(30, background: '#00b7ff')
    ->save('rotate.webp');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `degrees` | required | Clockwise angle |
| `background` | transparent | Exposed canvas color |

## Edge cases

- Angles are normalized between 0 and 360 degrees.
- Quarter turns swap width and height when needed.
- Other angles use the bounding box of the rotated image.
- The angle must be finite.

## Driver support

GD is exact. Imagick and Vips are exact for quarter turns and approximate for other angles.
