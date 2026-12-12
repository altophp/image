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

use Alto\Image\Anchor;
use Alto\Image\Driver\Vips\VipsDriver;
use Alto\Image\Driver\Vips\VipsPipeline;
use Alto\Image\Exception\LimitExceededException;
use Alto\Image\Image;
use Alto\Image\Limits;
use Alto\Image\Tests\Support\SourceClassTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class VipsPipelineTest extends SourceClassTestCase
{
    protected const string SUBJECT = VipsPipeline::class;

    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/alto-vips-pipeline-' . bin2hex(random_bytes(6));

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

    public function testOverlayPathOptionsAreNeutralized(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();
        $basePath = $this->fixture('base.png', self::solidPng(5, 5, 255, 255, 255));
        $markPath = $this->fixture('mark.png', self::solidPng(2, 2, 255, 0, 0));
        $baseBytes = (string) file_get_contents($basePath);
        $result = Image::open($basePath)
            ->using($driver)
            ->overlay($markPath . '[shrink=9]', Anchor::TopLeft)
            ->png()
            ->bytes();

        self::assertNotSame($baseBytes, $result);
    }

    public function testOverlayDecodedPixelsAreCheckedAgainstLimits(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $basePath = $this->fixture('base.png', self::solidPng(2, 2, 255, 255, 255));
        $markPath = $this->fixture('mark.png', self::solidPng(3, 3, 0, 0, 0));

        $this->expectException(LimitExceededException::class);

        Image::open($basePath)
            ->using(new VipsDriver())
            ->within(new Limits(maxPixels: 4))
            ->overlay($markPath, Anchor::Center)
            ->png()
            ->bytes();
    }

    public function testOverlayRejectsStreamWrappers(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $basePath = $this->fixture('base.png', self::solidPng(8, 8, 255, 255, 255));
        $markPath = $this->fixture('mark.png', self::solidPng(2, 2, 0, 0, 0));

        $this->expectException(\Alto\Image\Exception\DriverException::class);

        Image::open($basePath)
            ->using(new VipsDriver())
            ->overlay('file://' . $markPath, Anchor::Center)
            ->png()
            ->bytes();
    }

    private function fixture(string $name, string $bytes): string
    {
        $path = $this->directory . '/' . $name;

        if (false === file_put_contents($path, $bytes)) {
            self::fail('Could not write the fixture file.');
        }

        return $path;
    }

    private static function solidPng(int $width, int $height, int $red, int $green, int $blue): string
    {
        $pixel = pack('C3', $red, $green, $blue);
        $data = str_repeat("\x00" . str_repeat($pixel, $width), $height);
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
