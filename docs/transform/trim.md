# Trim

`trim()` removes a uniform border from an image.

## Example

| Source: 864 x 528 | Result: 768 x 432 |
| --- | --- |
| ![Image with a border](../assets/examples/source-trim.webp) | ![Trimmed image](../assets/examples/trim.webp) |

```php
use Alto\Image\Image;

Image::open('source-trim.webp')
    ->trim()
    ->save('trim.webp');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `threshold` | `10` | Per-channel color tolerance, from 0 to 255 |
| `background` | top-left pixel | Color to remove |

The sample has a cream border. To select that color explicitly, use
`trim(background: '#f7f6f0')`.

## Edge cases

- A zero threshold requires an exact color match.
- A high threshold can remove content close to the border color.
- The final size depends on pixels. Calling `size()` directly after `trim()` throws
  `UnmeasurableException`. Use `$image->trim()->render()->size()` for the measured size.
- An image without a matching border is unchanged.

## Driver support

GD, Imagick, and Vips support `trim()`. Vips samples the corner after any
earlier operations and includes alpha when comparing pixels.
