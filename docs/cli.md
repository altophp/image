# Command line

Composer installs `vendor/bin/image` with the package. It tells what the
machine can render, reads image headers, and converts one file with a
transform string.

```bash
vendor/bin/image convert photo.jpg hero.webp "cover=320x240,g:top|sharpen"
```

```text
  source         photo.jpg  jpeg 1600x900
  projected      320x240
  written        hero.webp
```

## doctor

`doctor` prints the PHP version, the memory limit, whether FFI is on, and,
for each driver, the formats its build reads and writes:

```bash
vendor/bin/image doctor
```

```text
PHP 8.4.28   memory_limit=-1   ext-ffi=on

DRIVER                 READ                                      WRITE
imagick                not installed
vips (8.15.1)          jpeg png webp avif jxl heic tiff gif svg  jpeg png webp jxl tiff gif bmp
gd                     not installed

WARNINGS
  vips   animated formats are decoded as a single frame.
```

Run it on every server you deploy to. When PHP is linked against an external
libgd, whose pixel buffers sit outside `memory_limit`, `doctor` measures it
and says so under the GD line.

## info

`info` reads the header of one or more files without decoding the pixels.
Try it with the `portrait.jpg` copy from the [orientation example](transform/orient.md).

```bash
vendor/bin/image info portrait.jpg
```

```text
portrait.jpg
  format         jpeg  image/jpeg
  stored         768x432
  displayed      432x768
  orientation    6
  alpha          no
  frames         1
  color space    srgb
  metadata       exif, iptc or xmp present
  bytes          110,396
  signature      6d7d722660fcc7fbbeb0373828879d9b
  read           header only, no decoder involved
```

`displayed` appears when the EXIF orientation turns the image a quarter turn.
Without printing their content, `metadata` tells whether EXIF, IPTC, or XMP
blocks exist. `signature` is the source identity used in derivative names.
It depends on the file path and filesystem attributes, so your copy will
have a different signature.

## convert

`convert` takes a source, a destination, and an optional
[transform string](transform.md#transform-strings):

```bash
vendor/bin/image convert <source> <destination> [transform]
```

The destination extension sets the output format, with that format's default
quality. The command prints the source, the projected size, and the written
path. Running `convert` without arguments prints the usage and the list of
known operation names.

The command projects the output size before it writes the file. For a
standalone `trim()`, use [the PHP API](transform/trim.md) to write the
image without projecting its dimensions.

## Exit codes

- `0`: success.
- `1`: the image could not be processed. The command prints the exception
  class and its message, which names the cause and a remedy.
- `2`: an unknown command or a missing argument. The command prints its
  usage.
