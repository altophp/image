# Installation

Install ALTO Image with Composer and choose GD, Imagick, or libvips to
render images.

## Requirements

- PHP 8.3 or later.
- One backend to render. Reading a header, projecting an output size, and
  computing a signature work on any PHP build.
  - GD: the `gd` extension, bundled with most PHP distributions.
  - Imagick: the `imagick` extension, version 3.7 or later, on top of
    ImageMagick. It adds TIFF, HEIC, color profile conversion, and animated
    output, depending on the delegates ImageMagick was built with.
  - Vips: libvips 8.15 or later, the `ffi` extension, and the `jcupitt/vips`
    package.
- `league/flysystem` 3, only to store derivatives on S3 or another Flysystem
  adapter. For local files, the built-in `LocalStore` is enough.

## Install the package

```bash
composer require alto/image
```

For the Vips driver, add php-vips:

```bash
composer require jcupitt/vips
```

For Flysystem stores, add Flysystem:

```bash
composer require league/flysystem
```

## Verify

`doctor` lists each driver with the formats its build reads and writes:

```bash
vendor/bin/image doctor
```

```text
PHP 8.4.28   memory_limit=-1   ext-ffi=on

DRIVER                 READ                                      WRITE
imagick                not installed
vips (8.15.1)          jpeg png webp avif jxl heic tiff gif svg  jpeg png webp jxl tiff gif bmp
gd                     not installed

WARNINGS
  vips   animated formats are decoded as a single frame.
```

On this machine, only Vips renders. Without an AVIF saver in its build, it
reads AVIF files and writes the seven formats of the WRITE column. Run
`doctor` on each server you deploy to: two builds of the same extension can
support different formats. [Drivers](drivers.md) explains how a driver is
chosen for each request.

When this works, continue with [Getting started](getting-started.md).

## Troubleshooting

### Vips works in the terminal, not on the server

Outside the command line, PHP keeps FFI off by default. Set
`ffi.enable=true` in `php.ini`, or `ffi.enable=preload` with an
`opcache.preload` script that loads php-vips. Then run `doctor` with the same
PHP binary and `php.ini` as the server.

### Every driver says "not installed"

The PHP build has no backend loaded. Install one from the
[requirements](#requirements), then run `doctor` again.
