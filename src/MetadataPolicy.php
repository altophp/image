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
 * Controls which source metadata survives; the default retains only the color profile.
 *
 * @author Simon André <smn.andre@gmail.com>
 */
enum MetadataPolicy: string
{
    /**
     * Remove every profile and every tag.
     */
    case Strip = 'strip';

    /**
     * Keep the color profile, remove EXIF, IPTC and XMP.
     */
    case ColorProfile = 'profile';

    /**
     * Keep everything the driver can carry across.
     */
    case Keep = 'keep';

    /**
     * @deprecated since 0.9 and will be removed in 1.0. Use MetadataPolicy::ColorProfile instead.
     */
    #[\Deprecated('and will be removed in 1.0. Use MetadataPolicy::ColorProfile instead.', since: '0.9')]
    public const self ColourProfile = self::ColorProfile;

    public function keepsProfile(): bool
    {
        return self::ColorProfile === $this || self::Keep === $this;
    }

    public function keepsMetadata(): bool
    {
        return self::Keep === $this;
    }

    public function keepsEverything(): bool
    {
        return self::Keep === $this;
    }

    /**
     * Projects the metadata guaranteed to remain after applying this policy.
     */
    public function project(Metadata $metadata): Metadata
    {
        return match ($this) {
            self::Strip => $metadata->withoutIcc()->with(hasMetadata: false),
            self::ColorProfile => $metadata->with(hasMetadata: false),
            self::Keep => $metadata,
        };
    }
}
