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
 * Figures of a report. Rows may hold further keys that no column shows, e.g. ids for links.
 *
 * @phpstan-type Row array<string, string|int|float|bool|null>
 */
#[PluginApi]
final class ReportResult
{
    /**
     * @param list<ReportColumn>                         $columns
     * @param list<Row>                                  $rows
     * @param array<string, int|float|null>              $totals  values of the whole period by the name of the column
     * @param int|null                                   $total   number of all rows, null if $rows are all of them
     * @param list<ReportDrill>                          $drills
     * @param list<array{parent: string, label: string}> $path    rows above the current one, the outermost first
     */
    private function __construct(
        public readonly array $columns,
        public readonly array $rows,
        public readonly array $totals,
        public readonly ?int $total,
        public readonly ?ReportChart $chart,
        public readonly array $drills,
        public readonly array $path,
    ) {
    }

    /**
     * All rows, in the order they have without another choice of the user.
     *
     * @param list<ReportColumn>                         $columns
     * @param list<Row>                                  $rows
     * @param array<string, int|float|null>              $totals
     * @param list<ReportDrill>                          $drills
     * @param list<array{parent: string, label: string}> $path
     */
    public static function all(array $columns, array $rows, array $totals = [], ?ReportChart $chart = null, array $drills = [], array $path = []): self
    {
        return new self($columns, $rows, $totals, null, $chart, $drills, $path);
    }

    /**
     * Only the rows from $query->offset on, at most $query->limit, sorted by $query->sort. A chart with shares needs the
     * largest rows and the sum of the column in $totals, so it is only possible for the first page in the matching order.
     *
     * @param list<ReportColumn>                         $columns
     * @param list<Row>                                  $rows
     * @param int                                        $total   number of all rows
     * @param array<string, int|float|null>              $totals
     * @param list<ReportDrill>                          $drills
     * @param list<array{parent: string, label: string}> $path
     */
    public static function page(array $columns, array $rows, int $total, array $totals = [], ?ReportChart $chart = null, array $drills = [], array $path = []): self
    {
        return new self($columns, $rows, $totals, $total, $chart, $drills, $path);
    }
}
