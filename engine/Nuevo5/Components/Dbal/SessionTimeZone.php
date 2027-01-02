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

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Time zone of a database connection: NOW() and CURDATE() have to give the time and day of date() in PHP. The updater
 * uses this class too, so it needs nothing else of the shop.
 */
final class SessionTimeZone
{
    /**
     * Highest offset every supported database accepts (MariaDB and MySQL before 8.0.19), in seconds
     */
    private const MAX_OFFSET = 46800;

    /**
     * SQL expression for "SET @@session.time_zone". In the section "db" of config.php, "time_zone" in "session" comes
     * first, then "timezone". Otherwise one of these, decided by the database within the same statement:
     *
     * 1. its own zone if it has the clock of PHP, in winter and in summer;
     * 2. the zone of PHP by name, which follows the change to daylight saving time during a long connection. Needs the
     *    time zone tables of the database, CONVERT_TZ() gives NULL without them;
     * 3. the current offset of PHP.
     *
     * @param array<string, mixed> $dbConfig
     */
    public static function expression(PDO $connection, array $dbConfig, ?DateTimeZone $zone = null, ?DateTimeImmutable $now = null): string
    {
        $configured = $dbConfig['session']['time_zone'] ?? $dbConfig['timezone'] ?? null;
        if (\is_scalar($configured)) {
            return $connection->quote((string) $configured);
        }

        $zone ??= new DateTimeZone(date_default_timezone_get());
        $now = ($now ?? new DateTimeImmutable())->setTimezone($zone);
        $utc = new DateTimeZone('UTC');
        $name = $connection->quote($zone->getName());
        $own = $named = [];
        foreach ([$now, $now->setDate((int) $now->format('Y'), 1, 1), $now->setDate((int) $now->format('Y'), 7, 1)] as $time) {
            $local = $time->format("'Y-m-d H:i:s'");
            $own[] = 'FROM_UNIXTIME(' . $time->getTimestamp() . ') = ' . $local;
            $named[] = 'CONVERT_TZ(' . $time->setTimezone($utc)->format("'Y-m-d H:i:s'") . ", '+00:00', " . $name . ') = ' . $local;
        }

        return 'CASE WHEN ' . implode(' AND ', $own) . ' THEN @@session.time_zone WHEN ' . implode(' AND ', $named) . ' THEN ' . $name
            . ' ELSE ' . ($now->getOffset() > self::MAX_OFFSET ? '@@session.time_zone' : "'" . $now->format('P') . "'") . ' END';
    }

    /**
     * Gives PHP the time zone it has in the shop, for the updater, which starts without the kernel. Same order and same
     * rules as Kernel::setPhpSettings() with the default of engine/Shopware/Configs/Default.php: PHP ignores an unknown
     * zone. date_default_timezone_set() would win over the kernel and over config.php, if that calls it.
     *
     * @param array<string, mixed> $phpSettings section "phpsettings" of config.php
     *
     * @return string|null zone that PHP does not know
     */
    public static function useZoneOfShop(array $phpSettings): ?string
    {
        $unknown = null;
        $flat = \array_key_exists('date.timezone', $phpSettings) ? $phpSettings['date.timezone'] : 'Europe/Berlin';
        foreach ([$flat, $phpSettings['date']['timezone'] ?? null] as $zone) {
            if (\is_scalar($zone)) {
                // Not by the return value: it is also false if the server does not allow another zone
                set_error_handler(static function () use ($zone, &$unknown): bool {
                    $unknown = (string) $zone;

                    return true;
                });
                ini_set('date.timezone', (string) $zone);
                restore_error_handler();
            }
        }

        return $unknown;
    }
}
