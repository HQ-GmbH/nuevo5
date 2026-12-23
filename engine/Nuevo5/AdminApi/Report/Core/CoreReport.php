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

namespace Nuevo5\AdminApi\Report\Core;

use Nuevo5\AdminApi\Report\AnalyticsSource;
use Nuevo5\AdminApi\Report\Report;
use Nuevo5\AdminApi\Report\ReportChart;
use Nuevo5\AdminApi\Report\ReportColumn;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\Math\Rounding;

/**
 * Common parts of the reports of nuevo5.
 */
abstract class CoreReport implements Report
{
    public function __construct(protected readonly AnalyticsSource $source)
    {
    }

    public function rights(): array
    {
        return [['analytics', 'read']];
    }

    protected static function text(string $language, string $key): string
    {
        return ReportTexts::get($language, $key);
    }

    /**
     * @param string $key text of the column; its explanation is the text "<key>.help", if there is one
     */
    protected static function column(ReportQuery $query, string $name, string $type, string $key, ?string $article = null): ReportColumn
    {
        return new ReportColumn($name, $type, self::text($query->language, $key), ReportTexts::find($query->language, $key . '.help'), null, true, $article);
    }

    /**
     * Column with an amount, labelled as gross or net.
     */
    protected static function amountColumn(ReportQuery $query, string $name, string $key, string $help = 'turnover.help'): ReportColumn
    {
        $label = self::text($query->language, $key) . ' ' . self::text($query->language, $query->net ? 'net' : 'gross');

        return new ReportColumn($name, 'money', $label, ReportTexts::find($query->language, $help));
    }

    /**
     * The column once more for each compared shop, named "<name><shop id>".
     *
     * @return list<ReportColumn>
     */
    protected static function shopColumns(ReportQuery $query, ReportColumn $column): array
    {
        $columns = [];
        foreach ($query->comparedShops() as $shopId => $shop) {
            $columns[] = new ReportColumn($column->name . $shopId, $column->type, $column->label . ' – ' . $shop, null, $shopId);
        }

        return $columns;
    }

    /**
     * Measure of a chart: one line for each compared shop, otherwise one for all.
     *
     * @return array{label: string, columns: list<string>}
     */
    protected static function measure(ReportQuery $query, ReportColumn $column): array
    {
        $names = array_map(static fn (int $shopId): string => $column->name . $shopId, array_keys($query->comparedShops()));

        return ['label' => $column->label, 'columns' => $names !== [] ? $names : [$column->name]];
    }

    /**
     * Chart of a report that reads single pages: possible if its rows start with the largest values.
     */
    protected static function topChart(ReportQuery $query, string $category, ReportColumn $column): ?ReportChart
    {
        $largestFirst = $query->sort === null || ($query->sort === $column->name && $query->descending);

        return $query->offset === 0 && $largestFirst
            ? new ReportChart(ReportChart::SHARES, $category, [['label' => $column->label, 'columns' => [$column->name]]])
            : null;
    }

    /**
     * Columns of plugins in a report that reads single pages: the database could only sort by the known ones.
     *
     * @param list<ReportColumn> $columns
     *
     * @return list<ReportColumn>
     */
    protected static function unsortable(array $columns): array
    {
        return array_map(static fn (ReportColumn $column): ReportColumn => new ReportColumn($column->name, $column->type, $column->label, $column->help, null, false), $columns);
    }

    protected static function money(mixed $value): float
    {
        return Rounding::round(is_numeric($value) ? (float) $value : 0.0, 2);
    }

    protected static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * Share in percent, null if there is nothing to compare with.
     */
    protected static function percent(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? Rounding::round($part / $whole * 100, 2) : null;
    }

    protected static function average(float $amount, int $number): ?float
    {
        return $number > 0 ? Rounding::round($amount / $number, 2) : null;
    }

    /**
     * Sum of a column over all rows.
     *
     * @param list<array<string, mixed>> $rows
     */
    protected static function sum(array $rows, string $name): float
    {
        $sum = 0.0;
        foreach ($rows as $row) {
            $value = $row[$name] ?? null;
            $sum += is_numeric($value) ? (float) $value : 0.0;
        }

        return $sum;
    }

    /**
     * @template T of array<string, mixed>
     *
     * @param list<T> $rows
     *
     * @return list<T>
     */
    protected static function largestFirst(array $rows, string $name): array
    {
        usort($rows, static fn (array $a, array $b): int => ($b[$name] ?? null) <=> ($a[$name] ?? null));

        return $rows;
    }

    /**
     * Whether one of the texts contains what was searched for; for reports that read all rows.
     *
     * @param list<string> $texts
     */
    protected static function matches(ReportQuery $query, array $texts): bool
    {
        return $query->search === null || mb_stripos(implode("\n", $texts), $query->search) !== false;
    }

    /**
     * Name of a row whose record no longer exists or was never given.
     */
    protected static function named(mixed $name, string $language, string $missing = 'none'): string
    {
        $name = \is_scalar($name) ? trim((string) $name) : '';

        return $name === '' ? self::text($language, $missing) : $name;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<int|string, array<string, mixed>>
     */
    protected static function by(string $name, array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $key = $row[$name] ?? null;
            $result[\is_scalar($key) ? (string) $key : ''] = $row;
        }

        return $result;
    }
}
