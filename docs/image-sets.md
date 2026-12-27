# Image sets

An `ImageSet` represents several outputs derived from one source. Missing
outputs are rendered together so the selected driver can decode the source once.

## Multiply widths and formats

```php
use Alto\Image\Format;
use Alto\Image\Image;

$set = Image::open('photo.jpg')
    ->cover(ratio: 16 / 9)
    ->widths(640, 960, 1280)
    ->formats(Format::Webp, Format::Avif);

$paths = $set->store('public/media');
```

This request contains six outputs. `widths()`, `heights()`, and `formats()`
multiply the current outputs, preserve order, and do not remove duplicates.

If a resize already defines a box ratio, changing one axis preserves that
ratio. For example, `cover(1600, 900)->widths(640, 1280)` produces 640x360 and
1280x720 outputs.

## Combine different outputs

Use `and()` when outputs differ by more than one dimension or format:

```php
use Alto\Image\Image;

$source = Image::open('photo.jpg');

$set = $source->cover(1600, 900)->webp(82)
    ->and($source->cover(600, 400)->webp(80))
    ->and($source->cover(160, 160)->webp(75));

$paths = $set->store('public/media');
```

All members must share the same source, limits, and driver. Configure `using()`
and `within()` before deriving the individual outputs.

## Inspect and select outputs

`ImageSet` implements `Countable` and `IteratorAggregate`:

```php
foreach ($set as $index => $image) {
    echo $index . ': ' . $image->size() . PHP_EOL;
}

$subset = $set->select(0, 2);
```

Indexes are zero-based. `select()` preserves the requested order.

## Render or store

`bytes()` returns one encoded string per output in memory. `store()` writes
each derivative to a signature-keyed store and returns the ordered paths. `ImageSet` has no
`save()` method because one path cannot name several outputs.

[`render()`](formats.md#inspect-a-rendered-image) returns one `Result` per
member in the same order. Outputs share a decode and can share transformed
pixels. Each result has its own diagnostics. Durations measure elapsed time
from the start of the batch, so adding them would count shared work twice.

The one-decode guarantee applies to outputs rendered in the same batch. A store
renders only its missing outputs together; existing derivatives are reused.

`images()` returns the ordered member requests and `count()` returns their
number. Iteration uses zero-based indexes. Like `Image`, every fluent change
returns a new value and leaves the existing set unchanged.
