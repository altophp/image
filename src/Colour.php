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

namespace Alto\Image;

/**
 * Original spelling of the packed color helpers.
 *
 * @deprecated since 0.9 and will be removed in 1.0. Use {@see Color} instead.
 *
 * @author Simon André <smn.andre@gmail.com>
 */
final class Colour
{
    #[\Deprecated('and will be removed in 1.0. Use Color::TRANSPARENT instead.', since: '0.9')]
    public const int TRANSPARENT = Color::TRANSPARENT;

    public static function parse(string $value): int
    {
        trigger_deprecation('alto/image', '0.9', 'Colour::parse() is deprecated and will be removed in 1.0. Use Color::parse() instead.');

        return Color::parse($value);
    }

    public static function format(int $packed): string
    {
        trigger_deprecation('alto/image', '0.9', 'Colour::format() is deprecated and will be removed in 1.0. Use Color::format() instead.');

        return Color::format($packed);
    }

    /**
     * @return int<0, 255>
     */
    public static function alpha(int $packed): int
    {
        trigger_deprecation('alto/image', '0.9', 'Colour::alpha() is deprecated and will be removed in 1.0. Use Color::alpha() instead.');

        return Color::alpha($packed);
    }

    /**
     * @return int<0, 255>
     */
    public static function red(int $packed): int
    {
        trigger_deprecation('alto/image', '0.9', 'Colour::red() is deprecated and will be removed in 1.0. Use Color::red() instead.');

        return Color::red($packed);
    }

    /**
     * @return int<0, 255>
     */
    public static function green(int $packed): int
    {
        trigger_deprecation('alto/image', '0.9', 'Colour::green() is deprecated and will be removed in 1.0. Use Color::green() instead.');

        return Color::green($packed);
    }

    /**
     * @return int<0, 255>
     */
    public static function blue(int $packed): int
    {
        trigger_deprecation('alto/image', '0.9', 'Colour::blue() is deprecated and will be removed in 1.0. Use Color::blue() instead.');

        return Color::blue($packed);
    }

    public static function isOpaque(int $packed): bool
    {
        trigger_deprecation('alto/image', '0.9', 'Colour::isOpaque() is deprecated and will be removed in 1.0. Use Color::isOpaque() instead.');

        return Color::isOpaque($packed);
    }
}
