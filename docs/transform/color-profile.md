# Convert a color profile

`convertColorProfile()` transforms pixel values into another color space.

## Example

| Source: sRGB | Result: gray |
| --- | --- |
| ![sRGB source](../assets/examples/source-landscape.webp) | ![Gray profile conversion](../assets/examples/convert-color-profile.png) |

```php
use Alto\Image\Image;

Image::open('source-landscape.webp')
    ->convertColorProfile('gray')
    ->save('convert-color-profile.png');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `profile` | `srgb` | `srgb`, `gray`, `cmyk`, or an ICC file path |

## Edge cases

- A file path must contain a readable ICC profile.
- Conversion changes pixels. Metadata policy separately controls embedded profiles.
- Converting an image already in the target space can leave it visually unchanged.
- Use `grayscale()` when only a monochrome visual result is needed.

## Driver support

Imagick requires LCMS. Vips converts to `srgb`, `gray`, and `cmyk`, and to
profile files when libvips has `icc_transform`. GD has no color-profile
conversion: use Imagick or Vips.
