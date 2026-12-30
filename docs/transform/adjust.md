# Adjust

`adjust()` changes brightness, contrast, saturation, and gamma in one pass.

## Example

| Source | Adjusted |
| --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Adjusted image](../assets/examples/adjust.webp) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->adjust(brightness: -15, contrast: 30, saturation: -40, gamma: 1.1)
    ->save('adjust.webp');
```

## Options

| Option | Default | Range |
| --- | --- | --- |
| `brightness` | `0` | -100 to 100 |
| `contrast` | `0` | -100 to 100 |
| `saturation` | `0` | -100 to 100 |
| `gamma` | `1.0` | 0.1 to 10.0 |

## Edge cases

- Saturation -100 removes color.
- Extreme values can clip shadows or highlights.
- Dimensions and alpha do not change.

## Driver support

Imagick is exact. GD and Vips approximate the requested controls.
