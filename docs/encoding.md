# Render an image

Choose an output format and quality before you render an image. You can
also control how much time the encoder spends compressing the image and
set a maximum file size.

```php
use Alto\Image\Image;

$thumbnail = Image::open('photo.jpg')->fit(320);

echo $thumbnail->webp(75)."\n";
echo $thumbnail->jpeg()."\n";
echo $thumbnail."\n";
```

```text
photo.jpg -> inside=320x webp q75
photo.jpg -> inside=320x jpeg q82
photo.jpg -> inside=320x source
```

Without a quality, a lossy format takes its default: 82 for JPEG.
Without any encoding call, the output keeps the source format unless
`save()` recognizes a different format in the destination filename.

## Output format

A named method or `encode(format: ...)` sets the format. When the request sets
none, `save()` takes it from the extension of the path, and keeps the source
format for an unknown extension:

```php
// Continued from the previous snippet.
use Alto\Image\Exception\InvalidArgumentException;

$thumbnail->save('thumbnail.webp');

echo Image::open('thumbnail.webp')->sourceMetadata()->format->value."\n";

try {
    $thumbnail->jpeg()->save('thumbnail.png');
} catch (InvalidArgumentException $exception) {
    echo $exception->getMessage()."\n";
}
```

```text
webp
Cannot save jpeg bytes to a .png path. Change the path or the configured format.
```

A mismatch throws before decoding. `$image->format()` gives the format used
by `bytes()`, `render()`, `dataUri()`, and `store()`. A format inferred from the
path applies only to that call to `save()`.

When the request changes nothing, keeps the source format, and keeps all
metadata with `keepMetadata()`, ALTO skips the decode and returns the source
file, byte for byte.

## Inspect a rendered image

Use `bytes()` for an encoded string. Use `render()` when you also need the
final dimensions or driver diagnostics. For example, trimming a border
requires reading the pixels to find its width.

```php
// Continued from the previous snippet.
$result = Image::open('photo.jpg')->trim()->webp(80)->render();

echo $result->size().' '.$result->format()->value.' '.$result->length()." bytes\n";

foreach ($result->degradations as $note) {
    echo $note."\n";
}
```

The `Result` holds the encoded string in `$result->bytes`. Reuse it to avoid
rendering twice. `$result->metadata` includes the measured size and byte count.
`$result->dataUri()` builds a data URI from the same bytes.

`$result->driver` names the selected driver. `$result->duration` is the elapsed
time in seconds. `$result->copied` is true when the driver passed the source
bytes through unchanged. `$result->isExact()` is true when there are no
reported approximations. For instance, GD reports how many passes of its
fixed blur kernel it used to approximate a requested sigma.

## Named formats

One method per common format sets the format and its usual options:

- `jpeg(quality, progressive)`: `progressive` defaults to `true`.
- `png(effort)`: lossless, so `effort` is its only setting.
- `webp(quality, effort, lossless)`.
- `avif(quality, effort, lossless)`.

Every argument is optional. `quality` ranges from 1 to 100. `effort` is an
`Effort` case, which trades encoding time for size:

- `Effort::Fast`: the fastest setting of the encoder, for previews.
- `Effort::Balanced` (default): the encoder's own default.
- `Effort::Best`: the smallest output, for files rendered once and cached.

For lossless WebP, call `webp(lossless: true)` without a quality. GD, Imagick
and Vips support this mode when their WebP encoder is available. Lossless AVIF
and JPEG XL require Vips with the corresponding encoder.

## All options

`encode()` reaches every option, for any format the driver writes:

- `format` (`?Format`, `null`): output format; `null` keeps the source format.
- `quality` (`?int`, `null`): 1 to 100, lossy formats only; `null` takes the
  format default.
- `effort` (`?Effort`, `Effort::Balanced`): encoding time against size.
- `metadata` (`?MetadataPolicy`, `MetadataPolicy::ColorProfile`): the source
  metadata kept in the output, see [Safety](safety.md).
- `maxBytes` (`?int`, `null`): a ceiling on the encoded size.
- `progressive` (`?bool`, `true`): progressive JPEG; configurable for JPEG
  only.
- `lossless` (`?bool`, `false`): lossless WebP, AVIF, or JPEG XL; excludes
  `quality`.

Options carry over while they apply. `->jpeg(70)->webp()` keeps quality 70,
while `->jpeg(70)->png()` drops it. The same rule applies to each output of
`formats()`. Switching away from JPEG drops its progressive setting.
Choosing lossless mode clears an earlier quality and setting a quality
turns off lossless mode. Passing both in one call throws.

## Size ceiling

`maxBytes` makes the encoder search for the highest quality whose output fits,
starting from the requested quality and encoding several times when needed.
A lossless format is encoded once and checked against the ceiling. When no
acceptable quality fits, rendering throws `DriverException` and writes
nothing:

```php
// Continued from the previous snippet.
use Alto\Image\Exception\DriverException;
use Alto\Image\Format;

try {
    Image::open('photo.jpg')->encode(Format::Png, maxBytes: 10)->bytes();
} catch (DriverException $exception) {
    echo $exception::class."\n";
}
```

```text
Alto\Image\Exception\DriverException
```

## Format compatibility

These combinations throw `Alto\Image\Exception\InvalidArgumentException` when
the request is built:

- a quality outside 1 to 100, or a quality for PNG, GIF, BMP, or SVG;
- `progressive` set for a format other than JPEG;
- `lossless` with a quality, or for a format other than WebP, AVIF, or
  JPEG XL;
- a format set on the request that differs from the extension given to
  `save()`.

A format the installed drivers cannot write throws
`Alto\Image\Exception\UnsupportedOperationException` before decoding:
`vendor/bin/image doctor` lists what each driver writes.

---

One request encodes one output. To publish the same picture as WebP and as a
fallback JPEG, an [image set](image-sets.md) renders both from one decode.
