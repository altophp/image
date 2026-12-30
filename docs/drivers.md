# Drivers

A driver is the backend that decodes, transforms, and encodes the pixels: GD,
Imagick, or Vips. ALTO Image chooses one for each request, among the drivers
installed on the machine.

```php
use Alto\Image\Driver\Gd\GdDriver;
use Alto\Image\Driver\Imagick\ImagickDriver;
use Alto\Image\Driver\Vips\VipsDriver;

foreach ([new ImagickDriver(), new VipsDriver(), new GdDriver()] as $driver) {
    $available = $driver->capabilities()->isAvailable();

    echo $driver->name().': '.($available ? 'available' : 'not installed')."\n";
}
```

```text
imagick: not installed
vips: available
gd: not installed
```

This output comes from a machine with libvips only. `vendor/bin/image doctor`
prints the same list with the formats each driver reads and writes.

| Driver | Library | PHP needs |
| --- | --- | --- |
| [Imagick](drivers/imagick.md) | ImageMagick | `ext-imagick` 3.7 or later |
| [Vips](drivers/vips.md) | libvips 8.15 or later | `ext-ffi` and `jcupitt/vips` |
| [GD](drivers/gd.md) | libgd | `ext-gd` |

## Selection

Before it decodes anything, ALTO asks each installed driver, in the order
Imagick, Vips, GD, whether it can read the source format, apply every
operation, and write the output. Each answer is exact, approximate, or no:

- the first driver that can do everything exactly renders the request;
- otherwise, the first driver that can do everything, some of it
  approximately;
- otherwise, the request throws `UnsupportedOperationException`, with the
  refusal of each driver.

The choice is made per request, so two requests in one application can render
on two drivers. Selection never decodes: a refusal costs a header read.

## Exact and approximate

An approximation still produces the projected size, with pixels that differ
from the exact result: a blur built from repeated small kernels, a rotated
edge a pixel off, the first frame of an animation.

Call [`render()`](encoding.md#inspect-a-rendered-image) to check a particular
output. `$result->isExact()` tells you whether the driver reported any
approximations. `$result->degradations` lists them.

| Feature | GD | Imagick | Vips |
| --- | --- | --- | --- |
| SVG sources | No | Yes | Yes |
| Animated output | No | Yes | No |
| Metadata kept | No | Yes | Yes |
| Color profile conversion | No | Yes | Yes |
| Exact blur | No | Yes | Yes |
| Exact sharpen, adjust, tint | No | Yes | No |
| Exact rotation by any angle | Yes | No | No |

Every driver performs resizing, cropping, padding, trimming, flips,
orientation, flattening, overlays, grayscale, invert, and pixelate exactly,
and quarter-turn rotations too. The format lists come from each build:
Imagick from its ImageMagick delegates and the LCMS library for color
profiles, Vips from its libvips loaders and savers.

## Pin a driver

`using()` restricts a request to one driver:

```php
// Continued from the previous snippet.
use Alto\Image\Image;

$thumbnail = Image::open('photo.jpg')->using(new VipsDriver())->fit(320)->webp();

echo $thumbnail->size()."\n";
```

```text
320x180
```

A pinned driver that cannot perform the request throws
`UnsupportedOperationException`, with no fallback to another driver. The
driver becomes part of the signature: a store keeps separate files for a
pinned request and the same request left to selection.

Pin a driver when an `escape()` closure expects its native image object.
For reproducible output across machines, also match the versions and build
options of the underlying libraries. Set `using()` on the
source request before deriving an [image set](image-sets.md) from it: all
members share one driver.

## Third-party drivers

Any class that implements `DriverInterface` can render requests through
`using()`. Selection only considers the three built-in drivers.
[Writing a driver](drivers/writing-a-driver.md) covers the contract.

## Check driver support

- `Alto\Image\Exception\UnsupportedOperationException`: no installed driver,
  or the pinned one, can read the source, apply an operation, or write the
  output. The message lists each driver's refusal.
- `Alto\Image\Exception\DriverException`: the selected driver failed while
  decoding, transforming, or encoding, for example on a file its decoder
  rejects. The message names the driver and the step.
