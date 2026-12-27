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

namespace Alto\Image\Tests\Operation;

use Alto\Image\Color;
use Alto\Image\Operation\Tint;
use Alto\Image\Tests\Support\SourceClassTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Tint::class)]
final class TintTest extends SourceClassTestCase
{
    protected const string SUBJECT = Tint::class;

    public function testLegacyColourArgument(): void
    {
        $this->expectUserDeprecationMessage('Since alto/image 0.9: The $colour argument is deprecated and will be removed in 1.0. Use $color instead.');
        $tint = new Tint(colour: Color::TRANSPARENT, strength: 0.5);

        self::assertSame(Color::TRANSPARENT, $tint->color);
        self::assertEquals(new Tint(color: Color::TRANSPARENT, strength: 0.5), $tint);
        self::assertSame(Color::BLACK, (new Tint())->color);
    }

    public function testLegacyColourIsOnlyAvailableOnRead(): void
    {
        $tint = new Tint(color: Color::TRANSPARENT);
        self::assertFalse(property_exists($tint, 'colour'));
        self::assertTrue(isset($tint->colour));
        self::assertArrayNotHasKey('colour', get_object_vars($tint));
        self::assertJsonStringEqualsJsonString('{"color":0,"strength":1}', json_encode($tint, \JSON_THROW_ON_ERROR));

        $this->expectUserDeprecationMessage('Since alto/image 0.9: Tint::$colour is deprecated and will be removed in 1.0. Use Tint::$color instead.');
        self::assertSame($tint->color, $tint->colour);
    }

    public function testUnknownPropertiesAreNotColorAliases(): void
    {
        $tint = new Tint();
        self::assertFalse(isset($tint->colourSpace));
        $this->expectException(\Error::class);
        $this->expectExceptionMessage('Undefined property: ' . Tint::class . '::$colourSpace');
        $tint->__get('colourSpace');
    }
}
