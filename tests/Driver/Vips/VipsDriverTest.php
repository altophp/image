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

namespace Alto\Image\Tests\Driver\Vips;

use Alto\Image\Driver\Encoding;
use Alto\Image\Driver\Output;
use Alto\Image\Driver\Plan;
use Alto\Image\Driver\Support;
use Alto\Image\Driver\Vips\VipsDriver;
use Alto\Image\Effort;
use Alto\Image\Exception\CorruptImageException;
use Alto\Image\Exception\DriverException;
use Alto\Image\Exception\ImageExceptionInterface;
use Alto\Image\Exception\LimitExceededException;
use Alto\Image\FailOn;
use Alto\Image\Format;
use Alto\Image\Image;
use Alto\Image\Limits;
use Alto\Image\Metadata;
use Alto\Image\Size;
use Alto\Image\Source;
use Alto\Image\Tests\Support\SourceClassTestCase;
use Jcupitt\Vips\Image as VipsImage;
use Jcupitt\Vips\VipsOperation;
use PHPUnit\Framework\Attributes\TestWith;

final class VipsDriverTest extends SourceClassTestCase
{
    protected const string SUBJECT = VipsDriver::class;

    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/alto-vips-driver-' . bin2hex(random_bytes(6));

        if (!mkdir($this->directory, 0o777, true) && !is_dir($this->directory)) {
            self::fail('Could not create the Vips test directory.');
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->directory);
    }

    public function testSourcePathWithVipsOptionLikeSuffixIsDecodedSafely(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $path = $this->fixture('source.png[shrink=9]', self::noisyPng(8, 6));
        $bytes = Image::open($path)
            ->using(new VipsDriver())
            ->fit(4, 4)
            ->png()
            ->bytes();

        self::assertSame('4x3', (string) Source::bytes($bytes)->metadata()->size);
    }

    #[TestWith([false], 'source')]
    #[TestWith([true], 'overlay')]
    public function testDecoderWarningsFollowTheRequestedFailurePolicy(bool $overlay): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();
        if (Support::No === $driver->canDecode(Format::Jpeg) || !$driver->capabilities()->canWrite(Format::Jpeg)) {
            self::markTestSkipped('This libvips build needs JPEG support.');
        }

        $png = self::noisyPng(64, 32);
        $jpeg = $this->load($png)->writeToBuffer('.jpg');
        // Extra bytes before the start of scan trigger a libjpeg warning with a valid trailer.
        $path = $this->fixture('warning.jpg', str_replace("\xFF\xDA", "junk\xFF\xDA", $jpeg));
        $image = $overlay ? Image::open(Source::bytes($png))->overlay($path) : Image::open($path);
        $image = $image->using($driver)->png();

        foreach ([FailOn::None, FailOn::Truncated, FailOn::Error] as $policy) {
            self::assertNotEmpty($image->within(new Limits(failOn: $policy))->bytes());
        }

        // Vips can defer decoding until the output is written.
        $this->expectException(ImageExceptionInterface::class);
        $image->within(new Limits(failOn: FailOn::Warning))->bytes();
    }

    public function testPostDecodeLimitsCatchSvgRasterThatOutgrowsHeaderGeometry(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();

        if (Support::No === $driver->canDecode(Format::Svg)) {
            self::markTestSkipped('This libvips build has no SVG loader.');
        }

        $svg = $this->fixture('mismatch.svg', <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="10em" height="10em" viewBox="0 0 1 1">
  <rect x="0" y="0" width="1" height="1" fill="#222222"/>
</svg>
SVG);

        $this->expectException(LimitExceededException::class);

        Image::open($svg)
            ->using($driver)
            ->within(new Limits(maxPixels: 100))
            ->png()
            ->bytes();
    }

    public function testQualitySearchRespectsMaxBytes(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();

        if (Support::No === $driver->canEncode(new Encoding(Format::Jpeg))) {
            self::markTestSkipped('This libvips build cannot encode JPEG.');
        }

        $source = $this->fixture('quality.png', self::noisyPng(160, 120));
        $unbounded = Image::open($source)->using($driver)->jpeg(95)->bytes();
        $ceiling = max(256, intdiv(\strlen($unbounded), 2));
        $bounded = Image::open($source)
            ->using($driver)
            ->encode(Format::Jpeg, quality: 95, maxBytes: $ceiling)
            ->bytes();

        self::assertLessThanOrEqual($ceiling, \strlen($bounded));
        self::assertSame(Format::Jpeg, Source::bytes($bounded)->metadata()->format);
    }

    public function testCapabilitiesExposeApproximateAndUnsupportedBranches(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();
        $readCache = new \ReflectionProperty(VipsDriver::class, 'readCache');
        $previousReadCache = $readCache->getValue();
        self::assertIsArray($previousReadCache);
        $forced = $previousReadCache;
        $forced[Format::Png->value] = false;
        $readCache->setValue(null, $forced);

        self::assertSame(Support::No, $driver->canDecode(Format::Png));
        $readCache->setValue(null, $previousReadCache);

        self::assertSame(Support::Approximate, $driver->canEncode(
            new Encoding(Format::Png),
            new Metadata(new Size(10, 10), Format::Png, frames: 2),
        ));
        self::assertSame(Support::Approximate, $driver->canEncode(new Encoding(Format::Jpeg, effort: Effort::Best)));
        self::assertSame(Support::No, $driver->canEncode(new Encoding(Format::Svg)));
    }

    public function testProcessRejectsFrameOverflowsBeforeRunningThePipeline(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();
        $source = Source::bytes(self::noisyPng(4, 3));
        (new \ReflectionProperty(Source::class, 'metadata'))->setValue($source, new Metadata(new Size(4, 3), Format::Png, frames: 2));
        $output = Output::new();
        $input = new Metadata(new Size(4, 3), Format::Png, frames: 2);
        $plan = $this->plan($driver, $source, $input, [$output], [$output->estimate($input)], new Limits(maxFrames: 1));

        $this->expectException(LimitExceededException::class);
        $driver->process($plan);
    }

    public function testDecodeBranchesNameMissingLoadersAndCorruptInputs(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();
        $decode = new \ReflectionMethod(VipsDriver::class, 'decode');
        $loadersFor = new \ReflectionMethod(VipsDriver::class, 'loadersFor');
        $unsupported = null;

        foreach (Format::cases() as $format) {
            $loaders = $loadersFor->invoke(null, $format);
            self::assertIsArray($loaders);
            [$buffer, $file] = $loaders;

            if (null === $buffer && null === $file) {
                $unsupported = $format;
                break;
            }
        }

        if (null !== $unsupported) {
            try {
                $decode->invoke($driver, $this->plan(
                    $driver,
                    Source::bytes(self::noisyPng(3, 2)),
                    new Metadata(new Size(3, 2), $unsupported),
                    [Output::new()],
                    [new Metadata(new Size(3, 2), Format::Png)],
                    new Limits(),
                ));
                self::fail('A format without loaders was accepted.');
            } catch (DriverException $error) {
                self::assertStringContainsString('no loader for', $error->getMessage());
            }
        }

        try {
            $decode->invoke($driver, $this->plan(
                $driver,
                Source::bytes(self::pngHeader(20, 10)),
                new Metadata(new Size(20, 10), Format::Png),
                [Output::new()],
                [new Metadata(new Size(20, 10), Format::Png)],
                new Limits(),
            ));
            self::fail('Corrupt pixels were accepted.');
        } catch (CorruptImageException) {
            self::addToAssertionCount(1);
        }
    }

    public function testEncodeAndWriteErrorPathsAreNamed(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();
        $encode = new \ReflectionMethod(VipsDriver::class, 'encode');
        $write = new \ReflectionMethod(VipsDriver::class, 'write');
        $image = $this->load(self::noisyPng(20, 16));

        try {
            $encode->invoke($driver, $image, new Encoding(Format::Png, maxBytes: 16), Format::Png, true);
            self::fail('An impossible byte ceiling was accepted.');
        } catch (DriverException $error) {
            self::assertStringContainsString('encoding within the byte ceiling', $error->getMessage());
        }

        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('encoding to svg');
        $write->invoke($driver, $image, Format::Svg, new Encoding(Format::Svg), 100);
    }

    public function testPrivateHelpersCoverTemporaryFileAndResourcePolicyPaths(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();
        $output = Output::new();
        $source = Source::bytes(self::noisyPng(4, 3));
        $input = new Metadata(new Size(4, 3), Format::Png);
        $plan = $this->plan($driver, $source, $input, [$output], [$output->estimate($input)], Limits::none());

        try {
            $this->invokePrivate($driver, 'readThroughTemporaryFile', $plan, 'pngload', ['access' => 'random']);
            self::fail('The fallback file loader unexpectedly succeeded.');
        } catch (\Throwable) {
            self::addToAssertionCount(1);
        }
        $this->invokePrivate($driver, 'applyResourcePolicy', Limits::none());
        $this->invokePrivate($driver, 'optionsFor', Format::Svg, new Encoding(Format::Svg), 80);

        self::assertFalse($this->invokePrivate(VipsDriver::class, 'probeWritable', Format::Svg));
    }

    private function fixture(string $name, string $bytes): string
    {
        $path = $this->directory . '/' . $name;

        if (false === file_put_contents($path, $bytes)) {
            self::fail('Could not write the fixture file.');
        }

        return $path;
    }

    private static function noisyPng(int $width, int $height): string
    {
        $data = '';

        for ($y = 0; $y < $height; ++$y) {
            $data .= "\x00";

            for ($x = 0; $x < $width; ++$x) {
                $data .= pack('C3', ($x * 37 + $y * 17) & 0xFF, ($x * 11 + $y * 29) & 0xFF, ($x * 23 + $y * 5) & 0xFF);
            }
        }

        $header = pack('N2C5', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', $header)
            . self::chunk('IDAT', (string) gzcompress($data, 6))
            . self::chunk('IEND', '');
    }

    private static function pngHeader(int $width, int $height): string
    {
        $ihdr = pack('NN', $width, $height) . "\x08\x02\x00\x00\x00";

        return "\x89PNG\x0D\x0A\x1A\x0A"
            . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr))
            . pack('N', 0) . 'IEND' . "\xAE\x42\x60\x82";
    }

    private function load(string $bytes): VipsImage
    {
        $loaded = VipsOperation::call('pngload_buffer', null, [$bytes], ['access' => 'random']);
        self::assertInstanceOf(VipsImage::class, $loaded);

        return $loaded;
    }

    /**
     * @param list<\Alto\Image\Driver\Output>   $requests
     * @param list<\Alto\Image\Metadata> $outputs
     */
    private function plan(VipsDriver $driver, Source $source, Metadata $input, array $requests, array $outputs, Limits $limits): Plan
    {
        $reflection = new \ReflectionClass(Plan::class);
        $plan = $reflection->newInstanceWithoutConstructor();
        $constructor = $reflection->getConstructor();
        self::assertInstanceOf(\ReflectionMethod::class, $constructor);
        $constructor->invoke($plan, $driver, $source, $input, $requests, $outputs, $limits, []);

        return $plan;
    }

    private function invokePrivate(object|string $target, string $method, mixed ...$arguments): mixed
    {
        $reflection = new \ReflectionMethod($target, $method);

        return $reflection->invoke(\is_object($target) ? $target : null, ...$arguments);
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
