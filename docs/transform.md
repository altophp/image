# Transform images

A transform shapes the pixels of one output: resize it, crop or rotate it,
lay another image over it, filter it, recolor it. Each call appends one
operation to the request, and the operations run in call order when the image
renders.

```php
use Alto\Image\Image;

$photo = Image::open('source-landscape.webp');
$card = $photo->cover(400, 400)->rotate(90)->grayscale()->sharpen();

echo $card->transform()."\n";
echo $card->size()."\n";
```

```text
cover=400x400|rotate=90|grayscale|sharpen=1
400x400
```

The source decodes once, turns upright as its EXIF orientation says, then
each operation runs on the result of the previous one. `transform()` returns
the operations as a `Transform`, which prints as a string, and `size()`
projects the final size from the header alone. Each call returns a new
request: `$photo` keeps no operation.

## Resize

| Operation | Call | What it does |
| --- | --- | --- |
| [Cover](transform/cover.md) | `cover()` | Fills the box and crops what overflows |
| [Contain](transform/contain.md) | `contain()` | Fits the whole image in the box and pads the rest |
| [Fit](transform/fit.md) | `fit()` | Shrinks the whole image into the box, at its own ratio |
| [Scale](transform/scale.md) | `scale()` | Sets one side and keeps the ratio |
| [Stretch](transform/stretch.md) | `stretch()` | Fills the box and distorts the image |
| [Resize](transform/resize.md) | `resize()` | Takes the fit as an argument |

The [sample photo](assets/examples/source-landscape.webp) measures 768 by 432
pixels. Each fit handles the wider photo differently in a 320 by 240 box.

```php
// Continued from the previous snippet.
use Alto\Image\Fit;

echo 'cover   '.$photo->cover(320, 240)->size()."\n";
echo 'contain '.$photo->contain(320, 240, background: '#00b7ff')->size()."\n";
echo 'fit     '.$photo->fit(320, 240)->size()."\n";
echo 'stretch '.$photo->stretch(320, 240)->size()."\n";
echo 'outside '.$photo->resize(320, 240, Fit::Outside)->size()."\n";
```

```text
cover   320x240
contain 320x240
fit     320x180
stretch 320x240
outside 427x240
```

| Cover | Contain | Fit |
| --- | --- | --- |
| ![Surfboards cropped to 320 by 240](assets/examples/cover.webp) | ![Surfboards padded to 320 by 240](assets/examples/contain.webp) | ![Surfboards fitted to 320 by 180](assets/examples/fit.webp) |

