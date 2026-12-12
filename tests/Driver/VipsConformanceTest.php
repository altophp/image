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

namespace Alto\Image\Tests\Driver;

use Alto\Image\Driver\DriverInterface;
use Alto\Image\Driver\Vips\VipsDriver;
use Alto\Image\Tests\Support\DriverTestCase;

/**
 * The conformance kit, applied to the vips driver.
 *
 * @author Simon André <smn.andre@gmail.com>
 */
final class VipsConformanceTest extends DriverTestCase
{
    protected function driver(): DriverInterface
    {
        return new VipsDriver();
    }
}
