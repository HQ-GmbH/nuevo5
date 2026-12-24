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

namespace Shopware\Tests\Unit\Components\HttpCache;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Shopware\Components\HttpCache\InvalidationDate\InvalidationDateTrait;

class InvalidationDateTraitTest extends TestCase
{
    public function testNearestDateIsUsedInAnyOrder(): void
    {
        $dates = array_map(static fn (string $time): string => (new DateTimeImmutable($time))->format('Y-m-d H:i:s'), ['+40 days', '+2 hours', '+3 days', '+10 minutes', '+1 month']);
        $dates[] = null;
        $subject = new class() {
            use InvalidationDateTrait {
                getMostRecentDate as public;
            }
        };

        static::assertSame($dates[3], $subject->getMostRecentDate($dates)?->format('Y-m-d H:i:s'));
        static::assertSame($dates[3], $subject->getMostRecentDate(array_reverse($dates))?->format('Y-m-d H:i:s'));
    }
}
