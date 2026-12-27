# Image analysis

Analyzers receive a bounded raster from an `Image`. Calling `analyze()` may
decode the source.

## Extract dominant colors

```php
use Alto\Image\Analyzer\DominantColors;
use Alto\Image\Image;

$colors = Image::open('photo.jpg')->analyze(
    new DominantColors(count: 5, levels: 4),
);

foreach ($colors as $color) {
    echo $color['color'] . ' ' . $color['share'] . PHP_EOL;
}
```

Each item contains a CSS hexadecimal `color`, its packed integer value, and its
`share` of visible sampled pixels. Fully transparent pixels are ignored.

For compatibility with 0.8, each item also includes `colour` as an alias of
`color`. Both keys appear in JSON. The `colour` key is deprecated and will
be removed in 1.0.

## Compare images perceptually

```php
use Alto\Image\Analyzer\PerceptualHash;
use Alto\Image\Image;

$analyzer = new PerceptualHash();
$left = Image::open('original.jpg')->analyze($analyzer);
$right = Image::open('candidate.jpg')->analyze($analyzer);

$distance = PerceptualHash::distance($left, $right);
```

The hash is 16 hexadecimal digits. A distance of zero means the hashes are
identical; larger Hamming distances indicate greater visual difference.

## Write an analyzer

Implement `AnalyzerInterface<TResult>` and accept a `Raster` in `analyze()`.
The raster is bounded to 64 pixels on its longest side by default. It provides
packed pixels, RGBA channels, luma values, and bounded resampling.

Analyzers are suited to compact visual features. Use a dedicated processing
pipeline when an algorithm requires full-resolution pixels.

`AnalyzerInterface<TResult>` receives the bounded `Raster` and returns its
application-defined result. The public raster exposes packed pixels, RGBA
channels, luma values, and bounded resampling; it does not expose a native GD or
Imagick handle.
