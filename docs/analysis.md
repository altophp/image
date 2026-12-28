# Image analysis

An analyzer answers one question about an image from a small copy of its
pixels. It can identify dominant colors or compare two images.

Download the [test card](assets/examples/source-landscape.png) as
`source-landscape.png` to run these examples. The sample values come from
Imagick and can vary with the driver and its version.

```php
use Alto\Image\Analyzer\DominantColors;
use Alto\Image\Image;

foreach (Image::open('source-landscape.png')->analyze(new DominantColors(count: 3)) as $color) {
    echo $color['color'].' '.$color['share']."\n";
}
```

```text
#e9e6e1 0.7122
#afadab 0.168
#0f0e10 0.1029
```

`analyze()` renders the request, operations included, into a raster of at
most 64 pixels on its longest side, then passes that raster to the analyzer.
The analyzer sees only the thumbnail. The driver may still decode the full
source to produce it.

## Dominant colors

`DominantColors` sorts the visible pixels into color buckets and returns the
largest buckets first. Each item contains the following values.

- `color`: the average color of the bucket, as a CSS hexadecimal string;
- `packed`: the same color as an integer, `0xAARRGGBB`;
- `share`: the part of the visible pixels in the bucket, from 0 to 1, rounded
  to four decimals.

For compatibility with 0.8, each item also includes `colour` as an alias of
`color`. Both keys appear in JSON. The `colour` key is deprecated and will
be removed in 1.0.

The off-white background and the light gray cells share a bucket.
The first result, `#e9e6e1`, averages their colors. Increase `levels` to
distinguish more shades. Only pixels with an alpha of 128 or higher count.

- `count` (int, `5`): the number of colors returned, at least 1.
- `levels` (int, `4`): the steps per channel that form the buckets, from 2 to
  16; 4 gives 64 buckets, 8 gives 512 finer ones.

## Compare images

`PerceptualHash` reduces an image to a 64-bit hash. Resizing or recompressing
an image can change some bits even when the images look alike.
`PerceptualHash::distance()` counts the bits that differ between two hashes:

```php
use Alto\Image\Analyzer\PerceptualHash;
use Alto\Image\Image;

Image::open('source-landscape.png')->fit(300)->jpeg(40)->save('thumbnail.jpg');

$hash = new PerceptualHash();
$original = Image::open('source-landscape.png')->analyze($hash);
$thumbnail = Image::open('thumbnail.jpg')->analyze($hash);
$mirrored = Image::open('source-landscape.png')->flipHorizontal()->analyze($hash);

echo PerceptualHash::distance($original, $thumbnail)."\n";
echo PerceptualHash::distance($original, $mirrored)."\n";
```

```text
10
30
```

The hash is a string of 16 hexadecimal digits. In this example the JPEG
thumbnail differs from the original by 10 bits and the mirrored image by
30. Compare known pairs from your collection to choose a distance threshold
for detecting near duplicates.

## Write an analyzer

An analyzer implements `AnalyzerInterface` and receives a `Raster`:

```php
use Alto\Image\Analyzer\AnalyzerInterface;
use Alto\Image\Analyzer\Raster;
use Alto\Image\Image;

/**
 * @implements AnalyzerInterface<float>
 */
final class Brightness implements AnalyzerInterface
{
    public function analyze(Raster $raster): float
    {
        $total = 0.0;

        for ($y = 0; $y < $raster->height; ++$y) {
            for ($x = 0; $x < $raster->width; ++$x) {
                $total += $raster->luma($x, $y);
            }
        }

        return round($total / ($raster->width * $raster->height), 1);
    }
}

echo Image::open('source-landscape.png')->analyze(new Brightness())."\n";
```

```text
197.2
```

A raster exposes:

- `width` and `height`: at most 64 each;
- `rgba($x, $y)`: the red, green, blue, and alpha values, from 0 to 255;
- `luma($x, $y)`: the perceived brightness, from 0 to 255;
- `at($x, $y)`: the pixel as a packed `0xAARRGGBB` integer;
- `resampledTo($size)`: a square copy of the given size.

The raster carries no driver object, so an analyzer runs the same on GD,
Imagick, and Vips. With GD, every pixel arrives opaque: flatten the image
onto a known background first when transparency matters.

## Limits and failures

- `analyze()` renders the request: it applies the request's limits and
  throws the same exceptions as `bytes()`, from `Alto\Image\Exception`.
- `DominantColors` with `count` under 1 or `levels` outside 2 to 16 throws
  `InvalidArgumentException` when constructed.
- `DominantColors` returns an empty list if no pixel in the raster reaches
  the alpha threshold. GD loses transparency during raster conversion.
