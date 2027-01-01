# Sharpen

`sharpen()` increases local edge contrast with an unsharp mask.

## Example

| Source | Sharpened |
| --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Sharpened image](../assets/examples/sharpen.webp) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->sharpen(sigma: 1.2, amount: 2.5)
    ->webp(90)
    ->save('sharpen.webp');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `sigma` | `1.0` | Edge radius |
| `amount` | `1.0` | Added edge contrast, from 0.0 to 5.0 |

## Edge cases

- Sigma must be finite and greater than zero.
- Amount 0 leaves pixels unchanged.
- High amounts can create halos.
- Sharpen after resizing for the final output size.

## Driver support

Imagick is exact. GD and Vips use an approximate convolution.
