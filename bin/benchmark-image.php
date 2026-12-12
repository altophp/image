#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * This file is part of the ALTO library.
 *
 * © 2026-present Simon André
 *
 * For full copyright and license information, please see
 * the LICENSE file distributed with this source code.
 */

namespace Alto\Image\Cli;

use Alto\Image\Driver\Gd\GdDriver;
use Alto\Image\Driver\Imagick\ImagickDriver;
use Alto\Image\Exception\ImageExceptionInterface;
use Alto\Image\Format;
use Alto\Image\Image;
use Alto\Image\Source;
use Jcupitt\Vips\Image as VipsImage;

foreach ([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../../autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

if (!class_exists(Image::class)) {
    fwrite(\STDERR, "Could not find the autoloader. Run composer install.\n");

    exit(1);
}

final class BenchmarkCli
{
    private const int DEFAULT_ITERATIONS = 7;
    private const int DEFAULT_BATCHES = 3;
    private const array CONCURRENCY_LEVELS = [1, 4, 8];
    private const string GENERATED_FIXTURE_VERSION = 'v1';
    private const array SCENARIO_IDS = ['jpeg-cover-webp', 'jpeg-responsive-six'];
    private const string PHP_VIPS_CLASS = VipsImage::class;

    private readonly bool $canProbeChildPeakMemory;

    /**
     * @param list<string> $argv
     */
    public function __construct(private readonly array $argv)
    {
        $this->canProbeChildPeakMemory = 'Darwin' === \PHP_OS_FAMILY && is_executable('/usr/bin/time');
    }

    public function run(): int
    {
        try {
            if (($this->argv[1] ?? null) === '__worker') {
                return $this->runWorker();
            }

            return $this->runCoordinator();
        } catch (\Throwable $error) {
            fwrite(\STDERR, "[benchmark-image] {$error->getMessage()}\n");

            return 1;
        }
    }

    private function runCoordinator(): int
    {
        $options = $this->parseOptions(array_slice($this->argv, 1));

        if ($options->help) {
            $this->printHelp();

            return 0;
        }

        $fixture = $this->resolveFixture($options->fixtureDirectory);
        $engines = $this->discoverEngines();

        if ([] === $engines) {
            throw new \RuntimeException('No benchmark engine is available. Install ext-gd, ext-imagick, jcupitt/vips, magick/convert, or vips.');
        }

        $root = $this->prepareDirectory(
            sys_get_temp_dir() . '/alto-image-benchmark-runs-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)),
        );

        try {
            $scenarios = $this->scenarios();
            $results = [];
            $skipped = [];

            if (!class_exists(self::PHP_VIPS_CLASS)) {
                $skipped[] = 'php-vips: Jcupitt\\Vips\\Image not available. Install with composer require --dev jcupitt/vips:^2.6.';
            }

            foreach ($engines as $engine) {
                foreach ($scenarios as $scenario) {
                    try {
                        $results[] = $this->runColdProfile($engine, $scenario, $fixture->jpegPath, $options->iterations, $root);
                    } catch (\Throwable $error) {
                        $skipped[] = sprintf('%s / %s: %s', $engine->label, $scenario->label, $error->getMessage());

                        continue;
                    }

                    if (\in_array($engine->type, [EngineType::Alto, EngineType::PhpVips], true)) {
                        try {
                            $results[] = $this->runWarmProfile($engine, $scenario, $fixture->jpegPath, $options->iterations, $root);
                        } catch (\Throwable $error) {
                            $skipped[] = sprintf('%s / %s warm: %s', $engine->label, $scenario->label, $error->getMessage());
                        }
                    }

                    foreach (self::CONCURRENCY_LEVELS as $concurrency) {
                        try {
                            $results[] = $this->runConcurrencyProfile($engine, $scenario, $fixture->jpegPath, $options->batches, $concurrency, $root);
                        } catch (\Throwable $error) {
                            $skipped[] = sprintf(
                                '%s / %s concurrency %d: %s',
                                $engine->label,
                                $scenario->label,
                                $concurrency,
                                $error->getMessage(),
                            );
                        }
                    }
                }
            }

            $this->printReport($fixture, $options, $engines, $results, $skipped);
        } finally {
            if (!$options->keepTemp) {
                $this->deleteDirectory($root);
            }
        }

        return 0;
    }

    private function runWorker(): int
    {
        $encoded = $this->argv[2] ?? null;

        if (null === $encoded || '' === $encoded) {
            fwrite(\STDERR, "[benchmark-image] Missing worker payload.\n");

            return 2;
        }

        try {
            $payload = json_decode(base64_decode($encoded, true) ?: '', true, 512, \JSON_THROW_ON_ERROR);
            $job = BenchmarkJob::fromArray($this->asStringKeyedArray($payload, 'Worker payload'));
            memory_reset_peak_usage();
            $started = hrtime(true);
            $result = $this->executeJob($job);
            $peak = $result->peakMemoryBytes ?? memory_get_peak_usage(true);

            $this->writeJson([
                'ok' => true,
                'duration_ns' => hrtime(true) - $started,
                'peak_memory_bytes' => $peak,
                'outputs' => array_map(
                    static fn(OutputArtifact $output): array => [
                        'name' => $output->name,
                        'bytes' => $output->bytes,
                        'width' => $output->width,
                        'height' => $output->height,
                        'format' => $output->format,
                    ],
                    $result->outputs,
                ),
            ]);

            return 0;
        } catch (\Throwable $error) {
            $this->writeJson([
                'ok' => false,
                'error' => $error->getMessage(),
            ]);

            return 1;
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function parseOptions(array $arguments): BenchmarkOptions
    {
        $iterations = self::DEFAULT_ITERATIONS;
        $batches = self::DEFAULT_BATCHES;
        $fixtureDirectory = null;
        $keepTemp = false;
        $help = false;

        foreach ($arguments as $argument) {
            if (\in_array($argument, ['-h', '--help'], true)) {
                $help = true;

                continue;
            }

            if ('--keep-temp' === $argument) {
                $keepTemp = true;

                continue;
            }

            [$key, $value] = $this->optionPair($argument);

            if ('fixtures' === $key) {
                $fixtureDirectory = $value;

                continue;
            }

            if ('iterations' === $key) {
                $iterations = $this->positiveInt($value, '--iterations');

                continue;
            }

            if ('batches' === $key) {
                $batches = $this->positiveInt($value, '--batches');

                continue;
            }

            throw new \InvalidArgumentException("Unknown option \"$argument\".");
        }

        return new BenchmarkOptions($fixtureDirectory, $iterations, $batches, $keepTemp, $help);
    }

    /**
     * @return array{string, string}
     */
    private function optionPair(string $option): array
    {
        if (!str_starts_with($option, '--') || !str_contains($option, '=')) {
            throw new \InvalidArgumentException(
                "Unknown option \"$option\". Use --fixtures=DIR, --iterations=N, --batches=N, --keep-temp, --help.",
            );
        }

        [$rawKey, $value] = explode('=', substr($option, 2), 2);

        if ('' === $rawKey || '' === $value) {
            throw new \InvalidArgumentException("Invalid option \"$option\".");
        }

        return [$rawKey, $value];
    }

    private function positiveInt(string $value, string $option): int
    {
        if (!ctype_digit($value) || (int) $value < 1) {
            throw new \InvalidArgumentException("$option expects a positive integer.");
        }

        return (int) $value;
    }

    private function printHelp(): void
    {
        fwrite(\STDOUT, "\n");
        fwrite(\STDOUT, "ALTO image benchmark harness\n\n");
        fwrite(\STDOUT, "Usage:\n");
        fwrite(\STDOUT, "  php bin/benchmark-image.php [--fixtures=DIR] [--iterations=N] [--batches=N] [--keep-temp]\n\n");
        fwrite(\STDOUT, "Options:\n");
        fwrite(\STDOUT, "  --fixtures=DIR   Directory containing at least one .jpg/.jpeg fixture.\n");
        fwrite(\STDOUT, "  --iterations=N   Sequential samples per profile (default: " . self::DEFAULT_ITERATIONS . ").\n");
        fwrite(\STDOUT, "  --batches=N      Batch count for each concurrency level 1/4/8 (default: " . self::DEFAULT_BATCHES . ").\n");
        fwrite(\STDOUT, "  --keep-temp      Keep benchmark output files under system temp.\n");
        fwrite(\STDOUT, "  --help           Show this help.\n\n");
    }

    private function resolveFixture(?string $fixtureDirectory): FixtureInput
    {
        if (null !== $fixtureDirectory) {
            if (!is_dir($fixtureDirectory)) {
                throw new \RuntimeException("Fixture directory does not exist: $fixtureDirectory");
            }

            $jpeg = $this->findFirstJpeg($fixtureDirectory);

            if (null === $jpeg) {
                throw new \RuntimeException("Fixture directory has no JPEG file: $fixtureDirectory");
            }

            return new FixtureInput($jpeg, false, realpath($fixtureDirectory) ?: $fixtureDirectory);
        }

        $directory = $this->prepareDirectory(
            sys_get_temp_dir() . '/alto-image-benchmark-fixtures-' . self::GENERATED_FIXTURE_VERSION,
        );
        $jpeg = $directory . '/benchmark-photo.jpg';

        if (!is_file($jpeg)) {
            $this->generateFixture($jpeg);
        }

        return new FixtureInput($jpeg, true, $directory);
    }

    private function findFirstJpeg(string $directory): ?string
    {
        $paths = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );

        /** @var \SplFileInfo $entry */
        foreach ($iterator as $entry) {
            if (!$entry->isFile()) {
                continue;
            }

            $extension = strtolower((string) $entry->getExtension());

            if (\in_array($extension, ['jpg', 'jpeg'], true)) {
                $paths[] = $entry->getPathname();
            }
        }

        sort($paths, \SORT_NATURAL);

        return $paths[0] ?? null;
    }

    private function generateFixture(string $path): void
    {
        if (\extension_loaded('gd')) {
            $this->generateFixtureWithGd($path);

            return;
        }

        if (\extension_loaded('imagick') && class_exists(\Imagick::class)) {
            $this->generateFixtureWithImagick($path);

            return;
        }

        throw new \RuntimeException(
            'Could not generate fallback fixtures because neither ext-gd nor ext-imagick is loaded. Pass --fixtures=/path/to/jpeg-dir.',
        );
    }

    private function generateFixtureWithGd(string $path): void
    {
        $width = 2400;
        $height = 1600;
        $image = imagecreatetruecolor($width, $height);

        if (false === $image) {
            throw new \RuntimeException('Failed to allocate fallback fixture image with GD.');
        }

        for ($y = 0; $y < $height; ++$y) {
            $ratio = $y / max(1, $height - 1);
            $color = imagecolorallocate(
                $image,
                $this->clampChannel((int) round(20 + 180 * $ratio)),
                $this->clampChannel((int) round(30 + 140 * (1 - $ratio))),
                $this->clampChannel((int) round(80 + 120 * sin($ratio * \M_PI))),
            );
            imageline($image, 0, $y, $width - 1, $y, (int) $color);
        }

        for ($x = 0; $x < $width; $x += 12) {
            $shade = (int) round(50 + 70 * sin($x / 35));
            imageline(
                $image,
                $x,
                0,
                $x,
                $height - 1,
                (int) imagecolorallocate(
                    $image,
                    $this->clampChannel($shade),
                    $this->clampChannel($shade + 15),
                    $this->clampChannel($shade + 35),
                ),
            );
        }

        imagefilledellipse($image, 680, 520, 800, 540, (int) imagecolorallocate($image, 230, 57, 70));
        imagefilledellipse($image, 1650, 980, 900, 600, (int) imagecolorallocate($image, 29, 53, 87));
        imagefilledrectangle($image, 980, 260, 1450, 560, (int) imagecolorallocate($image, 241, 250, 238));

        if (!imagejpeg($image, $path, 92)) {
            throw new \RuntimeException('Failed to write fallback JPEG fixture with GD.');
        }
    }

    private function generateFixtureWithImagick(string $path): void
    {
        $image = new \Imagick();
        $image->newPseudoImage(2400, 1600, 'gradient:#16324F-#F15BB5');

        $draw = new \ImagickDraw();
        $draw->setStrokeWidth(4);
        $draw->setStrokeColor(new \ImagickPixel('#F1FAEE'));
        $draw->setFillOpacity(0.0);

        for ($x = 0; $x < 2400; $x += 60) {
            $draw->line($x, 0, 2400 - $x, 1600);
        }

        $draw->setFillColor(new \ImagickPixel('rgba(230,57,70,0.65)'));
        $draw->ellipse(800, 560, 420, 260, 0, 360);
        $draw->setFillColor(new \ImagickPixel('rgba(29,53,87,0.7)'));
        $draw->ellipse(1650, 980, 450, 320, 0, 360);
        $image->drawImage($draw);

        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(92);
        $image->stripImage();

        if (!$image->writeImage($path)) {
            throw new \RuntimeException('Failed to write fallback JPEG fixture with Imagick.');
        }
    }

    /**
     * @return list<BenchmarkEngine>
     */
    private function discoverEngines(): array
    {
        $engines = [];

        if (GdDriver::isAvailable()) {
            $engines[] = new BenchmarkEngine('alto-gd', 'ALTO GD', EngineType::Alto, null);
        }

        if (ImagickDriver::isAvailable()) {
            $engines[] = new BenchmarkEngine('alto-imagick', 'ALTO Imagick', EngineType::Alto, null);
        }

        $magick = $this->findExecutable(['magick', 'convert']);

        if (null !== $magick) {
            $engines[] = new BenchmarkEngine('cli-imagemagick', 'ImageMagick CLI', EngineType::ImageMagickCli, $magick);
        }

        $vips = $this->findExecutable(['vips']);

        if (null !== $vips) {
            $engines[] = new BenchmarkEngine('cli-vips', 'vips CLI', EngineType::VipsCli, $vips);
        }

        if (class_exists(self::PHP_VIPS_CLASS)) {
            $engines[] = new BenchmarkEngine('php-vips', 'php-vips', EngineType::PhpVips, null);
        }

        return $engines;
    }

    /**
     * @param list<string> $names
     */
    private function findExecutable(array $names): ?string
    {
        $path = getenv('PATH');
        $directories = false === $path || '' === $path ? [] : explode(\PATH_SEPARATOR, $path);

        foreach ($names as $name) {
            if (str_contains($name, DIRECTORY_SEPARATOR)) {
                if (is_executable($name)) {
                    return $name;
                }

                continue;
            }

            foreach ($directories as $directory) {
                $candidate = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $name;

                if (is_file($candidate) && is_executable($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * @return list<BenchmarkScenario>
     */
    private function scenarios(): array
    {
        $single = [
            new BenchmarkVariant('hero-1200x675.webp', 1200, 675, Format::Webp, 80),
        ];

        $responsive = [];

        foreach ([640, 960, 1280] as $width) {
            $responsive[] = new BenchmarkVariant(
                "responsive-{$width}.webp",
                $width,
                (int) round($width * 9 / 16),
                Format::Webp,
                80,
            );
        }

        foreach ([640, 960, 1280] as $width) {
            $responsive[] = new BenchmarkVariant(
                "responsive-{$width}.avif",
                $width,
                (int) round($width * 9 / 16),
                Format::Avif,
                55,
            );
        }

        return [
            new BenchmarkScenario(self::SCENARIO_IDS[0], 'JPEG -> cover WebP', $single),
            new BenchmarkScenario(self::SCENARIO_IDS[1], 'JPEG responsive 6 outputs', $responsive),
        ];
    }

    private function runColdProfile(
        BenchmarkEngine $engine,
        BenchmarkScenario $scenario,
        string $fixturePath,
        int $iterations,
        string $workspaceRoot,
    ): ProfileResult {
        $durations = [];
        $peakMemory = null;
        $firstOutputs = [];
        $totalWall = 0;

        for ($i = 0; $i < $iterations; ++$i) {
            $this->progress($engine, $scenario, 'cold', $i + 1, $iterations);
            $job = new BenchmarkJob(
                $engine->id,
                $engine->commandPath,
                $scenario->id,
                $fixturePath,
                $this->prepareDirectory($workspaceRoot . "/cold/{$engine->id}/{$scenario->id}/$i"),
            );
            $sample = $this->runWorkerSync($job);
            $durations[] = $sample->wallTimeNs;
            $totalWall += $sample->wallTimeNs;

            if (null !== $sample->peakMemoryBytes) {
                $peakMemory = max($peakMemory ?? 0, $sample->peakMemoryBytes);
            }

            if ([] === $firstOutputs) {
                $firstOutputs = $sample->outputs;
            }
        }

        return $this->summarise(
            $engine,
            $scenario,
            'cold',
            1,
            $iterations,
            $durations,
            $totalWall,
            $peakMemory,
            'child',
            $firstOutputs,
        );
    }

    private function runWarmProfile(
        BenchmarkEngine $engine,
        BenchmarkScenario $scenario,
        string $fixturePath,
        int $iterations,
        string $workspaceRoot,
    ): ProfileResult {
        $durations = [];
        $totalWall = 0;
        $peakMemory = null;
        $firstOutputs = [];

        for ($i = 0; $i < $iterations; ++$i) {
            $this->progress($engine, $scenario, 'warm', $i + 1, $iterations);
            $outputDirectory = $this->prepareDirectory($workspaceRoot . "/warm/{$engine->id}/{$scenario->id}/$i");
            memory_reset_peak_usage();
            $started = hrtime(true);
            $result = $this->executeJob(
                new BenchmarkJob($engine->id, $engine->commandPath, $scenario->id, $fixturePath, $outputDirectory),
            );
            $elapsed = hrtime(true) - $started;
            $durations[] = $elapsed;
            $totalWall += $elapsed;
            $peakMemory = max($peakMemory ?? 0, memory_get_peak_usage(true));

            if ([] === $firstOutputs) {
                $firstOutputs = $result->outputs;
            }
        }

        return $this->summarise(
            $engine,
            $scenario,
            'warm',
            1,
            $iterations,
            $durations,
            $totalWall,
            $peakMemory,
            'self',
            $firstOutputs,
        );
    }

    private function runConcurrencyProfile(
        BenchmarkEngine $engine,
        BenchmarkScenario $scenario,
        string $fixturePath,
        int $batches,
        int $concurrency,
        string $workspaceRoot,
    ): ProfileResult {
        $durations = [];
        $totalWall = 0;
        $peakMemory = null;
        $firstOutputs = [];
        $operations = 0;

        for ($batch = 0; $batch < $batches; ++$batch) {
            $this->progress($engine, $scenario, "concurrency-{$concurrency}", $batch + 1, $batches);
            $handles = [];
            $started = hrtime(true);

            for ($slot = 0; $slot < $concurrency; ++$slot) {
                $job = new BenchmarkJob(
                    $engine->id,
                    $engine->commandPath,
                    $scenario->id,
                    $fixturePath,
                    $this->prepareDirectory($workspaceRoot . "/concurrency-{$concurrency}/{$engine->id}/{$scenario->id}/{$batch}-{$slot}"),
                );

                $handles[] = $this->spawnWorker($job);
            }

            foreach ($handles as $handle) {
                $sample = $this->collectWorker($handle);
                ++$operations;

                if (null !== $sample->peakMemoryBytes) {
                    $peakMemory = max($peakMemory ?? 0, $sample->peakMemoryBytes);
                }

                if ([] === $firstOutputs) {
                    $firstOutputs = $sample->outputs;
                }
            }

            $batchWall = hrtime(true) - $started;
            $durations[] = $batchWall;
            $totalWall += $batchWall;
        }

        return $this->summarise(
            $engine,
            $scenario,
            "concurrency-{$concurrency}",
            $concurrency,
            $operations,
            $durations,
            $totalWall,
            $peakMemory,
            'child',
            $firstOutputs,
        );
    }

    private function progress(
        BenchmarkEngine $engine,
        BenchmarkScenario $scenario,
        string $profile,
        int $run,
        int $total,
    ): void {
        fwrite(
            \STDERR,
            sprintf(
                "[benchmark-image] %s | %s | %s | run %d/%d\n",
                $engine->label,
                $scenario->label,
                $profile,
                $run,
                $total,
            ),
        );
        fflush(\STDERR);
    }

    /**
     * @param list<int>            $durationsNs
     * @param list<OutputArtifact> $outputs
     */
    private function summarise(
        BenchmarkEngine $engine,
        BenchmarkScenario $scenario,
        string $profile,
        int $concurrency,
        int $operations,
        array $durationsNs,
        int $totalWallNs,
        ?int $peakMemoryBytes,
        string $peakMemoryScope,
        array $outputs,
    ): ProfileResult {
        sort($durationsNs);

        return new ProfileResult(
            $engine->label,
            $scenario->label,
            $profile,
            $concurrency,
            $operations,
            $this->median($durationsNs) / 1_000_000,
            $this->p95($durationsNs) / 1_000_000,
            $operations / max(0.000001, $totalWallNs / 1_000_000_000),
            $peakMemoryBytes,
            $peakMemoryScope,
            $outputs,
        );
    }

    /**
     * @param list<int> $sortedNs
     */
    private function median(array $sortedNs): float
    {
        $count = \count($sortedNs);

        if (0 === $count) {
            return 0.0;
        }

        $middle = intdiv($count, 2);

        if (1 === $count % 2) {
            return (float) $sortedNs[$middle];
        }

        return ((float) $sortedNs[$middle - 1] + (float) $sortedNs[$middle]) / 2.0;
    }

    /**
     * @param list<int> $sortedNs
     */
    private function p95(array $sortedNs): float
    {
        $count = \count($sortedNs);

        if (0 === $count) {
            return 0.0;
        }

        $rank = (int) ceil(0.95 * $count) - 1;

        return (float) $sortedNs[max(0, min($count - 1, $rank))];
    }

    private function executeJob(BenchmarkJob $job): JobResult
    {
        return match ($job->engineId) {
            'alto-gd', 'alto-imagick' => $this->executeAlto($job),
            'cli-imagemagick' => $this->executeImageMagickCli($job),
            'cli-vips' => $this->executeVipsCli($job),
            'php-vips' => $this->executePhpVips($job),
            default => throw new \RuntimeException("Unknown engine \"{$job->engineId}\"."),
        };
    }

    private function executeAlto(BenchmarkJob $job): JobResult
    {
        $source = Image::open($job->fixturePath)->using(match ($job->engineId) {
            'alto-gd' => new GdDriver(),
            'alto-imagick' => new ImagickDriver(),
            default => throw new \RuntimeException("Unsupported ALTO engine: {$job->engineId}"),
        });
        $scenario = $this->scenarioById($job->scenarioId);

        if (self::SCENARIO_IDS[0] === $scenario->id) {
            $image = $source->cover(1200, 675)->webp(80);
            $bytes = $image->bytes();
            $path = $job->outputDirectory . '/' . $scenario->variants[0]->name;
            $this->writeBytes($path, $bytes);

            return new JobResult($this->inspectOutputs([$path]), null);
        }

        $base = $source->cover(ratio: 16 / 9);
        $webp = $base->widths(640, 960, 1280)->webp(80);
        $avif = $base->widths(640, 960, 1280)->avif(55);
        $bytes = $webp->and($avif)->bytes();
        $paths = [];

        foreach ($scenario->variants as $index => $variant) {
            if (!isset($bytes[$index])) {
                throw new \RuntimeException('ALTO returned an incomplete six-output batch.');
            }

            $path = $job->outputDirectory . '/' . $variant->name;
            $this->writeBytes($path, $bytes[$index]);
            $paths[] = $path;
        }

        return new JobResult($this->inspectOutputs($paths), null);
    }

    private function executeImageMagickCli(BenchmarkJob $job): JobResult
    {
        if (null === $job->commandPath) {
            throw new \RuntimeException('ImageMagick CLI command path is missing.');
        }

        $scenario = $this->scenarioById($job->scenarioId);
        $paths = [];
        $peak = null;

        foreach ($scenario->variants as $variant) {
            $path = $job->outputDirectory . '/' . $variant->name;
            $size = "{$variant->width}x{$variant->height}";
            $command = [
                $job->commandPath,
                $job->fixturePath,
                '-auto-orient',
                '-resize',
                $size . '^',
                '-gravity',
                'center',
                '-extent',
                $size,
                '-strip',
                '-quality',
                (string) $variant->quality,
                $path,
            ];
            $execution = $this->executeCommand($command, true);

            if (0 !== $execution->exitCode) {
                throw new \RuntimeException('ImageMagick command failed: ' . trim($execution->stderr));
            }

            if (null !== $execution->childPeakMemoryBytes) {
                $peak = max($peak ?? 0, $execution->childPeakMemoryBytes);
            }

            $paths[] = $path;
        }

        return new JobResult($this->inspectOutputs($paths), $peak);
    }

    private function executePhpVips(BenchmarkJob $job): JobResult
    {
        if (!class_exists(self::PHP_VIPS_CLASS)) {
            throw new \RuntimeException('Jcupitt\\Vips\\Image is not available.');
        }

        $scenario = $this->scenarioById($job->scenarioId);
        $paths = [];

        foreach ($scenario->variants as $variant) {
            $path = $job->outputDirectory . '/' . $variant->name;
            $image = VipsImage::thumbnail(
                $job->fixturePath,
                $variant->width,
                [
                    'height' => $variant->height,
                    'size' => 'both',
                    'crop' => 'centre',
                ],
            );
            $image->writeToFile($path, ['Q' => $variant->quality]);
            $paths[] = $path;
        }

        return new JobResult($this->inspectOutputs($paths), null);
    }

    private function executeVipsCli(BenchmarkJob $job): JobResult
    {
        if (null === $job->commandPath) {
            throw new \RuntimeException('vips CLI command path is missing.');
        }

        $scenario = $this->scenarioById($job->scenarioId);
        $paths = [];
        $peak = null;

        foreach ($scenario->variants as $variant) {
            $path = $job->outputDirectory . '/' . $variant->name;
            $vipsPath = $path . '[Q=' . $variant->quality . ']';
            $command = [
                $job->commandPath,
                'thumbnail',
                $job->fixturePath,
                $vipsPath,
                (string) $variant->width,
                '--height',
                (string) $variant->height,
                '--size',
                'both',
                '--crop',
                'centre',
            ];
            $execution = $this->executeCommand($command, true);

            if (0 !== $execution->exitCode) {
                throw new \RuntimeException('vips command failed: ' . trim($execution->stderr));
            }

            if (null !== $execution->childPeakMemoryBytes) {
                $peak = max($peak ?? 0, $execution->childPeakMemoryBytes);
            }

            $paths[] = $path;
        }

        return new JobResult($this->inspectOutputs($paths), $peak);
    }

    /**
     * @param list<string> $arguments
     */
    private function executeCommand(array $arguments, bool $probeChildPeakMemory): CommandResult
    {
        $command = $arguments;
        $wrapped = false;

        if ($probeChildPeakMemory && $this->canProbeChildPeakMemory) {
            $command = ['/usr/bin/time', '-l', ...$arguments];
            $wrapped = true;
        }

        $process = proc_open(
            $this->commandString($command),
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
        );

        if (!\is_resource($process)) {
            throw new \RuntimeException('Could not launch process: ' . implode(' ', $arguments));
        }

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        return new CommandResult(
            $exitCode,
            $stdout,
            $stderr,
            $wrapped ? $this->parseBsdTimePeakMemory($stderr) : null,
        );
    }

    private function parseBsdTimePeakMemory(string $stderr): ?int
    {
        if (1 !== preg_match('/\s(\d+)\s+maximum resident set size/', $stderr, $found)) {
            return null;
        }

        $value = (int) $found[1];

        return $value > 16_000_000 ? $value : $value * 1024;
    }

    /**
     * @return list<OutputArtifact>
     * @param list<string> $paths
     */
    private function inspectOutputs(array $paths): array
    {
        $outputs = [];

        foreach ($paths as $path) {
            if (!is_file($path)) {
                throw new \RuntimeException("Expected output file was not written: $path");
            }

            $metadata = Source::file($path)->metadata();
            $bytes = filesize($path);

            if (false === $bytes) {
                throw new \RuntimeException("Could not read output size: $path");
            }

            $outputs[] = new OutputArtifact(
                basename($path),
                $bytes,
                $metadata->size->width,
                $metadata->size->height,
                $metadata->format->value,
            );
        }

        return $outputs;
    }

    private function writeBytes(string $path, string $bytes): void
    {
        $directory = dirname($path);

        if (!is_dir($directory) && !@mkdir($directory, 0o777, true) && !is_dir($directory)) {
            throw new \RuntimeException("Could not create output directory: $directory");
        }

        if (false === file_put_contents($path, $bytes)) {
            throw new \RuntimeException("Could not write output file: $path");
        }
    }

    private function scenarioById(string $id): BenchmarkScenario
    {
        foreach ($this->scenarios() as $scenario) {
            if ($scenario->id === $id) {
                return $scenario;
            }
        }

        throw new \RuntimeException("Unknown scenario \"$id\".");
    }

    private function runWorkerSync(BenchmarkJob $job): WorkerSample
    {
        return $this->collectWorker($this->spawnWorker($job));
    }

    /**
     * @return array{process: resource, stdout: resource, stderr: resource, started_ns: int, timed: bool}
     */
    private function spawnWorker(BenchmarkJob $job): array
    {
        $payload = base64_encode(json_encode($job->toArray(), \JSON_THROW_ON_ERROR));
        $command = [\PHP_BINARY, __FILE__, '__worker', $payload];
        $timed = false;

        if ($this->canProbeChildPeakMemory) {
            $command = ['/usr/bin/time', '-l', ...$command];
            $timed = true;
        }

        $process = proc_open(
            $this->commandString($command),
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
        );

        if (!\is_resource($process)) {
            throw new \RuntimeException("Could not launch benchmark worker for engine {$job->engineId}.");
        }

        fclose($pipes[0]);

        return [
            'process' => $process,
            'stdout' => $pipes[1],
            'stderr' => $pipes[2],
            'started_ns' => hrtime(true),
            'timed' => $timed,
        ];
    }

    /**
     * @param array{process: resource, stdout: resource, stderr: resource, started_ns: int, timed: bool} $handle
     */
    private function collectWorker(array $handle): WorkerSample
    {
        $stdout = (string) stream_get_contents($handle['stdout']);
        fclose($handle['stdout']);
        $stderr = (string) stream_get_contents($handle['stderr']);
        fclose($handle['stderr']);
        $exitCode = proc_close($handle['process']);
        $wallTime = hrtime(true) - $handle['started_ns'];

        $decoded = json_decode($stdout, true);
        $timedPeakMemory = $handle['timed'] ? $this->parseBsdTimePeakMemory($stderr) : null;
        $decoded = $this->asStringKeyedArray($decoded, 'Worker response');

        if (($decoded['ok'] ?? false) !== true) {
            $message = $this->stringValue($decoded, 'error', 'unknown worker error');

            throw new \RuntimeException("Worker failed (exit {$exitCode}): {$message}");
        }

        $outputs = [];
        $outputRows = $decoded['outputs'] ?? [];

        if (!\is_array($outputRows)) {
            throw new \RuntimeException('Worker response has invalid outputs payload.');
        }

        foreach ($outputRows as $output) {
            if (!\is_array($output)) {
                continue;
            }

            $row = $this->asStringKeyedArray($output, 'Worker output artifact');

            $outputs[] = new OutputArtifact(
                $this->stringValue($row, 'name', 'output'),
                $this->intValue($row, 'bytes', 0),
                $this->intValue($row, 'width', 0),
                $this->intValue($row, 'height', 0),
                $this->stringValue($row, 'format', ''),
            );
        }

        $peakMemory = $timedPeakMemory;

        if (null === $peakMemory && \array_key_exists('peak_memory_bytes', $decoded)) {
            $peakMemory = $this->nullableIntValue($decoded, 'peak_memory_bytes');
        }

        return new WorkerSample($wallTime, $peakMemory, $outputs);
    }

    /**
     * @param list<BenchmarkEngine> $engines
     * @param list<ProfileResult>   $results
     * @param list<string>          $skipped
     */
    private function printReport(
        FixtureInput $fixture,
        BenchmarkOptions $options,
        array $engines,
        array $results,
        array $skipped,
    ): void {
        $fixtureMeta = Source::file($fixture->jpegPath)->metadata();
        fwrite(\STDOUT, "\n");
        fwrite(\STDOUT, "ALTO image benchmark\n");
        fwrite(\STDOUT, "====================\n");
        fwrite(\STDOUT, 'Fixture source: ' . ($fixture->generated ? 'generated' : 'user directory') . "\n");
        fwrite(\STDOUT, "Fixture root: {$fixture->rootDirectory}\n");
        fwrite(\STDOUT, "Fixture file: {$fixture->jpegPath}\n");
        fwrite(\STDOUT, 'Fixture size: ' . $fixtureMeta->size . " ({$fixtureMeta->format->value})\n");
        fwrite(\STDOUT, 'Iterations: ' . $options->iterations . " | concurrency batches: {$options->batches}\n");
        fwrite(\STDOUT, 'Engines: ' . implode(', ', array_map(static fn(BenchmarkEngine $engine): string => $engine->label, $engines)) . "\n");
        fwrite(\STDOUT, "\n");

        foreach ($results as $result) {
            $peak = null === $result->peakMemoryBytes
                ? 'n/a'
                : number_format($result->peakMemoryBytes / 1024 / 1024, 1) . " MB ({$result->peakMemoryScope})";

            fwrite(
                \STDOUT,
                sprintf(
                    "%s | %s | %s | c=%d | n=%d | median %.2f ms | p95 %.2f ms | throughput %.2f ops/s | peak %s\n",
                    $result->engineLabel,
                    $result->scenarioLabel,
                    $result->profile,
                    $result->concurrency,
                    $result->operations,
                    $result->medianMs,
                    $result->p95Ms,
                    $result->throughputOpsPerSecond,
                    $peak,
                ),
            );

            $parts = [];

            foreach ($result->outputs as $output) {
                $parts[] = sprintf(
                    '%s %dx%d %s (%s)',
                    $output->name,
                    $output->width,
                    $output->height,
                    number_format($output->bytes),
                    $output->format,
                );
            }

            fwrite(\STDOUT, "  outputs: " . implode('; ', $parts) . "\n");
        }

        if ([] !== $skipped) {
            fwrite(\STDOUT, "\nSkipped:\n");

            foreach ($skipped as $line) {
                fwrite(\STDOUT, "  - $line\n");
            }
        }

        fwrite(\STDOUT, "\n");
    }

    private function prepareDirectory(string $path): string
    {
        if (!is_dir($path) && !@mkdir($path, 0o777, true) && !is_dir($path)) {
            throw new \RuntimeException("Could not create directory: $path");
        }

        return $path;
    }

    private function deleteDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var \SplFileInfo $entry */
        foreach ($iterator as $entry) {
            $target = $entry->getPathname();

            if ($entry->isDir()) {
                @rmdir($target);

                continue;
            }

            @unlink($target);
        }

        @rmdir($path);
    }

    /**
     * @return int<0, 255>
     */
    private function clampChannel(int $value): int
    {
        return max(0, min(255, $value));
    }

    /**
     * @param list<string> $arguments
     */
    private function commandString(array $arguments): string
    {
        $quoted = [];

        foreach ($arguments as $argument) {
            $quoted[] = escapeshellarg($argument);
        }

        return implode(' ', $quoted);
    }

    /**
     * @param mixed $value
     *
     * @return array<string, mixed>
     */
    private function asStringKeyedArray(mixed $value, string $context): array
    {
        if (!\is_array($value)) {
            throw new \RuntimeException("$context must be a JSON object.");
        }

        $typed = [];

        foreach ($value as $key => $entry) {
            if (!\is_string($key)) {
                throw new \RuntimeException("$context must have string keys.");
            }

            $typed[$key] = $entry;
        }

        return $typed;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function stringValue(array $data, string $key, string $default): string
    {
        if (!\array_key_exists($key, $data)) {
            return $default;
        }

        $value = $data[$key];

        if (\is_string($value)) {
            return $value;
        }

        if (\is_scalar($value)) {
            return (string) $value;
        }

        return $default;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function intValue(array $data, string $key, int $default): int
    {
        if (!\array_key_exists($key, $data)) {
            return $default;
        }

        $value = $data[$key];

        if (\is_int($value)) {
            return $value;
        }

        if (\is_numeric($value)) {
            return (int) $value;
        }

        return $default;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function nullableIntValue(array $data, string $key): ?int
    {
        if (!\array_key_exists($key, $data)) {
            return null;
        }

        $value = $data[$key];

        if (null === $value) {
            return null;
        }

        if (\is_int($value)) {
            return $value;
        }

        if (\is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeJson(array $data): void
    {
        fwrite(\STDOUT, json_encode($data, \JSON_THROW_ON_ERROR) . "\n");
    }
}

enum EngineType: string
{
    case Alto = 'alto';
    case PhpVips = 'php-vips';
    case ImageMagickCli = 'imagemagick-cli';
    case VipsCli = 'vips-cli';
}

final readonly class BenchmarkOptions
{
    public function __construct(
        public ?string $fixtureDirectory,
        public int $iterations,
        public int $batches,
        public bool $keepTemp,
        public bool $help,
    ) {}
}

final readonly class FixtureInput
{
    public function __construct(
        public string $jpegPath,
        public bool $generated,
        public string $rootDirectory,
    ) {}
}

final readonly class BenchmarkEngine
{
    public function __construct(
        public string $id,
        public string $label,
        public EngineType $type,
        public ?string $commandPath,
    ) {}
}

final readonly class BenchmarkScenario
{
    /**
     * @param list<BenchmarkVariant> $variants
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $variants,
    ) {}
}

final readonly class BenchmarkVariant
{
    public function __construct(
        public string $name,
        public int $width,
        public int $height,
        public Format $format,
        public int $quality,
    ) {}
}

final readonly class BenchmarkJob
{
    public function __construct(
        public string $engineId,
        public ?string $commandPath,
        public string $scenarioId,
        public string $fixturePath,
        public string $outputDirectory,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $commandPath = null;

        if (\array_key_exists('command_path', $data) && null !== $data['command_path']) {
            $value = $data['command_path'];

            if (\is_string($value)) {
                $commandPath = $value;
            } elseif (\is_scalar($value)) {
                $commandPath = (string) $value;
            }
        }

        return new self(
            self::stringField($data, 'engine_id'),
            $commandPath,
            self::stringField($data, 'scenario_id'),
            self::stringField($data, 'fixture_path'),
            self::stringField($data, 'output_directory'),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function stringField(array $data, string $key): string
    {
        if (!\array_key_exists($key, $data)) {
            return '';
        }

        $value = $data[$key];

        if (\is_string($value)) {
            return $value;
        }

        if (\is_scalar($value)) {
            return (string) $value;
        }

        return '';
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'engine_id' => $this->engineId,
            'command_path' => $this->commandPath,
            'scenario_id' => $this->scenarioId,
            'fixture_path' => $this->fixturePath,
            'output_directory' => $this->outputDirectory,
        ];
    }
}

final readonly class JobResult
{
    /**
     * @param list<OutputArtifact> $outputs
     */
    public function __construct(
        public array $outputs,
        public ?int $peakMemoryBytes,
    ) {}
}

final readonly class OutputArtifact
{
    public function __construct(
        public string $name,
        public int $bytes,
        public int $width,
        public int $height,
        public string $format,
    ) {}
}

final readonly class WorkerSample
{
    /**
     * @param list<OutputArtifact> $outputs
     */
    public function __construct(
        public int $wallTimeNs,
        public ?int $peakMemoryBytes,
        public array $outputs,
    ) {}
}

final readonly class ProfileResult
{
    /**
     * @param list<OutputArtifact> $outputs
     */
    public function __construct(
        public string $engineLabel,
        public string $scenarioLabel,
        public string $profile,
        public int $concurrency,
        public int $operations,
        public float $medianMs,
        public float $p95Ms,
        public float $throughputOpsPerSecond,
        public ?int $peakMemoryBytes,
        public string $peakMemoryScope,
        public array $outputs,
    ) {}
}

final readonly class CommandResult
{
    public function __construct(
        public int $exitCode,
        public string $stdout,
        public string $stderr,
        public ?int $childPeakMemoryBytes,
    ) {}
}

$arguments = [];
$serverArguments = $_SERVER['argv'] ?? [];

if (is_array($serverArguments)) {
    foreach ($serverArguments as $argument) {
        if (is_string($argument)) {
            $arguments[] = $argument;
        }
    }
}

try {
    exit((new BenchmarkCli($arguments))->run());
} catch (ImageExceptionInterface $error) {
    fwrite(\STDERR, '[benchmark-image] ' . $error::class . ': ' . $error->getMessage() . "\n");

    exit(1);
}
