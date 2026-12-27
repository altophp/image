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

namespace Alto\Image\Tests;

use Alto\Image\Color;
use Alto\Image\Colour;
use Alto\Image\Tests\Support\SourceClassTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

#[CoversClass(Colour::class)]
final class ColourTest extends SourceClassTestCase
{
    protected const string SUBJECT = Colour::class;

    #[IgnoreDeprecations]
    public function testLegacyColorApi(): void
    {
        if (\PHP_VERSION_ID >= 80400) {
            $this->expectUserDeprecationMessage('Constant ' . Colour::class . '::TRANSPARENT is deprecated since 0.9, and will be removed in 1.0. Use Color::TRANSPARENT instead.');
        }

        foreach (['parse', 'format', 'alpha', 'red', 'green', 'blue', 'isOpaque'] as $method) {
            $this->expectUserDeprecationMessage(\sprintf('Since alto/image 0.9: Colour::%s() is deprecated and will be removed in 1.0. Use Color::%s() instead.', $method, $method));
        }

        self::assertSame(Color::TRANSPARENT, Colour::TRANSPARENT);
        $packed = Colour::parse(value: '#12345678');
        self::assertSame(Color::parse('#12345678'), $packed);
        self::assertSame('12345678', Colour::format(packed: $packed));
        self::assertSame(0x78, Colour::alpha($packed));
        self::assertSame(0x12, Colour::red($packed));
        self::assertSame(0x34, Colour::green($packed));
        self::assertSame(0x56, Colour::blue($packed));
        self::assertFalse(Colour::isOpaque($packed));
    }
}
