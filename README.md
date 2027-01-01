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

![WebP cover generated from the sample image](docs/assets/examples/first-cover.webp)

## Installation

```bash
composer require alto/image
```

ALTO Image requires PHP 8.3 or later. Rendering uses GD, Imagick, or libvips
with FFI and `jcupitt/vips`. Run `vendor/bin/image doctor` to check which
formats your installation can read and write.

## Quick Start

Save the [sample image](docs/assets/examples/first-source.png) as
`first-source.png` next to this script. Run it from your project directory
with a driver that supports PNG input and WebP output.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Alto\Image\Image;

$hero = Image::open('first-source.png')->cover(800, 450)->webp(80);

echo $hero->size()."\n";
$hero->save('hero.webp');
```

```text
800x450
```

`size()` reads the source header. `save()` decodes the pixels, crops the
image, and writes the WebP cover shown above. By default, ALTO preserves
the color profile and removes EXIF, IPTC, and XMP metadata.

## Features

- Resize, crop, rotate, compose, filter, and recolor, as a chain of
  operations that prints as a stable transform string.
- Crop by anchor, focal point, attention, or entropy.
- Render several sizes and formats from one source decode, into a store that
  names each file after its request.
- Use `render()` to inspect the encoded bytes, final dimensions, driver,
  elapsed time and any approximations for each output.
- Encode JPEG, PNG, WebP, AVIF, and the other formats a driver writes, with
  quality, effort, lossless output, and a size ceiling.
- Keep or convert ICC color profiles with Imagick or Vips. Imagick also
  preserves animation when the output format supports it.
- Extract dominant colors and compare images with perceptual hashes.

## Documentation

- [Overview](docs/index.md)
- [Installation](docs/installation.md)
- [Getting started](docs/getting-started.md)
- [Transform images](docs/transform.md)
- [Render an image](docs/encoding.md)
- [Image formats](docs/formats.md)
- [Image sets](docs/image-sets.md)
- [Image analysis](docs/analysis.md)
- [Storage](docs/storage.md)
- [Image safety](docs/safety.md)
- [Drivers](docs/drivers.md)
- [Command line](docs/cli.md)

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

For performance changes, [run the benchmarks](.github/BENCHMARKS.md) before
and after your change using the same images.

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
