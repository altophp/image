# Installation

Install ALTO Image and verify that the current PHP build can render images.

## Requirements

ALTO Image requires PHP 8.3 or later. Composer installs
`symfony/deprecation-contracts` automatically. Rendering requires one of these
backends:

- GD (`ext-gd`)
- Imagick (`ext-imagick`)
- Vips (`libvips`, `ext-ffi`, and `jcupitt/vips`)

Header inspection, projected dimensions, signatures, and store paths do not
require any image extension.

## Install the package

```bash
composer require alto/image
```

The package selects Imagick when available, then Vips, then GD. Check the installed
drivers, formats, and extension configuration with:

```bash
vendor/bin/image doctor
```

Format support depends on how the PHP extension or native library was compiled. The doctor output
is authoritative for the current machine. See [Drivers](drivers.md) for
the behavioral differences between GD, Imagick, and Vips.

## Optional Vips support

Install `jcupitt/vips` when `libvips` and `ext-ffi` are available:

```bash
composer require jcupitt/vips
```

## Optional Flysystem support

Install Flysystem only when derivatives need to use a Flysystem adapter:

```bash
composer require league/flysystem
```

Local files use the built-in `LocalStore` and require no additional package.

Continue with [Getting started](getting-started.md).
