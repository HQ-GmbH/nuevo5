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
use Nuevo5\AdminApi\Report\ReportChart;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * How many visitors order and how many break off, for each day.
 */
final class ConversionReport extends CoreReport
{
    public function name(): string
    {
        return 'conversion';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'conversion.report'),
            self::text($language, 'conversion.hint'),
            'visitors',
            20,
            maxDays: ReportInfo::MAX_DAYS_DAILY,
            note: self::text($language, 'conversion.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $shopIds = ['', ...array_map(strval(...), array_keys($query->comparedShops()))];

        $visitors = $this->source->builder()
            ->select('visitor.datum AS date', 'SUM(visitor.pageimpressions) AS clicks', 'SUM(visitor.uniquevisits) AS visits')
            ->from('s_statistics_visitors', 'visitor')
            ->groupBy('visitor.datum');
        AnalyticsSource::shops(AnalyticsSource::period($visitors, 'visitor.datum', $query), 'visitor.shopID', $query);
        AnalyticsSource::selectPerShop($visitors, 'visits', 'visitor.uniquevisits', 'visitor.shopID', $query);
        $visitors = self::by('date', $this->source->rows('Shopware_Analytics_DailyShopVisitors', $visitors));

        // With the orders that were not completed (-1), which the other reports leave out
        $completed = 'CASE WHEN ' . AnalyticsSource::VALID_ORDERS . ' THEN 1 ELSE 0 END';
        $cancelled = 'CASE WHEN orders.status = -1 THEN 1 ELSE 0 END';
        $orders = $this->source->builder()
            ->select('DATE(orders.ordertime) AS orderTime', 'SUM(' . $completed . ') AS orderCount', 'SUM(' . $cancelled . ') AS cancelledOrders')
            ->from('s_order', 'orders')
            ->groupBy('DATE(orders.ordertime)');
        AnalyticsSource::shops(AnalyticsSource::period($orders, 'orders.ordertime', $query), 'orders.language', $query);
        AnalyticsSource::selectPerShop($orders, 'orderCount', $completed, 'orders.language', $query);
        AnalyticsSource::selectPerShop($orders, 'cancelledOrders', $cancelled, 'orders.language', $query);
        $orders = self::by('orderTime', $this->source->rows('Shopware_Analytics_DailyShopOrders', $orders));

        $names = static fn (string $name): array => array_map(static fn (string $shopId): string => $name . $shopId, $shopIds);
        $extra = [
            ...AnalyticsSource::extraColumns(reset($visitors) ?: [], ['date', 'clicks', ...$names('visits')]),
            ...AnalyticsSource::extraColumns(reset($orders) ?: [], ['orderTime', ...$names('orderCount'), ...$names('cancelledOrders')]),
        ];

        $rows = [];
        $totals = ['visits' => 0, 'orderCount' => 0, 'cancelledOrders' => 0];
        foreach ($query->days() as $day) {
            $visitor = $visitors[$day] ?? [];
            $order = $orders[$day] ?? [];
            $row = [
                'date' => $day,
                'visits' => self::int($visitor['visits'] ?? 0),
                'orderCount' => self::int($order['orderCount'] ?? 0),
                'cancelledOrders' => self::int($order['cancelledOrders'] ?? 0),
            ];
            foreach (array_keys($totals) as $name) {
                $totals[$name] += $row[$name];
            }
            $row += self::rates($row['visits'], $row['orderCount'], $row['cancelledOrders']);
            foreach (array_keys($query->comparedShops()) as $shopId) {
                $rates = self::rates(self::int($visitor['visits' . $shopId] ?? 0), self::int($order['orderCount' . $shopId] ?? 0), self::int($order['cancelledOrders' . $shopId] ?? 0));
                foreach ($rates as $name => $rate) {
                    $row[$name . $shopId] = $rate;
                }
            }
            $rows[] = $row + AnalyticsSource::extraValues($visitor + $order, $extra);
        }

        $orderConversion = self::column($query, 'orderConversion', 'percent', 'conversion');
        $basketConversion = self::column($query, 'basketConversion', 'percent', 'basketConversion');
        $basketVisitConversion = self::column($query, 'basketVisitConversion', 'percent', 'basketVisitConversion');
        $visits = self::column($query, 'visits', 'integer', 'visits');

        return ReportResult::all(
            [
                self::column($query, 'date', 'day', 'day'),
                $visits,
                self::column($query, 'orderCount', 'integer', 'orders'),
                self::column($query, 'cancelledOrders', 'integer', 'cancelledOrders'),
                $orderConversion,
                $basketConversion,
                $basketVisitConversion,
                ...self::shopColumns($query, $orderConversion),
                ...self::shopColumns($query, $basketConversion),
                ...self::shopColumns($query, $basketVisitConversion),
                ...$extra,
            ],
            $rows,
            $totals + self::rates($totals['visits'], $totals['orderCount'], $totals['cancelledOrders']),
            new ReportChart(ReportChart::LINES, 'date', [
                self::measure($query, $orderConversion),
                self::measure($query, $basketConversion),
                self::measure($query, $basketVisitConversion),
                ['label' => $visits->label, 'columns' => ['visits']],
            ])
        );
    }

    /**
     * @return array{orderConversion: float|null, basketConversion: float|null, basketVisitConversion: float|null}
     */
    private static function rates(int $visits, int $orders, int $cancelled): array
    {
        return [
            'orderConversion' => self::percent($orders, $visits),
            'basketConversion' => self::percent($orders, $orders + $cancelled),
            'basketVisitConversion' => self::percent($cancelled, $visits),
        ];
    }
}
