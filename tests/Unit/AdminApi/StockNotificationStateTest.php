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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\StockNotification\NotificationReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Why no mail went out yet (docs/backend/stock-notifications.md), with the conditions of the cron job.
 */
class StockNotificationStateTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, int|null>, string}>
     */
    public static function rows(): iterable
    {
        yield 'mails go out' => [[], 'ready'];
        yield 'nobody waits' => [['waiting' => 0, 'active' => 0], 'done'];
        yield 'article deleted' => [['article_id' => null], 'missing'];
        yield 'article inactive' => [['active' => 0], 'inactive'];
        yield 'variant inactive' => [['variant_active' => 0], 'inactive'];
        yield 'notification off' => [['notification' => 0], 'disabled'];
        yield 'no stock' => [['instock' => 0, 'minpurchase' => 0], 'waiting'];
        yield 'less than the minimum' => [['instock' => 4, 'minpurchase' => 5], 'waiting'];
    }

    /**
     * @param array<string, int|null> $row
     */
    #[DataProvider('rows')]
    public function testState(array $row, string $expected): void
    {
        static::assertSame($expected, NotificationReader::state($row + ['waiting' => 2, 'article_id' => 5, 'active' => 1, 'variant_active' => 1, 'notification' => 1, 'instock' => 3, 'minpurchase' => 1]));
    }
}
