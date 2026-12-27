<h1 align="center">
  <a href="https://altophp.com/image">
    <img src=".github/alto-image.svg" alt="ALTO Image">
  </a>
</h1>

Resize, crop and encode images from PHP with lazy execution, predictable output
geometry and one decode for multiple derivatives.

<p align="center">
  <img alt="PHP Version" src="https://img.shields.io/badge/PHP-8.3%2B-00B7FF?logoColor=00B7FF&amp;labelColor=050608">
  <img alt="CI" src="https://img.shields.io/github/actions/workflow/status/altophp/image/CI.yml?branch=main&amp;label=Tests&amp;labelColor=050608&amp;color=00B7FF">
  <a href="https://packagist.org/packages/alto/image"><img alt="Packagist" src="https://img.shields.io/packagist/v/alto/image?label=Packagist&amp;labelColor=050608&amp;color=00B7FF"></a>
  <img alt="License" src="https://img.shields.io/github/license/altophp/image?label=License&amp;labelColor=050608&amp;color=00B7FF">
  <a href="https://github.com/sponsors/smnandre"><img alt="GitHub Sponsors" src="https://img.shields.io/github/sponsors/smnandre?logo=githubsponsors&amp;logoColor=00B7FF&amp;label=%20Sponsor&amp;labelColor=050608&amp;color=00B7FF"></a>
</p>

## Quick start

```php
use Alto\Image\Image;

Image::open('photo.jpg')
    ->cover(800, 450)
    ->webp(80)
    ->save('hero.webp');
```

Drivers are detected automatically and safe input limits are applied before
decoding.

`Image` represents one source and one requested output. `ImageSet` represents
several outputs from that source and renders them together. Both are immutable
and hold no decoded pixels.

Header inspection, projected dimensions, signatures and derivative paths need
no image extension. Rendering uses GD or Imagick.

## Features

