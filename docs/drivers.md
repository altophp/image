# Drivers

ALTO Image selects Imagick when it is available, then Vips, then GD. Override selection for
one request with `using()`:

```php
use Alto\Image\Driver\Gd\GdDriver;
use Alto\Image\Image;

$bytes = Image::open('photo.jpg')
    ->using(new GdDriver())
    ->fit(1200, 1200)
    ->webp()
    ->bytes();
```

Run `vendor/bin/image doctor` for the formats and delegates available on the
current machine.

## Built-in drivers

- [GD](drivers/gd.md)
- [Imagick](drivers/imagick.md)
- [Vips](drivers/vips.md)

| Feature | GD | Imagick | Vips |
| --- | --- | --- | --- |
| Raster input and output | Depends on compiled formats | Depends on compiled delegates | Depends on compiled loaders and savers |
| Animated input | First frame only | Frame-by-frame for animated output; first frame for static output | First frame only |
| Vector input | No | Rasterized at declared size | Rasterized at declared size when built with rsvg |
| Metadata preservation | No | Supported where the delegate permits it | Supported where the saver permits it |
| ICC profile conversion | No | Requires LCMS | Built-in (`srgb`, `gray`, `cmyk`) or `icc_transform` |
| Local operation behavior | Some effects are approximate | Arbitrary-angle rotation may be approximate | Free-angle rotation, sharpen, adjust, tint may be approximate |
| Batch execution | One decode per rendered source batch | One decode per rendered source batch | One decode per rendered source batch |

GD first-frame reads and vector rasterization are reported as `Approximate`,
not silent exact support. Encoding effort and policy options can also vary by
format and driver.

## Capability levels

Drivers answer each concrete request with one of three levels:

- `Exact`: performed as specified.
- `Approximate`: performed with a documented degradation.
- `No`: refused during negotiation.

Inspect `$image->plan()->degradations` for negotiated driver approximations.
Negotiation fails before decoding when no driver can perform the request.

Call [`render()`](formats.md#inspect-a-rendered-image) to check a particular
output. `$result->isExact()` tells you whether the driver reported any
approximations. `$result->degradations` lists them.

## Third-party drivers

Implement `DriverInterface` and verify it with the public conformance toolkit.
See [Writing a driver](drivers/writing-a-driver.md).

The driver contract reports a name, build capabilities, support for each
operation, decode support for a source format, encode support for an output
request, and processes one negotiated `Plan`. `Capabilities` exposes the exact
read and write formats plus diagnostic notes for the installed build.

The supported testing namespace contains `ArrayDriver`, `Corpus`,
`DriverTestCase`, and `ImageAssertions`. Extend `DriverTestCase` to apply the
same behavioral contract used by the built-in drivers.
