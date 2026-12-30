# Orient

ALTO Image applies EXIF orientation automatically. `orient()` records the same
step explicitly in the transform.

## Example

| Stored pixels: 768 x 432 | Upright pixels: 432 x 768 |
| --- | --- |
| ![White surfboard rotated counterclockwise](../assets/examples/source-orientation.jpg) | ![White surfboard standing upright in the sand](../assets/examples/orient.png) |

The [source JPEG](../assets/examples/source-orientation.jpg) has no metadata.
Use ExifTool to create a copy with EXIF orientation 6, which tells a viewer
to rotate the image 90 degrees clockwise.

```bash
exiftool -Orientation#=6 -o portrait.jpg source-orientation.jpg
```

ALTO writes the upright pixels to a PNG that needs no orientation tag.

```php
use Alto\Image\Image;

Image::open('portrait.jpg')
    ->orient()
    ->png()
    ->save('orient.png');
```

## Options

No options.

## Edge cases

- Orientation 1 leaves pixels unchanged.
- Orientations 5 through 8 swap width and height.
- Missing orientation metadata is treated as orientation 1.
- The explicit call is optional for ordinary image requests.
- Metadata output remains controlled by the encoding policy.

## Driver support

GD, Imagick, and Vips support `orient()` exactly.