- Crop by coordinates, anchor, focal point, attention or entropy.
- Preserve ICC profiles or convert pixels to another color space with Imagick.
- Transform animated images frame by frame with Imagick.
- Produce several sizes and formats from one source decode.
- Use [`render()`](docs/formats.md#inspect-a-rendered-image) to inspect the encoded
  bytes, final dimensions, driver, elapsed time and approximations for each output.
- Read files, encoded bytes and streams. Write files or storage backends.
- Encode common raster formats supported by the selected driver. Controls
  include quality, effort, byte limits, progressive output and lossless output.
- Extract dominant colors and compare images with perceptual hashes.

See [crop](docs/transform/crop.md),
[color profile conversion](docs/transform/color-profile.md),
[encoding](docs/formats.md#encode-output), [drivers](docs/drivers.md) and
[analysis](docs/analysis.md).

## Installation

Install ALTO Image with Composer:

```bash
composer require alto/image
```

ALTO Image requires PHP 8.3 or later. Rendering requires ext-gd or
ext-imagick.

Inspect the available formats and local extension configuration with:

```bash
vendor/bin/image doctor
```

## Command line

Composer installs `vendor/bin/image` with three subcommands:

| Command | Purpose |
| --- | --- |
| [`image doctor`](docs/cli.md#doctor) | Inspect installed drivers and formats |
| [`image info`](docs/cli.md#info) | Read image headers without decoding |
| [`image convert`](docs/cli.md#convert) | Transform and write one image |

Run them through `vendor/bin/image`. See the
[command-line reference](docs/cli.md) for arguments, examples and exit
codes.

## Multiple outputs

Create a responsive image set and write it to a local derivative store:

```php
use Alto\Image\Format;
use Alto\Image\Image;

$paths = Image::open('photo.jpg')
    ->cover(ratio: 16 / 9)
    ->widths(640, 960, 1280)
    ->formats(Format::Webp, Format::Avif)
    ->store('public/media');
```

The resulting `ImageSet` contains six images in the requested order. Missing
outputs are rendered together with one source decode. `store()` returns their ordered paths.

Combine outputs with different shapes or qualities using `and()`:

```php
use Alto\Image\Image;

$source = Image::open('upload.jpg');

$paths = $source->cover(1600, 900)->webp(82)
    ->and($source->cover(600, 400)->webp(80))
    ->and($source->cover(160, 160)->webp(75))
    ->store('public/media');
```

## Transformations

Named methods cover common geometry and encoding operations:

```php
use Alto\Image\Image;

$image = Image::open('photo.jpg')
    ->fit(1600, 1600)
    ->sharpen()
    ->webp(80);

$size = $image->size();
$key = $image->signature();
$bytes = $image->bytes();
```

Transforms can also be parsed from their stable string representation:

```php
use Alto\Image\Image;
use Alto\Image\Transform;

$transform = Transform::parse('cover=1280x720,g:top-right|sharpen');
$bytes = Image::open('photo.jpg')
    ->transformedBy($transform)
    ->webp()
    ->bytes();
```

## Storage

Pass a directory directly for local storage, or use a store object when the
application needs paths, pruning or another backend:

```php
use Alto\Image\Image;
use Alto\Image\Store\LocalStore;

$store = new LocalStore('public/media');
$image = Image::open('photo.jpg')->cover(800, 450)->webp();

$path = $store->path($image);
$path = $image->store($store);
$removed = $store->prune(new DateTimeImmutable('-30 days'));
```

`FlysystemStore` supports Flysystem adapters. Custom stores implement
`Store\StoreInterface`.

## Metadata and safety

EXIF, IPTC and XMP are stripped by default, so GPS coordinates in an uploaded
photograph do not reach a browser by accident. The ICC color profile is kept so
the pixels retain their meaning. Use `withMetadata()` to remove the profile too,
or `keepMetadata()` to retain all supported metadata.

```php
use Alto\Image\Image;
use Alto\Image\Limits;

Image::open($upload)
    ->within(new Limits(maxPixels: 20_000_000))
    ->fit(1600, 1600)
    ->webp()
    ->save($destination);
```

Read the [image safety guide](docs/safety.md) before processing untrusted paths or
transform strings. Limit user-supplied transformations to the operations the endpoint
needs:

```php
use Alto\Image\Transform;

$transform = Transform::parse(
    $value,
    only: ['cover', 'crop', 'sharpen'],
);
```

## Documentation

- [Documentation index](docs/index.md)
- [Installation](docs/installation.md)
- [Getting started](docs/getting-started.md)
- [Image formats](docs/formats.md)
- [Transform images](docs/transform.md)
- [Image sets](docs/image-sets.md)
- [Storage](docs/storage.md)
- [Image safety](docs/safety.md)
- [Image analysis](docs/analysis.md)
- [Drivers](docs/drivers.md)
- [Command line](docs/cli.md)
- [Benchmark harness](docs/benchmark.md)
- [Image errors](docs/errors.md)

## Contributing

Contributions of all kinds are welcome. Visit the
[project on GitHub](https://github.com/altophp/image) to
[report a bug](https://github.com/altophp/image/issues/new),
[suggest a feature](https://github.com/altophp/image/issues/new), or
[open a pull request](https://github.com/altophp/image/pulls).

Before submitting code, run:

```bash
# Runs PHP CS Fixer, PHPStan, and PHPUnit
composer qa
```

Changes to public behavior should include tests and documentation.

Run `composer coverage` separately to enforce the 100% line-coverage floor.
Portable operations must remain independent of GD and Imagick: unit tests run
without either extension, driver behavior belongs in `tests/Driver/`, and
malformed input belongs in `tests/Fuzz/`.

## Support

ALTO Image is open source and independently maintained by
[Simon André](https://smnandre.dev). If it is useful to your work, you can
support its continued development through
[GitHub Sponsors](https://github.com/sponsors/smnandre).

Sharing the package or
[starring it on GitHub](https://github.com/altophp/image) also helps.

## License

ALTO Image is released by [ALTO PHP](https://altophp.com) under the
[MIT License](LICENSE).
