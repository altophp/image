# Image errors

Every exception ALTO Image throws implements
`Alto\Image\Exception\ImageExceptionInterface`. Catch the interface where a
request, a job, or a command turns any image failure into one application
error, and a concrete class where a recovery exists.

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

`Image::open()` reads nothing, so a missing file fails at the first call that
needs the source: `size()`, `signature()`, or a render. All classes below live
in `Alto\Image\Exception`. Exceptions thrown by your own callbacks, such as an
`escape()` closure or a store's critical section, reach you as thrown.

## Input

- `SourceNotFoundException`: the source path is missing or unreadable. Check
  the path, and resolve user paths against an allowed directory.
- `CorruptImageException`: the header is unreadable, the bytes are not an
  image, or the file ends early under the default `FailOn::Truncated`
  policy. Reject the upload.
- `LimitExceededException`: the source, or a projected or intermediate size,
  exceeds a `Limits` value. The message names the value and the limit. Reject
  the upload, or raise the limit for trusted sources.

## Requests

- `InvalidArgumentException`: an argument is out of range or a combination is
  invalid, such as a quality for PNG or a format that contradicts the
  `save()` extension. It extends PHP's `InvalidArgumentException` and is thrown
  when the request is built, before any file is read.
- `UnmeasurableException` extends `LogicException`. When the output size
  depends on pixels, use `render()->size()` to measure it. An `escape()`
  callback needs an explicit `identity` for `signature()` and storage.

## Rendering

- `UnsupportedOperationException`: no installed driver, or the pinned one,
  can read the source, apply an operation, or write the output. Thrown before
  decoding, with each driver's refusal in the message. Run
  `vendor/bin/image doctor` on that machine.
- `DriverException`: the selected driver failed while decoding, transforming,
  or encoding, or no quality meets a `maxBytes` ceiling. The message names the
  driver and the step.
- `StoreException`: a file or a store could not be written, or a critical
  section returned something other than the paths of its work. Check
  permissions and free space on the destination.

All classes except `InvalidArgumentException` and `UnmeasurableException`
extend `RuntimeException`.
