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
use Alto\Image\Driver\Support;
use Alto\Image\Driver\Vips\VipsDriver;
use Alto\Image\Exception\LimitExceededException;
use Alto\Image\Format;
use Alto\Image\Image;
use Alto\Image\Limits;
use Alto\Image\Source;
use Alto\Image\Tests\Support\SourceClassTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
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

    private static function chunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