`Fit::Outside`, reached through `resize()` only, covers the box and keeps the
whole image. Every resize shrinks by default and leaves a smaller source at
its resolution; pass a `Scaling` case to allow enlargement, as
[Cover](transform/cover.md#small-sources) shows.

## Geometry

| Operation | Call | What it does |
| --- | --- | --- |
| [Crop](transform/crop.md) | `crop()` | Cuts a rectangle without scaling |
| [Extend](transform/extend.md) | `extend()` | Adds a border of a background color |
| [Trim](transform/trim.md) | `trim()` | Removes a border of uniform color |
| [Rotate](transform/rotate.md) | `rotate()` | Turns the image by any angle |
| [Flip](transform/flip.md) | `flipHorizontal()`, `flipVertical()` | Mirrors the image |
| [Orient](transform/orient.md) | `orient()` | Applies the EXIF orientation |

## Composition

| Operation | Call | What it does |
| --- | --- | --- |
| [Flatten](transform/flatten.md) | `flatten()` | Lays transparent pixels on a background color |
| [Overlay](transform/overlay.md) | `overlay()` | Draws another image over this one |

## Filters

| Operation | Call | What it does |
| --- | --- | --- |
| [Blur](transform/blur.md) | `blur()` | Softens the image with a Gaussian blur |
| [Sharpen](transform/sharpen.md) | `sharpen()` | Strengthens edges with an unsharp mask |
| [Pixelate](transform/pixelate.md) | `pixelate()` | Averages the image into square blocks |

## Color

| Operation | Call | What it does |
| --- | --- | --- |
| [Adjust](transform/adjust.md) | `adjust()` | Changes brightness, contrast, saturation, gamma |
| [Grayscale](transform/grayscale.md) | `grayscale()` | Removes the color |
| [Invert](transform/invert.md) | `invert()` | Inverts every channel |
| [Tint](transform/tint.md) | `tint()` | Maps the image onto one hue |
| [Convert a color profile](transform/color-profile.md) | `convertColorProfile()` | Converts the pixels to another ICC profile |

## Projected size

`size()` and `metadata()` answer from the header and the operations, before
any pixel is decoded. `trim()` needs the pixels to locate the
border. A later `cover()`, `contain()`, or `stretch()` with both dimensions
and `Scaling::Both` makes the size predictable again.

```php
// Continued from the previous snippet.
use Alto\Image\Exception\UnmeasurableException;
use Alto\Image\Scaling;

try {
    $photo->trim()->size();
} catch (UnmeasurableException $exception) {
    echo $exception::class."\n";
}

echo $photo->trim()->cover(800, 450, scaling: Scaling::Both)->size()."\n";
```

```text
Alto\Image\Exception\UnmeasurableException
800x450
```

A request containing `escape()` cannot project its size, even after a fixed
resize. Use `$image->render()->size()` to get the measured dimensions.

## Transform strings

A transform prints as a string of operations separated by `|`, each with its
arguments after `=`. `Transform::parse()` reads that string back, and
`transformedBy()` applies it in place of the request's operations:

```php
// Continued from the previous snippet.
use Alto\Image\Transform;

$transform = Transform::parse('cover=1280x720,g:top-right|sharpen');

echo $photo->transformedBy($transform)->transform()."\n";
```

```text
cover=1280x720,g:top-right|sharpen=1
```

Most operations print under the name of their method. Six methods print under
another name: `fit()` and `scale()` as `inside`, `stretch()` as `fill`, both
flips as `flip`, and `convertColorProfile()` as `icc`.

A string that comes from a URL or a form is user input: pass the operations
the endpoint accepts in `only`, and any other name throws
`InvalidArgumentException`:

```php
// Continued from the previous snippet.
use Alto\Image\Exception\InvalidArgumentException;

try {
    Transform::parse('cover=800x450|overlay=/etc/passwd', only: ['cover', 'sharpen']);
} catch (InvalidArgumentException $exception) {
    echo $exception->getMessage()."\n";
}
```

```text
Unknown operation "overlay" in transform "cover=800x450|overlay=/etc/passwd". Known: cover, sharpen.
```

Leave `overlay` out of `only` unless the application resolves its path
itself: the string names a file on the server. [Safety](safety.md) lists the
other checks for untrusted input.

## Custom operations

`apply()` appends any `OperationInterface`. ALTO considers it during
[driver selection](drivers.md#selection). If no driver can handle it,
negotiation fails before decoding. An operation that also implements
`PortableOperationInterface` projects its output size, parses its arguments,
and prints as part of the transform string.

`escape()` passes the driver's own image object (`GdImage`, `Imagick`, or a
libvips `Image`) to a closure and uses what the closure returns. Pin the
driver with `using()` so the closure always receives the type it expects.
The closure runs application code on the pixels: keep it for trusted code.
Without an `identity` string, `signature()` and stores throw
`UnmeasurableException`, because a closure has no stable name. Pass one, and
change it whenever the closure changes.

## Validate operations

- Invalid arguments throw `Alto\Image\Exception\InvalidArgumentException` when
  the request is built.
- An operation no installed driver supports throws
  `Alto\Image\Exception\UnsupportedOperationException` before decoding, with
  each driver's refusal in the message.
- `size()` and `metadata()` throw `Alto\Image\Exception\UnmeasurableException`
  when the transform cannot project its output dimensions.
- Strict limits check the size after each operation as well as the final
  size, so a large intermediate image fails even when a later crop would
  shrink it: see [Safety](safety.md).

---

Operations shape one output. The same source can feed many: an
[image set](image-sets.md) renders several sizes and formats from one decode.
