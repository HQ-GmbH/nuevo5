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
use Generator;
use Nuevo5\AdminApi\Dashboard\QueryTimeLimit;
use Nuevo5\AdminApi\Dashboard\QueryTooSlowException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Math\Rounding;

/**
 * Runs a report with a time limit, sorts and cuts its rows, and prepares chart and export.
 *
 * @phpstan-import-type Row from ReportResult
 *
 * @phpstan-type ChartMeasure array{label: string, valueType: string, series: list<array{name: string, label: string, values: list<int|float|null>}>, shares: list<array{label: string|null, value: float}>}
 */
class ReportRunner
{
    /**
     * Limit of each query. Without it a report over years could keep the database busy for minutes.
     */
    public const MILLISECONDS = 20000;

    /**
     * Rows of an export; only reports that read single pages can have more.
     */
    public const MAX_EXPORT_ROWS = 100000;

    private const SHARES = 10;

    /**
     * More lines or columns side by side can no longer be told apart; the table has all of them.
     */
    private const SERIES = 8;

    private const PERIODS = ['day', 'month', 'week'];

    private const WEEKDAYS = [
        'de' => ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'],
        'en' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
    ];

    public function __construct(private readonly QueryTimeLimit $limit)
    {
    }

    public function load(Report $report, ReportQuery $query): ReportResult
    {
        try {
            $result = $this->limit->run(self::MILLISECONDS, static fn (): ReportResult => $report->load($query));
        } catch (QueryTooSlowException $exception) {
            throw new ProblemException(503, 'Service Unavailable', 'The report took too long. A shorter period or fewer shops help.', 'about:blank', [], $exception, ['code' => 'too_slow']);
        }
        if ($query->sort !== null && !self::isSortable($result, $query->sort)) {
            throw ProblemException::badRequest(sprintf('The report cannot be sorted by "%s".', $query->sort));
        }

        return $result;
    }

    /**
     * Column the rows are sorted by, with "-" for descending; null for the order of the report. Periods start with the
     * latest one.
     */
    public static function sort(ReportResult $result, ReportQuery $query): ?string
    {
        if ($query->sort !== null) {
            return ($query->descending ? '-' : '') . $query->sort;
        }
        $first = $result->columns[0] ?? null;

        return $result->total === null && $first !== null && \in_array($first->type, self::PERIODS, true) ? '-' . $first->name : null;
    }

    /**
     * Rows of the page that was asked for.
     *
     * @return list<Row>
     */
    public static function rows(ReportResult $result, ReportQuery $query): array
    {
        return $result->total !== null ? $result->rows : \array_slice(self::sorted($result, $query), $query->offset, $query->limit);
    }

    /**
     * Values of the chart, ready to be drawn: "categories" are the rows, each measure has either "series" or "shares".
     *
     * @return array{type: string, categoryType: string, categoryLabel: string, categories: list<string|int>, measures: list<ChartMeasure>}|null
     */
    public static function chart(ReportResult $result): ?array
    {
        $chart = $result->chart;
        $columns = [];
        foreach ($result->columns as $column) {
            $columns[$column->name] = $column;
        }
        $category = $chart !== null ? $columns[$chart->category] ?? null : null;
        if ($chart === null || $category === null) {
            return null;
        }
        $shares = $chart->type === ReportChart::SHARES;
        $measures = [];
        foreach ($chart->measures as $measure) {
            $series = array_values(array_filter(array_map(static fn (string $name): ?ReportColumn => $columns[$name] ?? null, $measure['columns'])));
            if ($series === []) {
                continue;
            }
            $measures[] = [
                'label' => $measure['label'],
                'valueType' => $series[0]->type,
                'series' => $shares ? [] : array_map(static fn (ReportColumn $column): array => [
                    'name' => $column->name,
                    'label' => $column->label,
                    'values' => array_map(static fn (array $row): int|float|null => self::number($row[$column->name] ?? null), $result->rows),
                ], \array_slice($series, 0, self::SERIES)),
                'shares' => $shares ? self::shares($result, $category->name, $series[0]->name) : [],
            ];
        }

        return [
            'type' => $chart->type,
            'categoryType' => $category->type,
            'categoryLabel' => $category->label,
            'categories' => $shares ? [] : array_map(static function (array $row) use ($category): string|int {
                $value = $row[$category->name] ?? '';

                return \is_int($value) ? $value : (string) $value;
            }, $result->rows),
            'measures' => $measures,
        ];
    }

