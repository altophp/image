# Scale

`scale()` sets one axis and preserves the source ratio.

## Example

| Source: 768 x 432 | Result: 320 x 180 |
| --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Scaled image](../assets/examples/scale.webp) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->scale(width: 320)
    ->save('scale.webp');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `width` | `null` | Target width |
| `height` | `null` | Target height |
| `scaling` | `Scaling::Down` | Allowed scale direction |

## Edge cases

- Pass either `width` or `height`, not both.
- A smaller source is unchanged by default.
- The calculated axis is rounded to the nearest pixel.
- Use `fit()` or `stretch()` when both axes matter.

## Driver support

GD, Imagick, and Vips support `scale()` exactly.
