# Contain

`contain()` fits an image inside a box and pads the remaining area.

## Example

| Source: 768 x 432 | Result: 320 x 240 |
| --- | --- |
| ![Landscape source](../assets/examples/source-landscape.webp) | ![Contained image](../assets/examples/contain.webp) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->contain(320, 240, background: '#00b7ff')
    ->save('contain.webp');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `width`, `height` | `null` | Target box |
| `ratio` | `null` | Target ratio when the box is unresolved |
| `gravity` | `Anchor::Center` | Image placement |
| `scaling` | `Scaling::Down` | Allowed scale direction |
| `background` | transparent | Padding color |

## Edge cases

- A different source ratio adds padding.
- A smaller source is not enlarged by default. The output box shrinks with it.
- Transparent padding requires an alpha-capable output such as PNG or WebP.
- JPEG replaces transparency during encoding. Set an opaque background explicitly.

## Driver support

GD, Imagick, and Vips support `contain()` exactly.
