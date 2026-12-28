# Image sets

An image set holds several outputs of one source, such as the widths and
formats of a responsive image. It renders them in one batch: the source
decodes once, and outputs with the same operations share the transformed
pixels.

```php
use Alto\Image\Format;
use Alto\Image\Image;

$set = Image::open('photo.jpg')
    ->cover(ratio: 16 / 9)
    ->widths(640, 960)
    ->formats(Format::Webp, Format::Jpeg);

foreach ($set as $index => $image) {
    echo $index.' '.$image->size().' '.$image->metadata()->format->value."\n";
}
```

```text
0 640x360 webp
1 640x360 jpeg
2 960x540 webp
3 960x540 jpeg
```

`ImageSet` is immutable like `Image`, and every shaping and encoding method of
`Image` works on it, applied to each member.

## Multiply outputs

`widths()`, `heights()`, and `formats()` multiply the current outputs by their
arguments. Each output gives one member per value, in argument order, and
duplicates stay:

- `widths(...)` sets the width of the last resize; on a request with no
  resize, it adds one.
- `heights(...)` does the same for the height.
- `formats(...)` sets the output format.

When the last resize has a box or a ratio, a new width keeps its shape:
`cover(1600, 900)->widths(640)` gives 640 by 360. With a ratio alone, as in
the example, the ratio gives the height for each width.

Called on an `Image`, these methods return an `ImageSet`; called on a set,
they multiply every member.

## Combine different outputs

`and()` adds outputs of any other shape or encoding, derived from the same
source:

```php
// Continued from the previous snippet.
$photo = Image::open('photo.jpg');

$cards = $photo->cover(1200, 630)->jpeg(85)
    ->and($photo->cover(400, 400)->webp(80));

foreach ($cards as $image) {
    echo $image."\n";
}
```

```text
photo.jpg -> cover=1200x630 jpeg q85
photo.jpg -> cover=400x400 webp q80
```

Every member shares the source, the driver, and the limits. Set `using()` and
`within()` on the source request before deriving the outputs; `and()` throws
`InvalidArgumentException` for a request with another source, driver, or
limits. `ImageSet::of($first, ...$others)` builds a set from several `Image`
requests with the same checks.

## Read the members

- `count()` returns the number of outputs; the set is `Countable`.
- Iterating yields each member as an `Image`, with zero-based indexes.
- `images()` returns the same members as a list.
- `select(...$indexes)` returns a set of the chosen members, in the order of
  the indexes. An unknown index throws `InvalidArgumentException`.

## Render

The two calls below show different ways to consume the set. Choose one in
your application. Calling both can render the same output twice.

```php
// Continued from the previous snippet.
$files = $set->bytes();
$paths = $set->store('media');

echo count($files).' '.count($paths)."\n";
```

```text
4 4
```

- `bytes()` returns a list of encoded strings, in member order.
- `render()` returns one [Result](encoding.md#inspect-a-rendered-image) per
  member in the same order. Outputs share a decode and can share transformed
  pixels. Each result has its own diagnostics. Durations measure elapsed time
  from the start of the batch, so adding them would count shared work twice.
- `store()` writes each member to a [store](storage.md) and returns the list
  of paths, in member order. It renders only the members the store lacks,
  still in one batch.

A set has no `save()`: one path cannot name several files. Save members one
by one, or use a store.

## Limits and failures

- `widths()`, `heights()`, `formats()`, and `select()` without arguments throw
  `Alto\Image\Exception\InvalidArgumentException`.
- `and()` and `ImageSet::of()` throw `InvalidArgumentException` when the
  members differ by source, driver, or limits.
- A set renders with one driver: it must be able to perform every member.
  Otherwise rendering throws `Alto\Image\Exception\UnsupportedOperationException`
  before decoding.

---

A set renders all its members at once, which suits a build step or an upload
handler. Behind a URL, a [store](storage.md) renders on the first request and
serves the file afterwards.
