# Image safety

An uploaded image is untrusted input. Before a decoder runs, ALTO Image checks
the source header against size limits; when it writes, it leaves out EXIF,
IPTC, and XMP metadata, so a photo's GPS position stays off your site.

```php
use Alto\Image\Exception\LimitExceededException;
use Alto\Image\Image;
use Alto\Image\Limits;

// photo.jpg: 1600 x 900, 1,440,000 pixels.
$upload = Image::open('photo.jpg')->within(new Limits(maxPixels: 1_000_000));

try {
    $upload->fit(400)->webp()->bytes();
} catch (LimitExceededException $exception) {
    echo $exception::class."\n";
}
```

```text
Alto\Image\Exception\LimitExceededException
```

The check reads the header only: a file that declares 50,000 by 50,000 pixels
fails before any memory is allocated for them. This matters most with GD,
whose pixel buffers can sit outside PHP's `memory_limit`.

## Limits

Every render checks the source against a `Limits` policy. Without `within()`,
the request uses these defaults:

- `maxPixels` (int, `50_000_000`): width times height of the source.
- `maxDimension` (int, `32_768`): the longest side, which catches 1 by
  2,000,000,000 shapes.
- `maxFrames` (int, `512`): frames of an animated source.
- `maxBytes` (int, `268_435_456`, 256 MiB): size of the encoded source.
- `failOn` (`FailOn`, `FailOn::Truncated`): which decoding problems fail the
  render.
- `strict` (bool, `true`): also check each output and each intermediate size.

With `strict`, ALTO checks the projected output before decoding. For example,
`cover(40000, 40000, scaling: Scaling::Both)` exceeds the default limits.
Drivers also check intermediate dimensions during rendering, even if a
later crop would shrink the result.

`within()` sets the policy for one request and every output derived from it.
Pass all values you need in one `Limits`: omitted ones keep their defaults.
`Limits::none()` turns every check off; keep it for files your application
produced.

## Truncated files

An upload cut short still decodes in most image libraries, with no error: the
missing rows come back gray or repeated. Under the default policy, ALTO
compares the last bytes of a JPEG, PNG, or GIF with the ending its format
requires, and refuses a file that stops early:

```php
// Continued from the previous snippet.
use Alto\Image\Exception\CorruptImageException;

file_put_contents('cut.jpg', substr(file_get_contents('photo.jpg'), 0, -20));

try {
    Image::open('cut.jpg')->fit(400)->webp()->bytes();
} catch (CorruptImageException $exception) {
    echo $exception::class."\n";
}
```

```text
Alto\Image\Exception\CorruptImageException
```

`FailOn` sets how strict the decoding is:

- `FailOn::None`: decode whatever bytes parse.
- `FailOn::Truncated` (default): fail on a file that ends early.
- `FailOn::Error`: fail on decoder errors, tolerate ordinary warnings.
- `FailOn::Warning`: fail on any decoder warning.

## Metadata

A camera writes the place, the time, the device, and sometimes the owner's
name into EXIF, IPTC, and XMP blocks. The output keeps them only when you ask.
The color profile (ICC) is kept by default, because the same pixel values look
different without it.

- `MetadataPolicy::ColorProfile` (default): keep the color profile, remove
  EXIF, IPTC, and XMP. `keepColorProfile()` sets it back.
- `MetadataPolicy::Strip`: remove the color profile too.
  `withMetadata(MetadataPolicy::Strip)` sets it.
- `MetadataPolicy::Keep`: keep everything the driver can carry.
  `keepMetadata()` sets it.

If you used `MetadataPolicy::Copyright` in 0.8, choose one of the policies
above. ALTO no longer offers a copyright-only option. To publish a credit
without exposing other metadata, keep the default policy and display the
credit alongside the image.

`metadata()->hasMetadata` projects the result before rendering: `true` for
a source with EXIF under `Keep`, `false` under the two other policies.

Removing metadata means encoding the image again, even when nothing else
changes: a header read cannot prove that no private block hides further in
the file. Only `keepMetadata()` on an otherwise unchanged request returns the
source bytes as they are.

GD writes images with no metadata and no color profile. Under the default policy, a source
with an embedded color profile makes GD refuse the request: the render throws
`UnsupportedOperationException`, unless Imagick or Vips can do it. To render
such files with GD alone, strip the profile with `withMetadata(MetadataPolicy::Strip)`.

## Untrusted input

- Resolve source paths that come from users against the directory you serve
  from, and refuse anything outside it, before `Image::open()`.
- Parse transform strings that come from users with an allowlist:
  `Transform::parse($value, only: ['cover', 'crop', 'sharpen'])`.
  [Transform strings](transform.md#transform-strings) shows the refusal.
- Leave `overlay` out of that allowlist unless the application resolves its
  path: the string names a file on the server.
- Keep finite limits on every request that reads an upload.
- Treat `escape()` closures as application code: they receive raw driver
  objects, and no limit applies inside them.

`Image::open()` also accepts a `Source`: `Source::bytes($bytes, 'upload')` for
an upload in memory, `Source::stream($resource, 'upload')` for a
stream. ALTO buffers streams once, up to the configured
byte ceiling. File sources can read a TIFF directory directly at its offset.

Report a suspected vulnerability through the
[organization security policy](https://github.com/altophp/.github/blob/main/.github/SECURITY.md).

## Check the source

`Image::open()` defers reading the source until `size()`, `signature()`
or a render needs it. Catch `ImageExceptionInterface` around the whole
operation. For a missing file, this example prints the class and path.

```php
use Alto\Image\Exception\ImageExceptionInterface;
use Alto\Image\Image;

try {
    Image::open('missing.jpg')->fit(1600, 1600)->webp()->bytes();
} catch (ImageExceptionInterface $exception) {
    echo $exception::class."\n";
    echo $exception->getMessage()."\n";
}
```

```text
Alto\Image\Exception\SourceNotFoundException
No such file: "missing.jpg".
```

Use the specific class in `Alto\Image\Exception` to decide what to do next.

- `SourceNotFoundException` means the path is missing or unreadable.
  Check permissions and confirm the path is inside the allowed directory.

- `LimitExceededException`: the source or a projected size exceeds a limit.
  The message names the value and the limit.
- `CorruptImageException`: the header is unreadable, or the file ends early
  under `FailOn::Truncated`.
- `UnsupportedOperationException`: no installed driver can honor the request,
  for example a color profile to keep with GD alone.

Reject corrupt uploads. Keep the configured limits for untrusted files.
For a driver selection problem, run `vendor/bin/image doctor` on the
target machine and [check driver support](drivers.md#check-driver-support).
Exceptions from application callbacks pass through unchanged.
