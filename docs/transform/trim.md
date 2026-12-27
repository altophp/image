# Trim

`trim()` removes a uniform border from an image.

## Example

| Source: 864 x 528 | Result: 768 x 432 |
| --- | --- |
| ![Image with a border](../assets/examples/source-trim.png) | ![Trimmed image](../assets/examples/trim.png) |

```php
use Alto\Image\Image;

Image::open('source-trim.png')
    ->trim(background: '#f7f5f0')
    ->save('trim.png');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `threshold` | `10` | Per-channel color tolerance, from 0 to 255 |
| `background` | corner pixel | Color to remove |

## Edge cases

- A zero threshold requires an exact color match.
- A high threshold can remove content close to the border color.
- The final size depends on pixels. Calling `size()` directly after `trim()` throws
  `UnmeasurableException`. Use `$image->trim()->render()->size()` for the measured size.
- An image without a matching border is unchanged.

## Driver support

GD and Imagick support `trim()` exactly.
