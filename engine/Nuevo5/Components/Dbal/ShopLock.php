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

namespace Nuevo5\Components\Dbal;

use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Named lock of this shop. GET_LOCK() of MySQL and MariaDB is valid for the whole database server, not for one
 * database: with the bare name, shops on the same server would block each other (e.g. the background runs of all shops
 * whose cron job starts at the same minute). The name therefore gets a part that depends on the database.
 */
#[PluginApi]
final class ShopLock
{
    /**
     * SQL of the name; %s is the expression of the name within the shop, e.g. a placeholder. MySQL allows 64
     * characters, 13 of them are used here.
     */
    public const NAME = "CONCAT(%s, '@', LEFT(SHA1(DATABASE()), 12))";

    /**
     * False if another connection still holds the lock after the given seconds.
     */
    public static function acquire(Connection $connection, string $name, int $seconds = 0): bool
    {
        return (int) $connection->fetchOne('SELECT GET_LOCK(' . \sprintf(self::NAME, '?') . ', ?)', [$name, $seconds]) === 1;
    }

    public static function release(Connection $connection, string $name): void
    {
        $connection->fetchOne('SELECT RELEASE_LOCK(' . \sprintf(self::NAME, '?') . ')', [$name]);
    }
}
