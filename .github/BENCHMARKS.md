# Benchmarking ALTO Image

Compare how long ALTO Image, libvips, and ImageMagick take to resize and
encode the same JPEGs on your machine. Run the benchmark from a clone of
the repository after installing dependencies with `composer install`.

```bash
php bin/benchmark-image.php --fixtures=/path/to/jpegs --iterations=15 --batches=8
```

The script writes progress to standard error and the report to standard output.

## Workloads

- One JPEG to one 1200 by 675 WebP cover.
- One JPEG to six responsive outputs: 640, 960, and 1280 pixels wide, each in
  WebP and AVIF.

## Engines

Each engine runs when its dependency is installed:

- ALTO with the GD driver, and ALTO with the Imagick driver;
- php-vips in the same process, with `jcupitt/vips`;
- the ImageMagick command line, `magick` or `convert`;
- the libvips command line, `vips`.

php-vips and the `vips` command share the installed libvips, so a libvips
upgrade moves both.

## Options

- `--fixtures=DIR` (generated JPEG): a directory holding at least one JPEG.
  Without it, the script generates one with GD or Imagick.
- `--iterations=N` (`7`): sequential samples for the cold and warm profiles.
- `--batches=N` (`3`): batches for each concurrency level, 1, 4, and 8.
- `--keep-temp`: keep the output files for inspection.

## Report

For each engine and workload, the report gives:

- the profile: `cold` (a new process per run), `warm` (in process, for ALTO
  and php-vips), and `concurrency-1`, `-4`, and `-8`;
- the median and 95th percentile latency;
- the throughput in operations per second;
- the peak memory, of the child process when available;
- the size and dimensions of the outputs.
