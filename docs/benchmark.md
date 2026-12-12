# Benchmark harness

`bin/benchmark-image.php` compares equivalent end-to-end transforms across:

- ALTO with explicit GD and Imagick drivers (when installed)
- optional php-vips in-process (`Jcupitt\Vips\Image`)
- optional ImageMagick CLI (`magick` or `convert`)
- optional vips CLI (`vips`)

It benchmarks two representative scenarios:

1. JPEG input to one 1200x675 cover WebP output.
2. JPEG input to six responsive outputs (640/960/1280 in WebP + AVIF).

If you do not provide fixtures, the harness generates a deterministic JPEG
fixture under the system temp directory.

## Usage

```console
$ php bin/benchmark-image.php --fixtures=/path/to/fixtures --iterations=15 --batches=8
```

Options:

- `--fixtures=DIR`: directory containing at least one JPEG file.
- `--iterations=N`: sequential sample count for cold and warm profiles.
- `--batches=N`: batch count for each concurrency level (`1`, `4`, `8`).
- `--keep-temp`: keep benchmark output files in temp directories.

Progress is written to `stderr` as each run or concurrency batch starts, while
the final report is written to `stdout`.

## Optional php-vips benchmark engine

Install php-vips only when you want to include the in-process libvips benchmark:

```console
$ composer require --dev jcupitt/vips:^2.6
```

If `Jcupitt\Vips\Image` is not available, the harness skips php-vips cleanly.
The php-vips engine and `vips` CLI both use the same underlying `libvips`
installation, so environment/library upgrades affect both engines.

## Reported metrics

For each engine and scenario, the harness prints:

- profile: `cold` (new process), `warm` (in-process for ALTO/php-vips),
  and `concurrency-1/4/8` where practical
- median latency and p95 latency
- throughput (operations per second)
- peak memory (child process memory when available)
- output artifact bytes and measured dimensions