    /**
     * Header and rows of the export, for {@see \Nuevo5\AdminApi\ImportExport\TableWriter}.
     *
     * @return array{header: list<string>, rows: Generator<int, list<string|int|float|null>>}
     */
    public static function table(ReportResult $result, ReportQuery $query, string $currency): array
    {
        $header = array_map(static fn (ReportColumn $column): string => match ($column->type) {
            'money' => $column->label . ' (' . $currency . ')',
            'percent' => str_contains($column->label, '%') ? $column->label : $column->label . ' (%)',
            default => $column->label,
        }, $result->columns);
        $rows = $result->total !== null ? $result->rows : self::sorted($result, $query);

        return ['header' => $header, 'rows' => (static function () use ($rows, $result, $query): Generator {
            foreach ($rows as $row) {
                yield array_map(static fn (ReportColumn $column): string|int|float|null => self::cell($row[$column->name] ?? null, $column->type, $query->language), $result->columns);
            }
        })()];
    }

    public static function cell(string|int|float|bool|null $value, string $type, string $language): string|int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (\is_bool($value)) {
            return (int) $value;
        }

        return match ($type) {
            // The week of the year; its year can differ from that of the Monday
            'week' => (new DateTimeImmutable((string) $value))->format('o-\WW'),
            'weekday' => self::WEEKDAYS[$language === 'de' ? 'de' : 'en'][(int) $value - 1] ?? null,
            'hour' => sprintf('%02d:00', $value),
            default => $value,
        };
    }

    /**
     * @return list<Row>
     */
    private static function sorted(ReportResult $result, ReportQuery $query): array
    {
        $rows = $result->rows;
        $sort = self::sort($result, $query);
        if ($sort === null) {
            return $rows;
        }
        $name = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? -1 : 1;
        // Rows without a value come last in both directions; equal ones keep the order of the report
        usort($rows, static function (array $a, array $b) use ($name, $direction): int {
            $left = $a[$name] ?? null;
            $right = $b[$name] ?? null;
            if ($left === null || $right === null) {
                return ($left === null ? 1 : 0) <=> ($right === null ? 1 : 0);
            }

            return $direction * (\is_string($left) || \is_string($right) ? strnatcasecmp((string) $left, (string) $right) : $left <=> $right);
        });

        return $rows;
    }

    /**
     * The largest rows and the sum of the others (label null).
     *
     * @return list<array{label: string|null, value: float}>
     */
    private static function shares(ReportResult $result, string $category, string $name): array
    {
        $items = [];
        foreach ($result->rows as $row) {
            $value = (float) self::number($row[$name] ?? null);
            if ($value > 0) {
                $items[] = ['label' => (string) ($row[$category] ?? ''), 'value' => $value];
            }
        }
        usort($items, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);
        $all = $result->total === null ? array_sum(array_column($items, 'value')) : (float) ($result->totals[$name] ?? 0);
        $items = \array_slice($items, 0, self::SHARES);
        $rest = Rounding::round($all - array_sum(array_column($items, 'value')), 2);
        if ($rest > 0) {
            $items[] = ['label' => null, 'value' => $rest];
        }

        return $items;
    }

    private static function number(string|int|float|bool|null $value): int|float|null
    {
        return \is_int($value) || \is_float($value) ? $value : null;
    }

    private static function isSortable(ReportResult $result, string $name): bool
    {
        foreach ($result->columns as $column) {
            if ($column->name === $name) {
                return $column->sortable;
            }
        }

        return false;
    }
}
