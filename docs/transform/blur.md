# Blur

`blur()` applies a Gaussian blur.

## Example

| Source | Sigma 5 |
| --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Blurred image](../assets/examples/blur.webp) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->blur(5)
    ->save('blur.webp');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `sigma` | `1.0` | Blur strength |

## Edge cases

- Sigma must be finite and greater than zero.
- Large values cost more and remove more detail.
- Dimensions and alpha do not change.

## Driver support

Imagick and Vips are exact. GD approximates sigma with repeated fixed-kernel passes.
