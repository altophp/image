# ALTO Image

ALTO Image resizes, crops, and converts images in PHP. You describe each
output as an immutable request. Group requests in an image set to produce
multiple sizes and formats from one decode.

```php
use Alto\Image\Image;

$hero = Image::open('photo.jpg')->cover(800, 450)->webp(80);

echo $hero."\n";
echo $hero->size()."\n";

$hero->save('hero.webp');

echo Image::open('hero.webp')->sourceSize()."\n";
```

```text
photo.jpg -> cover=800x450 webp q80
800x450
800x450
```

For this cover, ALTO computes the output dimensions from the source header.
Operations such as `trim()` need the pixels. Use
[`render()`](encoding.md#inspect-a-rendered-image) to inspect the result.
ALTO checks image dimensions before decoding and strips EXIF, IPTC, and XMP
metadata by default.

## Documentation

- [Installation](installation.md): install the package and check what the
  machine can render.
- [Getting started](getting-started.md): write a first cover, then three
  widths of it from one decode.

## Outputs

- [Transform](transform.md): resize, crop, compose, filter, and recolor the
  pixels.
- [Encoding](encoding.md): choose the output format, quality, effort, and
  size ceiling.
- [Formats](formats.md): the formats ALTO knows, and the ones a driver reads
  and writes.
- [Image sets](image-sets.md): render several outputs from one source decode.
- [Analysis](analysis.md): extract dominant colors and compare images.

## Production

- [Storage](storage.md): save one file, or store derivatives under stable
  names.
- [Safety](safety.md): limit untrusted sources and control metadata.
- [Drivers](drivers.md): how GD, Imagick, and Vips are chosen.
- [CLI](cli.md): inspect drivers, read headers, and convert files from the
  terminal.
- [Errors](errors.md): the exceptions and when each one is thrown.
- [Benchmark harness](benchmark.md): compare ALTO with libvips and
  ImageMagick on the same workloads.
