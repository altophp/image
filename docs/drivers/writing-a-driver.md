# Writing a driver

A driver connects ALTO Image to an image library. It answers questions during
selection, before any decode, then turns one negotiated plan into one encoded
string per output, in order.

```php
use Alto\Image\Driver\Capabilities;
use Alto\Image\Driver\DriverInterface;
use Alto\Image\Driver\Encoding;
use Alto\Image\Driver\Plan;
use Alto\Image\Driver\Support;
use Alto\Image\Driver\Vips\VipsDriver;
use Alto\Image\Format;
use Alto\Image\Image;
use Alto\Image\Metadata;
use Alto\Image\Operation\OperationInterface;

final class CountingDriver implements DriverInterface
{
    public int $batches = 0;

    public function __construct(private readonly DriverInterface $inner) {}

    public function name(): string
    {
        return 'counting';
    }

    public function capabilities(): Capabilities
    {
        return $this->inner->capabilities();
    }

    public function supports(OperationInterface $operation): Support
    {
        return $this->inner->supports($operation);
    }

    public function canDecode(Format $format): Support
    {
        return $this->inner->canDecode($format);
    }

    public function canEncode(Encoding $encoding, ?Metadata $source = null): Support
    {
        return $this->inner->canEncode($encoding, $source);
    }

    public function process(Plan $plan): array
    {
        ++$this->batches;

        return $this->inner->process($plan);
    }
}

file_put_contents('photo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="800"/>');

$driver = new CountingDriver(new VipsDriver());
$files = Image::open('photo.svg')->using($driver)->cover(ratio: 16 / 9)->widths(320, 640, 960)->webp()->bytes();

echo count($files).' outputs, '.$driver->batches." batch\n";
```

```text
3 outputs, 1 batch
```

This driver delegates to Vips and counts the calls to `process()`: the three
widths arrive as one plan. A driver of your own replaces the delegation with
calls to its library.

## The contract

`DriverInterface` has six methods:

- `name()`: a short name, used in error messages and by `doctor`.
- `capabilities()`: a `Capabilities` with the formats the build reads and
  writes, the support for each operation class, and notes for `doctor`. An
  empty read list means the driver is not installed.
- `supports($operation)`: whether the driver applies this operation, as a
  `Support` case.
- `canDecode($format)`: whether it reads this source format.
- `canEncode($encoding, $source)`: whether it writes this encoding, given the
  source metadata.
- `process($plan)`: renders the plan, returns a list of encoded strings.

The three questions answer with `Support::Exact`, `Support::Approximate`, or
`Support::No`. Answer `Approximate` when the result keeps the projected size
and differs in its pixels; answer `No` when the driver would have to ignore a
requirement, such as a color profile the policy says to keep. ALTO calls `process()`
only with work the driver accepted.

## Process a plan

A `Plan` carries the source, the oriented input metadata in `$plan->input`,
and one request per output. For each index:

- `$plan->isPassThrough($index)`: the output is the source file unchanged;
  return `$plan->source->contents()`.
- `$plan->operations($index)`: the operations to apply, in order.
- `$plan->output($index)` gives the projected metadata. The encoded size must
  match the projection when the transform is measurable. After a `trim()` or
  `escape()`, use the actual raster dimensions to report the output size.
- `$plan->requests[$index]->encoding->resolve($plan->input->format)`: the
  encoding with every default filled in.

Decode the source once, on the first output that needs pixels, and apply each
output's operations to a copy. Outputs with the same operations can share the
transformed pixels and differ only in encoding. Return the strings in the
order of the requests.

When the caller uses `render()`, the plan supplies an optional callback.
After encoding each output, call
`$plan->onOutput?->__invoke($index, $metadata, $notes, $copied)`. Pass the
measured output metadata, an array of diagnostic strings keyed by the
zero-based operation index, and a boolean indicating whether the driver
copied the source bytes unchanged. A runtime note replaces the prediction
for that operation. Keep returning the encoded strings from `process()`.

Without a callback report, ALTO uses the projected metadata or reads the
encoded header for an unpredictable size. It retains the negotiated
approximations, reports the batch duration and defaults `copied` to false.

Before `process()` runs, ALTO has checked the source limits, the truncation,
and the projected output sizes. The driver applies the EXIF orientation of
the source (`$plan->source->metadata()->orientation`) right after decoding,
checks the limits of each intermediate size with
`$plan->limits->checkOutput()`, and throws `DriverException` when its
library fails.

## Solve geometry

Resize, crop, and extend implement `Solvable`: given the current raster size,
`solve()` returns a `Placement` that says how to scale, crop, and pad.

```php
use Alto\Image\Size;
use Alto\Image\Transform;

$cover = Transform::parse('cover=320x240')->operations[0];
$placement = $cover->solve(new Size(768, 432));

printf(
    "scale %dx%d, crop %dx%d at %d,%d\n",
    $placement->scaleWidth,
    $placement->scaleHeight,
    $placement->cropWidth,
    $placement->cropHeight,
    $placement->cropX,
    $placement->cropY,
);
```

```text
scale 427x240, crop 320x240 at 53,0
```

Apply the steps in that order: scale to `scaleWidth` by `scaleHeight`, crop
when `hasCrop()`, then pad when `hasPad()`. Solve each operation against the
raster you hold at that point: a rotation or a trim before it changes the size.
When `cropIsDeferred()` returns `true`, the gravity is a `Focus`: the crop size
is fixed and its position is yours to choose from the pixels.

## Use the driver

Selection only tries the three built-in drivers. Pass yours with `using()`, on
the source request, before deriving outputs from it. To make it the default,
build every request through one factory in your application.

The tests that check the built-in drivers against each other live in the
`tests/` directory of the repository, outside the Composer package. Copy the scenarios that matter to your driver: projected sizes, batches in
order, pass-through, limits, malformed files, and byte ceilings.

---

A driver of your own sees the same plans as the built-in ones. Running the
cross-driver checks against it is the fastest way to find where its pixels
diverge.
