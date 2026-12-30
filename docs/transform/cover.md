# Cover

Cover fills a box of an exact size: it scales the image until both sides reach
the box, then crops what overflows. Use it for thumbnails, cards, and hero
images, where the frame is fixed and the picture must keep its proportions.

```php
use Alto\Image\Image;

$photo = Image::open('source-landscape.webp');
$photo->cover(320, 240)->save('thumbnail.jpg');

echo Image::open('thumbnail.jpg')->sourceMetadata()."\n";
```

```text
jpeg 320x240
```

ALTO scales the [768 by 432 photo](../assets/examples/source-landscape.webp)
to 427 by 240, then keeps the middle 320 pixels. The crop cuts off part
of the black surfboard on the left.

| Source | `cover(320, 240)` |
| --- | --- |
| ![Three surfboards standing in the sand by the sea](../assets/examples/source-landscape.webp) | ![Black surfboard partly cropped on the left](../assets/examples/cover.webp) |

## Box

The box is the output size. Give both sides, or one side and a ratio. With a
single side, the source ratio gives the other one; with a ratio alone, the box
is the largest one of that ratio the source holds.

```php
// Continued from the previous snippet.
echo $photo->cover(320, 240)->size()."\n";
echo $photo->cover(320)->size()."\n";
echo $photo->cover(320, ratio: 1.0)->size()."\n";
echo $photo->cover(ratio: 1.0)->size()."\n";
```

```text
320x240
320x180
320x320
432x432
```

`size()` computes the result from the source header, before any pixel is
decoded. The ratio is the width divided by the height, so `16 / 9` describes a
landscape box. With both sides given, `ratio` plays no part and the two
sides set the box. A ratio on its own lets an [image set](../image-sets.md) derive
several widths of one shape: `cover(ratio: 16 / 9)->widths(640, 1280)`.

## Crop position

When the scaled image overflows the box, the gravity decides which part stays.
The default keeps the center. Three kinds of gravity exist:

- an anchor, `Anchor`: one of nine fixed positions, from `Anchor::TopLeft` to
  `Anchor::BottomRight`;
- a focal point, `FocalPoint`: the point of interest in coordinates from 0.0
  to 1.0, measured from the top-left corner; the box centers on it and stops
  at the image edges;
- a focus, `Focus`: `Focus::Attention` keeps the area with the strongest
  changes in brightness, `Focus::Entropy` the area with the most detail.

```php
// Continued from the previous snippet.
use Alto\Image\Anchor;
use Alto\Image\FocalPoint;
use Alto\Image\Focus;

echo $photo->cover(240, 360, gravity: Anchor::Left)->transform()."\n";
echo $photo->cover(240, 360, gravity: new FocalPoint(0.9, 0.5))->transform()."\n";
echo $photo->cover(240, 360, gravity: Focus::Attention)->transform()."\n";
```

```text
cover=240x360,g:left
cover=240x360,g:0.9x0.5
cover=240x360,g:attention
```

| `Anchor::Left` | Center (default) | `new FocalPoint(0.9, 0.5)` |
| --- | --- | --- |
| ![Black surfboard](../assets/examples/cover-left.webp) | ![White surfboard with a blue stripe](../assets/examples/cover-center.webp) | ![Blue surfboard](../assets/examples/cover-focal-point.webp) |

An anchor or a focal point gives the same crop on every driver. A focus is
resolved by the driver while it renders: the output size stays the one
`size()` projects, and the position comes from the pixels.

## Small sources

Cover shrinks images and leaves smaller ones at their resolution by default.
When the source is smaller than the box, the output keeps the box ratio: the
largest crop of that ratio the source holds. Pass `Scaling::Both` to get the
exact box whatever the source size.

```php
// Continued from the previous snippet.
use Alto\Image\Scaling;

echo $photo->cover(2000, 1000)->size()."\n";
echo $photo->cover(2000, 1000, scaling: Scaling::Both)->size()."\n";
```

```text
768x384
2000x1000
```

`Scaling` has four cases. Each one limits the scale; the crop to the box ratio
always happens:

- `Scaling::Down` (default): shrink a larger source, keep a smaller one at its
  resolution.
- `Scaling::Both`: shrink or enlarge to the exact box.
- `Scaling::Up`: enlarge a smaller source, keep a larger one at its
  resolution.
- `Scaling::None`: keep the source resolution and crop to the box ratio.

## Arguments

`cover()` returns a new `Image`, or a new `ImageSet` when called on a set, and
leaves the request it was called on as it was.

- `width` (`?int`, `null`): box width in pixels, at least 1.
- `height` (`?int`, `null`): box height in pixels, at least 1.
- `ratio` (`?float`, `null`): width divided by height, used when a side is
  missing.
- `gravity` (`Anchor|FocalPoint|Focus|null`, `Anchor::Center`): the part of the
  image the crop keeps.
- `scaling` (`?Scaling`, `Scaling::Down`): the scale directions allowed.

At least one of `width`, `height`, and `ratio` is required.

## Transform string

A cover prints as `cover=` followed by its box and its non-default arguments,
and `Transform::parse()` reads the same form:

```php
// Continued from the previous snippet.
use Alto\Image\Transform;

$transform = Transform::parse('cover=2000x1000,g:top,s:both');

echo $transform."\n";
echo $photo->transformedBy($transform)->size()."\n";
```

```text
cover=2000x1000,g:top,s:both
2000x1000
```

- The box comes first, as `WIDTHxHEIGHT`; either side may be empty, as in
  `x240`.
- `g`: an anchor in kebab case (`top-left`), a focus (`attention`,
  `entropy`), or a focal point (`0.9x0.5`).
- `s`: `down`, `both`, `up`, or `none`.
- `r`: the ratio as a decimal number, for a box given by its ratio alone, as
  in `cover=x,r:1.5`.

## Drivers

GD, Imagick, and Vips perform cover exactly. With a `Focus` gravity, each
driver scores the image its own way: Vips uses the libvips smart crop, GD and
Imagick score the brightness of a thumbnail. The output size is the same on
all three.

## Check crop dimensions

Invalid arguments throw `Alto\Image\Exception\InvalidArgumentException` when
the request is built, before any file is read:

```php
// Continued from the previous snippet.
use Alto\Image\Exception\InvalidArgumentException;

try {
    $photo->cover(0, 240);
} catch (InvalidArgumentException $exception) {
    echo $exception->getMessage()."\n";
}
```

```text
Resize width must be at least 1 pixel, got 0.
```

- A side under 1 pixel, a ratio that is not a positive finite number, or a
  call with no width, height, or ratio throws `InvalidArgumentException`.
- A focal point outside 0.0 to 1.0 throws `InvalidArgumentException` when it
  is constructed.
- A transform string with a malformed box, an unknown gravity, or an unknown
  scaling name throws `InvalidArgumentException` from `Transform::parse()`.

---

Cover gives up part of the image to fill the frame. When every pixel must
stay visible, [Contain](contain.md) keeps the whole image and pads the rest of
the box with a background color.
