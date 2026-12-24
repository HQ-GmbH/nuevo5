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

use Nuevo5\PluginSdk\PluginApi;

/**
 * How a report appears in the catalogue and what can be chosen for it.
 */
#[PluginApi]
final class ReportInfo
{
    /**
     * Ten years. The figures of longer periods are hardly ever needed and slow on large tables.
     */
    public const MAX_DAYS = 3660;

    /**
     * Two years, for reports with a row for every day
     */
    public const MAX_DAYS_DAILY = 731;

    /**
     * @param string      $group      "overview", "turnover", "customers", "products", "visitors" or an own name
     * @param string      $hint       what the report shows, one sentence
     * @param int         $position   order in the group, ascending; plugins use 1000 and more
     * @param string|null $groupLabel heading of an own group
     * @param bool        $shops      the report can be limited to shops
     * @param bool        $amounts    the user can choose gross or net amounts
     * @param int         $maxDays    longest period
     * @param bool        $listed     false for reports that are opened from a row of another report or shown on a page of their own
     * @param string|null $note       how the figures are calculated and what they do not contain
     * @param bool        $logged     the rows hold what visitors have typed in, which may be personal: exports are logged
     * @param bool        $searchable the rows can be limited by a text ({@see ReportQuery::$search})
     */
    public function __construct(
        public readonly string $label,
        public readonly string $hint,
        public readonly string $group,
        public readonly int $position = 1000,
        public readonly ?string $groupLabel = null,
        public readonly bool $shops = true,
        public readonly bool $amounts = false,
        public readonly int $maxDays = self::MAX_DAYS,
        public readonly bool $listed = true,
        public readonly ?string $note = null,
        public readonly bool $logged = false,
        public readonly bool $searchable = false,
    ) {
    }
}
