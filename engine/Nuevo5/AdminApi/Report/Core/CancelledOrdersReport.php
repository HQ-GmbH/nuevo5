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

use InvalidArgumentException;
use Nuevo5\AdminApi\Report\AnalyticsSource;
use Nuevo5\AdminApi\Report\ReportChart;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Number and value of the orders that were not completed, for each day or month. Shown on the page of cancelled orders,
 * not in the catalogue. One service for each step.
 */
final class CancelledOrdersReport extends CoreReport
{
    /**
     * Name of the report => type of the first column, column to group by
     */
    private const KINDS = [
        'cancelled-orders-daily' => ['day', 'DATE(orders.ordertime)'],
        'cancelled-orders-monthly' => ['month', "DATE_FORMAT(orders.ordertime, '%Y-%m')"],
    ];

    /**
     * @param key-of<self::KINDS> $kind
     */
    public function __construct(AnalyticsSource $source, private readonly string $kind)
    {
        if (!isset(self::KINDS[$kind])) {
            throw new InvalidArgumentException(sprintf('Unknown report "%s".', $kind));
        }
        parent::__construct($source);
    }

    public function name(): string
    {
        return $this->kind;
    }

    public function rights(): array
    {
        return [['canceledorder', 'read']];
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'cancelled-orders'),
            self::text($language, 'cancelled-orders.hint'),
            'visitors',
            amounts: true,
            maxDays: self::KINDS[$this->kind][0] === 'day' ? ReportInfo::MAX_DAYS_DAILY : ReportInfo::MAX_DAYS,
            listed: false,
            note: self::text($language, 'cancelled-orders.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        [$type, $key] = self::KINDS[$this->kind];
        $cancelled = 'CASE WHEN orders.status = -1 THEN 1 ELSE 0 END';
        $amount = 'CASE WHEN orders.status = -1 THEN ' . AnalyticsSource::amount($query) . ' ELSE 0 END';
        $builder = $this->source->builder()
            ->select($key . ' AS groupKey', 'SUM(' . $cancelled . ') AS cancelledOrders', 'SUM(' . $amount . ') AS amount', 'COUNT(orders.id) AS startedOrders')
            ->from('s_order', 'orders')
            ->groupBy($key);
        AnalyticsSource::shops(AnalyticsSource::period($builder, 'orders.ordertime', $query), 'orders.language', $query);
        AnalyticsSource::selectPerShop($builder, 'cancelledOrders', $cancelled, 'orders.language', $query);
        AnalyticsSource::selectPerShop($builder, 'amount', $amount, 'orders.language', $query);
        $data = self::by('groupKey', $this->source->rows('Nuevo5_CancelledOrders_Orders', $builder));

        $shopIds = ['', ...array_map(strval(...), array_keys($query->comparedShops()))];
        $known = ['groupKey', 'startedOrders'];
        foreach ($shopIds as $shopId) {
            array_push($known, 'cancelledOrders' . $shopId, 'amount' . $shopId);
        }
        $extra = AnalyticsSource::extraColumns(reset($data) ?: [], $known);
        $rows = [];
        foreach ($type === 'day' ? $query->days() : $query->months() as $step) {
            $source = $data[$step] ?? [];
            $orders = self::int($source['cancelledOrders'] ?? 0);
            $row = [
                'name' => $step,
                'average' => self::average(self::money($source['amount'] ?? 0), $orders),
                'share' => self::percent($orders, self::int($source['startedOrders'] ?? 0)),
            ];
            foreach ($shopIds as $shopId) {
                $row['cancelledOrders' . $shopId] = self::int($source['cancelledOrders' . $shopId] ?? 0);
                $row['amount' . $shopId] = self::money($source['amount' . $shopId] ?? 0);
            }
            $rows[] = $row + AnalyticsSource::extraValues($source, $extra);
        }

        $number = self::column($query, 'cancelledOrders', 'integer', 'cancelledOrders');
        $value = self::amountColumn($query, 'amount', 'cancelledAmount', 'cancelledAmount.help');
        $average = self::amountColumn($query, 'average', 'cancelledAverage', 'cancelledAverage.help');
        $share = self::column($query, 'share', 'percent', 'cancelledShare');
        $totals = ['cancelledOrders' => (int) self::sum($rows, 'cancelledOrders'), 'amount' => self::money(self::sum($rows, 'amount'))];
        $totals['average'] = self::average($totals['amount'], $totals['cancelledOrders']);
        $totals['share'] = self::percent($totals['cancelledOrders'], (int) self::sum(array_values($data), 'startedOrders'));

        return ReportResult::all(
            [
                self::column($query, 'name', $type, $type === 'day' ? 'day' : 'month.column'),
                $number,
                $value,
                $average,
                $share,
                ...self::shopColumns($query, $number),
                ...self::shopColumns($query, $value),
                ...$extra,
            ],
            $rows,
            $totals,
            new ReportChart($type === 'day' ? ReportChart::LINES : ReportChart::COLUMNS, 'name', [
                self::measure($query, $number),
                self::measure($query, $value),
                ['label' => $average->label, 'columns' => ['average']],
                ['label' => $share->label, 'columns' => ['share']],
            ])
        );
    }
}
