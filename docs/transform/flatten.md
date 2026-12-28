# Flatten

`flatten()` composites transparent pixels onto a background.

## Example

| Transparent source | Cyan background |
| --- | --- |
| ![Source with transparent padding](../assets/examples/source-transparent.png) | ![Flattened image](../assets/examples/flatten.png) |

```php
use Alto\Image\Image;

Image::open('source-transparent.png')
    ->flatten('#00b7ff')
    ->save('flatten.png');
```

## Options

| Option | Default | Use |
| --- | --- | --- |
| `background` | white | Composite color |

## Edge cases

- An opaque source is unchanged.
- An opaque background removes alpha.
- A transparent background can preserve alpha.
- Flatten before JPEG encoding to control the replacement color.

## Driver support

GD, Imagick, and Vips support `flatten()` exactly.
