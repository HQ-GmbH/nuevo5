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

namespace Nuevo5\AdminApi\Report;

use DateTimeImmutable;
use Nuevo5\PluginSdk\PluginApi;

/**
 * What the user has chosen for a report.
 */
#[PluginApi]
final class ReportQuery
{
    /**
     * @param DateTimeImmutable  $from     first day, 0:00
     * @param DateTimeImmutable  $until    day after the last one, 0:00: compare with "<"
     * @param array<int, string> $shops    chosen shops, id => name; empty for all shops
     * @param bool               $net      net instead of gross amounts
     * @param string|null        $parent   value of the row the report was opened from ({@see ReportDrill})
     * @param string             $language "de" or "en"
     * @param string|null        $sort     name of the column, null for the order of the report
     * @param int                $offset   first row; only of interest for reports that read single pages
     * @param int                $limit    number of rows
     * @param string|null        $search   text the rows have to contain, only for reports with {@see ReportInfo::$searchable}
     */
    public function __construct(
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $until,
        public readonly array $shops = [],
        public readonly bool $net = false,
        public readonly ?string $parent = null,
        public readonly string $language = 'de',
        public readonly ?string $sort = null,
        public readonly bool $descending = false,
        public readonly int $offset = 0,
        public readonly int $limit = 50,
        public readonly ?string $search = null,
    ) {
    }

    /**
     * Shops that get columns of their own: only if there is something to compare.
     *
     * @return array<int, string>
     */
    public function comparedShops(): array
    {
        return \count($this->shops) > 1 ? $this->shops : [];
    }

    /**
     * Every day of the period, "2026-12-21".
     *
     * @return list<string>
     */
    public function days(): array
    {
        return $this->steps($this->from, '+1 day', 'Y-m-d');
    }

    /**
     * Every month the period touches, "2026-12".
     *
     * @return list<string>
     */
    public function months(): array
    {
        return $this->steps($this->from->modify('first day of this month'), '+1 month', 'Y-m');
    }

    /**
     * Monday of every week the period touches.
     *
     * @return list<string>
     */
    public function weeks(): array
    {
        return $this->steps($this->from->modify('monday this week'), '+1 week', 'Y-m-d');
    }

    /**
     * @return list<string>
     */
    private function steps(DateTimeImmutable $first, string $step, string $format): array
    {
        $steps = [];
        for ($day = $first; $day < $this->until; $day = $day->modify($step)) {
            $steps[] = $day->format($format);
        }

        return $steps;
    }
}
