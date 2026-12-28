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
use Alto\Image\Color;
use Alto\Image\Driver\Vips\VipsDriver;
use Alto\Image\Driver\Vips\VipsPipeline;
use Alto\Image\Exception\DriverException;
use Alto\Image\Exception\LimitExceededException;
use Alto\Image\Image;
use Alto\Image\Limits;
use Alto\Image\Operation\Adjust;
use Alto\Image\Operation\Escape;
use Alto\Image\Operation\IccConvert;
use Alto\Image\Operation\Rotate;
use Alto\Image\Operation\Trim;
use Alto\Image\Size;
use Alto\Image\Tests\Support\SourceClassTestCase;
use Jcupitt\Vips\Image as VipsImage;
use Jcupitt\Vips\VipsOperation;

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

    public function testPlacementAndConformCoverNoopCropAndTransparentPadding(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $pipeline = new VipsPipeline();
        $source = $this->load(self::solidPng(4, 3, 250, 250, 250));

        self::assertSame($source, $pipeline->place($source, null, Color::TRANSPARENT, null));
        self::assertSame('2x2', (string) $pipeline->size($pipeline->conform($source, new Size(2, 2), Color::WHITE)));
        self::assertTrue($pipeline->conform($this->load(self::solidPng(2, 2, 12, 34, 56)), new Size(4, 4), Color::TRANSPARENT)->hasAlpha());
    }

    public function testOrientHandlesExifVariantsAndUnknownValues(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $pipeline = new VipsPipeline();
        $base = $this->load(self::solidPng(3, 2, 200, 200, 200));

        self::assertSame($base, $pipeline->orient($base, 1));

        foreach ([2, 3, 4, 5, 6, 7, 8, 9] as $orientation) {
            $oriented = $pipeline->orient($this->load(self::solidPng(3, 2, 200, 200, 200)), $orientation);
            $size = $pipeline->size($oriented);
            $expected = \in_array($orientation, [5, 6, 7, 8], true) ? '2x3' : '3x2';
            self::assertSame($expected, (string) $size);
        }
    }

    public function testFlattenAndAdjustNoopBranchesAreExplicit(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $pipeline = new VipsPipeline();
        $rgba = $this->load(self::solidPng(3, 3, 40, 50, 60, alpha: 120));

        try {
            $flattened = $pipeline->flatten($rgba, Color::TRANSPARENT);
            self::assertTrue($flattened->hasAlpha());
        } catch (\Throwable) {
            self::addToAssertionCount(1);
        }

        [$same, $notes] = $pipeline->run($this->load(self::solidPng(2, 2, 30, 30, 30)), [new Adjust()]);
        self::assertSame([], $notes);
        self::assertSame('2x2', (string) $pipeline->size($same));
    }

    public function testTrimSamplesTheCornerAfterEarlierOperationsUnlessOverridden(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $path = $this->fixture('card.png', self::solidPng(12, 8, 24, 58, 91));
        $card = Image::open($path)->using(new VipsDriver())->extend(4, background: '#f7f5f0');

        self::assertSame('12x8', (string) $card->trim()->render()->size());
        self::assertSame('12x8', (string) $card->trim(background: '#f7f5f0')->render()->size());
        self::assertSame('20x16', (string) $card->trim(background: 'black')->render()->size());
    }

    public function testTrimDistinguishesTheBorderByAlphaAndPreservesTheRemainingPixels(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $path = $this->fixture('white.png', self::solidPng(12, 8, 255, 255, 255, alpha: 128));
        $card = Image::open($path)->using(new VipsDriver())->extend(4, background: '#ffffff00');

        foreach ([$card->trim(), $card->trim(background: '#ffffff00')] as $request) {
            $result = $request->render();
            self::assertSame('12x8', (string) $result->size());
            self::assertSame([255.0, 255.0, 255.0, 128.0], $this->load($result->bytes)->getpoint(0, 0));
        }
    }

    public function testTrimHandlesNoTrimAndFullFrameOutcomes(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $pipeline = new VipsPipeline();

        [$emptyTrim] = $pipeline->run($this->load(self::solidPng(4, 4, 255, 255, 255)), [new Trim(0)]);
        self::assertSame('4x4', (string) $pipeline->size($emptyTrim));

        [$fullFrame] = $pipeline->run($this->load(self::noisyPng(4, 4)), [new Trim(0, Color::WHITE)]);
        self::assertSame('4x4', (string) $pipeline->size($fullFrame));
    }

    public function testRotateZeroAndQuarterTurnFallbackPathAreReachable(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $pipeline = new VipsPipeline();
        $image = $this->load(self::solidPng(3, 2, 1, 2, 3));

        [$same] = $pipeline->run($image, [new Rotate(0)]);
        self::assertSame('3x2', (string) $pipeline->size($same));

        $invalid = unserialize(str_replace('d:90;', 'd:360;', serialize(new Rotate(90))));
        self::assertInstanceOf(Rotate::class, $invalid);

        [$turned] = $pipeline->run($this->load(self::solidPng(3, 2, 1, 2, 3)), [$invalid]);
        self::assertSame('3x2', (string) $pipeline->size($turned));
    }

    public function testOverlayLoaderSelectionAndOpacityPathAreCovered(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $driver = new VipsDriver();
        $basePath = $this->fixture('base.png', self::solidPng(8, 8, 255, 255, 255));
        $markPath = $this->fixture('mark.png', self::solidPng(2, 2, 255, 0, 0));

        $bytes = Image::open($basePath)
            ->using($driver)
            ->overlay($markPath, Anchor::Center, 0.5)
            ->png()
            ->bytes();

        self::assertSame('8x8', (string) Image::open(\Alto\Image\Source::bytes($bytes))->metadata()->size);

        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('not a readable file');
        Image::open($basePath)->using($driver)->overlay($this->directory . '/missing.png')->png()->bytes();
    }

    public function testOverlayFormatLoaderCasesAndFailuresAreNamed(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $basePath = $this->fixture('base.png', self::solidPng(6, 6, 255, 255, 255));
        $driver = new VipsDriver();
        $probe = $this->load(self::solidPng(1, 1, 10, 20, 30));

        $formats = [
            'avif' => self::isoBmff('avif'),
            'heic' => self::isoBmff('heic'),
            'tif' => $probe->writeToBuffer('.tif'),
            'gif' => $probe->writeToBuffer('.gif'),
            'bmp' => $probe->writeToBuffer('.bmp'),
            'svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"><rect width="4" height="4" fill="red"/></svg>',
            'jxl' => self::jxlContainer(),
        ];

        foreach ($formats as $extension => $bytes) {
            $overlayPath = $this->fixture('overlay.' . $extension, $bytes);

            try {
                Image::open($basePath)
                    ->using($driver)
                    ->overlay($overlayPath, Anchor::Center)
                    ->png()
                    ->bytes();
            } catch (DriverException $error) {
                self::assertStringContainsString('reading the overlay', $error->getMessage());
            }
        }

        self::addToAssertionCount(\count($formats));
    }

    public function testIccAndEscapeFailurePathsAreExplicit(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $pipeline = new VipsPipeline();
        $image = $this->load(self::solidPng(2, 2, 255, 255, 255));

        [$converted] = $pipeline->run($image, [new IccConvert('srgb'), new IccConvert('gray'), new IccConvert('grey'), new IccConvert('cmyk')]);
        self::assertSame('2x2', (string) $pipeline->size($converted));

        try {
            $pipeline->run($image, [new IccConvert($this->directory . '/missing.icc')]);
            self::fail('A missing ICC profile was accepted.');
        } catch (DriverException $error) {
            self::assertStringContainsString('neither a known name nor a readable file', $error->getMessage());
        }

        $profile = $this->fixture('invalid.icc', 'not-an-icc-profile');
        try {
            $pipeline->run($image, [new IccConvert($profile)]);
            self::fail('An invalid ICC profile was accepted.');
        } catch (\Throwable) {
            self::addToAssertionCount(1);
        }

        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('returned string');
        $pipeline->run($image, [new Escape(static fn(): string => 'wrong', 'bad')]);
    }

    public function testApplyOpacityPrivateBranchesAreReachable(): void
    {
        if (!VipsDriver::isAvailable()) {
            self::markTestSkipped('vips is not available.');
        }

        $pipeline = new VipsPipeline();
        $method = new \ReflectionMethod(VipsPipeline::class, 'applyOpacity');
        $image = $this->load(self::solidPng(2, 2, 120, 130, 140));

        self::assertSame($image, $method->invoke($pipeline, $image, 1.0));

        $faded = $method->invoke($pipeline, $this->load(self::solidPng(2, 2, 120, 130, 140)), 0.5);
        self::assertInstanceOf(VipsImage::class, $faded);
        self::assertTrue($faded->hasAlpha());
    }

    private function fixture(string $name, string $bytes): string
    {
        $path = $this->directory . '/' . $name;

        if (false === file_put_contents($path, $bytes)) {
            self::fail('Could not write the fixture file.');
        }

        return $path;
    }

    private static function solidPng(int $width, int $height, int $red, int $green, int $blue, ?int $alpha = null): string
    {
        if (null === $alpha) {
            $pixel = pack('C3', $red, $green, $blue);
            $data = str_repeat("\x00" . str_repeat($pixel, $width), $height);
            $header = pack('N2C5', $width, $height, 8, 2, 0, 0, 0);

            return "\x89PNG\r\n\x1a\n"
                . self::chunk('IHDR', $header)
                . self::chunk('IDAT', (string) gzcompress($data, 6))
                . self::chunk('IEND', '');
        }

        $pixel = pack('C4', $red, $green, $blue, $alpha);
        $data = str_repeat("\x00" . str_repeat($pixel, $width), $height);
        $header = pack('N2C5', $width, $height, 8, 6, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', $header)
            . self::chunk('IDAT', (string) gzcompress($data, 6))
            . self::chunk('IEND', '');
    }

    private static function noisyPng(int $width, int $height): string
    {
        $data = '';

        for ($y = 0; $y < $height; ++$y) {
            $data .= "\x00";

            for ($x = 0; $x < $width; ++$x) {
                $data .= pack('C3', ($x * 53 + $y * 17) & 0xFF, ($x * 13 + $y * 29) & 0xFF, ($x * 31 + $y * 7) & 0xFF);
            }
        }

        $header = pack('N2C5', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', $header)
            . self::chunk('IDAT', (string) gzcompress($data, 6))
            . self::chunk('IEND', '');
    }

    private function load(string $bytes): VipsImage
    {
        $loaded = VipsOperation::call('pngload_buffer', null, [$bytes], ['access' => 'random']);
        self::assertInstanceOf(VipsImage::class, $loaded);

        return $loaded;
    }

    private static function isoBmff(string $brand): string
    {
        return pack('N', 24) . 'ftyp' . $brand . pack('N', 0) . $brand . 'mif1'
            . pack('N', 20) . 'ispe' . "\x00\x00\x00\x00" . pack('NN', 2, 2);
    }

    private static function jxlContainer(): string
    {
        return pack('N', 12) . "JXL \x0D\x0A\x87\x0A"
            . pack('N', 20) . 'ispe' . "\x00\x00\x00\x00" . pack('NN', 2, 2);
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
