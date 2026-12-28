# Image formats

ALTO Image knows ten image formats, from JPEG to SVG. Knowing a format lets it
read the file header and describe the format; reading and writing the pixels
depend on the driver installed on the machine.

```php
use Alto\Image\Format;

$format = Format::of('image/webp');

echo $format->value."\n";
echo $format->extension()."\n";
echo $format->mime()."\n";
echo $format->defaultQuality()."\n";
```

```text
webp
webp
image/webp
80
```

`Format::of()` accepts a format name, an extension with or without its dot,
or a media type, in any case: `jpg`, `.tiff`, `JPEG`, and `image/svg+xml` all
resolve. An unknown value throws `InvalidArgumentException`;
`Format::tryFromExtension()` and `Format::tryFromMime()` return `null`
instead.

## Known formats

| Format | Extensions | Alpha | Animation |
| --- | --- | --- | --- |
| JPEG | `jpg`, `jpeg`, `jpe`, `jfif` | No | No |
| PNG | `png` | Yes | No |
| WebP | `webp` | Yes | Yes |
| AVIF | `avif`, `avifs` | Yes | Yes |
| JPEG XL | `jxl` | Yes | Yes |
| HEIC | `heic`, `heif`, `hif` | Yes | Yes |
| TIFF | `tif`, `tiff` | Yes | No |
| GIF | `gif` | Yes | Yes |
| BMP | `bmp`, `dib` | No | No |
| SVG | `svg`, `svgz` | Yes | No |

Alpha and animation describe what the file format can hold. Each case also
answers `isLossy()`, `isVector()`, and `defaultQuality()`, the quality used
when you set none: 82 for JPEG and TIFF, 80 for WebP, 75 for JPEG XL, 55 for
AVIF and HEIC.

## Headers

ALTO determines the format from the bytes and reads the dimensions and
orientation without decoding pixels. The filename extension can differ from
the actual format.

For classic TIFF files, the first image directory can follow the pixel data.
ALTO reads the directory at the offset recorded in the header. File probes
read at most 256 KiB for TIFF metadata, even when the directory is several
megabytes into the file. Stream sources are buffered within the configured
[`maxBytes` limit](safety.md#limits).

```php
use Alto\Image\Image;

// A JPEG photo saved under a .png name.
copy('photo.jpg', 'upload.png');

$metadata = Image::open('upload.png')->sourceMetadata();

echo $metadata->format->value."\n";
echo $metadata->size."\n";
```

```text
jpeg
1600x900
```

`sourceMetadata()` describes the source as displayed: a JPEG stored in
landscape with an EXIF rotation reports its portrait size and orientation 1.
`metadata()` projects the output when its dimensions are known. Some metadata
is estimated from the header. For example, an animation can be detected
without counting all its frames.

## Read and write support

Each driver reads and writes the formats its build was compiled with: GD
through its bundled libraries, Imagick through ImageMagick delegates, Vips
through libvips loaders and savers. A driver can read a format it cannot
write: the same libvips build may load AVIF and lack an AVIF saver.

`vendor/bin/image doctor` prints both lists for every driver. In code, a
driver's `capabilities()` returns them as `Format` cases:

```php
use Alto\Image\Driver\Vips\VipsDriver;
use Alto\Image\Format;

$capabilities = (new VipsDriver())->capabilities();

echo implode(' ', array_map(fn (Format $format): string => $format->value, $capabilities->writes))."\n";
var_dump($capabilities->canWrite(Format::Avif));
```

```text
jpeg png webp jxl tiff gif bmp
bool(false)
```

This output comes from a libvips 8.15 build that lacks an AVIF saver.
Without libvips, both lists come back empty: install it to fill them.
Requests need no such check: when no installed driver can read the source or write the output, rendering throws
`UnsupportedOperationException` before decoding, with each driver's refusal.

## Vector and animated sources

An SVG source is rasterized at the size its header declares, by Imagick, or
by Vips when libvips is built with librsvg. With GD alone, convert SVG files
before opening them.

An animated source keeps its frames only with Imagick and an output format
that holds animation: each operation then runs on every frame. Vips, GD, and
any static output take the first frame.

---

The output format is part of the request: [Encoding](encoding.md) chooses it,
with its quality, its effort, and a size ceiling.
