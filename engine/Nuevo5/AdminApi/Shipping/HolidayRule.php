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

namespace Nuevo5\AdminApi\Shipping;

use DateTimeImmutable;

/**
 * When a holiday is, every year anew. The database column holds SQL that the shop runs when the date has passed
 * ({@see \Shopware\Components\HolidayTableUpdater}); the API only accepts the two forms below and builds the SQL itself.
 *
 * "fixed": the same day every year. "easter": a number of days before (negative) or after Easter Sunday. "other": any
 * other SQL, e.g. the Day of Repentance and Prayer; it is kept and can only be replaced as a whole.
 *
 * @phpstan-type Rule array{type: 'fixed', month: int, day: int}|array{type: 'easter', offset: int}|array{type: 'other'}
 */
final class HolidayRule
{
    public const MAX_OFFSET = 200;

    /**
     * @return Rule
     */
    public static function parse(string $sql): array
    {
        if (preg_match('/^\s*DATE\(\'(\d{1,2})[-\/](\d{1,2})\'\)\s*$/i', $sql, $match) === 1 && self::isDay((int) $match[1], (int) $match[2])) {
            return ['type' => 'fixed', 'month' => (int) $match[1], 'day' => (int) $match[2]];
        }
        if (preg_match('/^\s*EASTERDATE\(\)\s*$/', $sql) === 1) {
            return ['type' => 'easter', 'offset' => 0];
        }
        if (preg_match('/^\s*(?i:DATE_(ADD|SUB))\(\s*EASTERDATE\(\)\s*,\s*(?i:INTERVAL)\s+(\d{1,3})\s+(?i:DAY)\s*\)\s*$/', $sql, $match) === 1) {
            return ['type' => 'easter', 'offset' => (strtoupper($match[1]) === 'SUB' ? -1 : 1) * (int) $match[2]];
        }

        return ['type' => 'other'];
    }

    /**
     * SQL for the column "calculation". The shop only recognizes this spelling.
     */
    public static function sql(string $type, int $first, int $second = 0): string
    {
        return $type === 'fixed'
            ? \sprintf("DATE('%02d-%02d')", $first, $second)
            : \sprintf('DATE_%s(EASTERDATE(), INTERVAL %d DAY)', $first < 0 ? 'SUB' : 'ADD', abs($first));
    }

    /**
     * A day that exists in every year, so not 29 February.
     */
    public static function isDay(int $month, int $day): bool
    {
        return $month >= 1 && $month <= 12 && $day >= 1 && checkdate($month, $day, 2025);
    }

    /**
     * The next day the holiday is on, today included; null for "other".
     *
     * @param Rule $rule
     */
    public static function next(array $rule, DateTimeImmutable $today): ?DateTimeImmutable
    {
        if ($rule['type'] === 'other') {
            return null;
        }
        $today = $today->setTime(0, 0);
        // An offset can move the date into the year before or after
        for ($year = (int) $today->format('Y') - 1;; ++$year) {
            $date = $rule['type'] === 'fixed'
                ? $today->setDate($year, $rule['month'], $rule['day'])
                : self::easter($year)->modify(\sprintf('%+d days', $rule['offset']));
            if ($date->format('Y-m-d') >= $today->format('Y-m-d')) {
                return $date;
            }
        }
    }

    /**
     * Easter Sunday of the Gregorian calendar (Meeus/Jones/Butcher); the PHP extension "calendar" may be missing.
     */
    public static function easter(int $year): DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return new DateTimeImmutable(\sprintf('%04d-%02d-%02d', $year, intdiv($n, 31), $n % 31 + 1));
    }
}
