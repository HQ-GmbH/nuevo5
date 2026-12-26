<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Shopware\Tests\Unit\Components\Form;

use Nuevo5\Components\Form\EvenDuration;
use PHPUnit\Framework\TestCase;

class EvenDurationTest extends TestCase
{
    public function testEndsAtTheNextFullStep(): void
    {
        $start = hrtime(true);
        $duration = new EvenDuration(0.1);
        usleep(20000);
        $duration->wait();
        $elapsed = (hrtime(true) - $start) / 1e9;
        static::assertGreaterThanOrEqual(0.099, $elapsed);

        usleep(20000);
        $duration->wait();
        static::assertGreaterThanOrEqual(0.199, (hrtime(true) - $start) / 1e9);
    }
}
