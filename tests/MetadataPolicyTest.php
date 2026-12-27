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

use Alto\Image\MetadataPolicy;
use Alto\Image\Tests\Support\SourceClassTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

#[CoversClass(MetadataPolicy::class)]
final class MetadataPolicyTest extends SourceClassTestCase
{
    protected const string SUBJECT = MetadataPolicy::class;

    #[IgnoreDeprecations]
    public function testLegacyColourProfileIsTheSamePolicy(): void
    {
        if (\PHP_VERSION_ID >= 80400) {
            $this->expectUserDeprecationMessage('Constant ' . MetadataPolicy::class . '::ColourProfile is deprecated since 0.9, and will be removed in 1.0. Use MetadataPolicy::ColorProfile instead.');
        }

        self::assertSame(MetadataPolicy::from('profile'), MetadataPolicy::ColourProfile);
        self::assertSame(MetadataPolicy::ColorProfile, MetadataPolicy::ColourProfile);
    }
}
