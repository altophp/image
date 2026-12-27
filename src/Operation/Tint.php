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

namespace Alto\Image\Operation;

use Alto\Image\Color;
use Alto\Image\Exception\InvalidArgumentException;
use Alto\Image\Internal\Arguments;
use Alto\Image\Metadata;

/**
 * Maps the image onto one hue, keeping the luminance.
 *
 * @property-read int $colour Deprecated since 0.9 and will be removed in 1.0. Use $color instead.
 *
 * @author Simon André <smn.andre@gmail.com>
 */
final readonly class Tint implements PortableOperationInterface
{
    public int $color;

    /**
     * @param float    $strength how far towards the tint to move, 0.0 through 1.0
     * @param int|null $colour   deprecated since 0.9 and will be removed in 1.0. Use $color instead
     */
    public function __construct(
        ?int $color = null,
        public float $strength = 1.0,
        ?int $colour = null,
    ) {
        $this->color = Arguments::renamed('color', $color, 'colour', $colour) ?? Color::BLACK;

        if ($strength < 0.0 || $strength > 1.0) {
            throw new InvalidArgumentException(\sprintf('Tint strength falls in [0.0, 1.0], got %s.', $strength));
        }
    }

    public function __isset(string $name): bool
    {
        return 'colour' === $name;
    }

    public function __get(string $name): int
    {
        if ('colour' !== $name) {
            throw new \Error(\sprintf('Undefined property: %s::$%s', self::class, $name));
        }

        trigger_deprecation('alto/image', '0.9', 'Tint::$colour is deprecated and will be removed in 1.0. Use Tint::$color instead.');

        return $this->color;
    }

    public function project(Metadata $input): Metadata
    {
        return $input;
    }

    public function __toString(): string
    {
        $parts = ['tint=' . Color::format($this->color)];

        if (1.0 !== $this->strength) {
            $parts[] = 'o:' . json_encode($this->strength, \JSON_THROW_ON_ERROR);
        }

        return implode(',', $parts);
    }

    public static function parse(array $arguments): static
    {
        Arguments::check($arguments, [0 => 'string', 'o' => 'float']);

        return new self(
            Color::parse($arguments['0'] ?? 'black'),
            (float) ($arguments['o'] ?? '1'),
        );
    }
}
