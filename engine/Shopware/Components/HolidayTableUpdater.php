<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-23; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components;

use DateTime;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use RuntimeException;

class HolidayTableUpdater
{
    private Connection $db;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    /**
     * Updates entries in s_premium_holidays to the current date
     *
     * @return void
     */
    public function update()
    {
        $date = new DateTime('now');

        // Update new, or outdated holidays to current year
        $holidays = $this->getPastHolidays();
        if (empty($holidays)) {
            return;
        }

        $currentYear = (int) $date->format('Y');
        $this->updateHolidaysForYear($holidays, $currentYear);

        // Update past holidays to next years date
        $holidays = $this->getPastHolidays();
        if (empty($holidays)) {
            return;
        }

        $nextYear = $currentYear + 1;
        $this->updateHolidaysForYear($holidays, $nextYear);
    }

    /**
     * nuevo5: the next day of a holiday, today included, without changing the table; null if the calculation cannot be
     * run or has no such day. The stored date is only updated when a customer opens the checkout.
     */
    public function getNextDate(string $calculation): ?string
    {
        $year = (int) date('Y');
        foreach ([$year, $year + 1] as $candidate) {
            try {
                $date = $this->db->fetchOne('SELECT DATE(' . $this->getExpression($calculation, $candidate) . ')');
            } catch (DbalException) {
                return null;
            }
            if (\is_string($date) && $date >= date('Y-m-d')) {
                return $date;
            }
        }

        return null;
    }

    /**
     * @return array<int, string[]>
     */
    private function getPastHolidays(): array
    {
        return $this->db->fetchAllAssociative(
            '
            SELECT id, calculation, `date`
            FROM `s_premium_holidays`
            WHERE `date` < CURDATE()
            '
        );
    }

    /**
     * @param array<int, string[]> $holidays
     */
    private function updateHolidaysForYear(array $holidays, int $year): void
    {
        foreach ($holidays as $holiday) {
            $id = $holiday['id'];
            $calculation = $this->getExpression((string) $holiday['calculation'], $year);

            $sql = <<<SQL
UPDATE s_premium_holidays
set `date` = $calculation
WHERE id = ?
SQL;
            $this->db->executeStatement($sql, [$id]);
        }
    }

    /**
     * SQL of the calculation for a year
     */
    private function getExpression(string $calculation, int $year): string
    {
        $calculation = preg_replace(
            "#DATE\('(\d+)[\-/](\d+)'\)#i",
            "DATE(CONCAT(YEAR(),'-','\$1-\$2'))",
            $calculation
        );
        if (!\is_string($calculation)) {
            throw new RuntimeException('Holiday calculating string could not be created');
        }

        return str_replace(['EASTERDATE()', 'YEAR()'], ["'" . $this->getEasterDateForYear($year) . "'", "'$year'"], $calculation);
    }

    private function getEasterDateForYear(int $year): string
    {
        // Not easter_date(): it takes midnight of the operating system, in PHP that can be the day before
        $days = \function_exists('easter_days') ? easter_days($year) : $this->getEasterDays($year);

        return date('Y-m-d', (int) mktime(0, 0, 0, 3, 21 + $days, $year));
    }

    private function getEasterDays(int $year): int
    {
        $G = $year % 19;
        $C = (int) ($year / 100);
        $H = (int) ($C - (int) ($C / 4) - (int) ((8 * $C + 13) / 25) + 19 * $G + 15) % 30;
        $I = (int) $H - (int) ($H / 28) * (1 - (int) ($H / 28) * (int) (29 / ($H + 1)) * ((int) (21 - $G) / 11));
        $J = ($year + (int) ($year / 4) + $I + 2 - $C + (int) ($C / 4)) % 7;
        $L = $I - $J;
        $month = 3 + (int) (($L + 40) / 44);
        $day = (int) ($L + 28 - 31 * ((int) ($month / 4)));
        $E = mktime(0, 0, 0, $month, $day, $year) - mktime(0, 0, 0, 3, 21, $year);

        return (int) round($E / (60 * 60 * 24));
    }
}
