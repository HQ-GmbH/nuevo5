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
 * Turnover, orders, visitors and new customers of each day: the page "Übersicht". Replaces the classic module "overview"
 * and the quick overview of "analytics".
 */
final class DailyReport extends CoreReport
{
    public const NAME = 'daily';

    public function name(): string
    {
        return self::NAME;
    }

    public function rights(): array
    {
        return [['overview', 'read'], ['analytics', 'read']];
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'daily'),
            self::text($language, 'daily.hint'),
            'overview',
            10,
            amounts: true,
            maxDays: ReportInfo::MAX_DAYS_DAILY,
            note: self::text($language, 'daily.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $orders = $this->source->orders($query)
            ->select('DATE(orders.ordertime) AS orderTime', 'COUNT(orders.id) AS orderCount', 'SUM(' . AnalyticsSource::amount($query) . ') AS turnover')
            ->groupBy('DATE(orders.ordertime)');
        AnalyticsSource::selectPerShop($orders, 'turnover', AnalyticsSource::amount($query), 'orders.language', $query);
        $orders = self::by('orderTime', $this->source->rows('Shopware_Analytics_ShopStatisticTurnover', $orders));

        $visitors = $this->source->builder()
            ->select('visitor.datum AS date', 'SUM(visitor.pageimpressions) AS clicks', 'SUM(visitor.uniquevisits) AS visits')
            ->from('s_statistics_visitors', 'visitor')
            ->groupBy('visitor.datum');
        AnalyticsSource::shops(AnalyticsSource::period($visitors, 'visitor.datum', $query), 'visitor.shopID', $query);
        $visitors = self::by('date', $this->source->rows('Shopware_Analytics_DailyVisitors', $visitors));

        // Orders of the day of the registration; COUNT(DISTINCT …), as a customer can order several times on that day
        $customers = $this->source->builder()
            ->select('users.firstlogin AS firstLogin', 'COUNT(DISTINCT users.id) AS registrations', 'COUNT(DISTINCT orders.userID) AS customers')
            ->from('s_user', 'users')
            ->leftJoin(
                'users',
                's_order',
                'orders',
                'orders.userID = users.id AND orders.ordertime >= users.firstlogin AND orders.ordertime < users.firstlogin + INTERVAL 1 DAY AND ' . AnalyticsSource::VALID_ORDERS
            )
            ->groupBy('users.firstlogin');
        AnalyticsSource::shops(AnalyticsSource::period($customers, 'users.firstlogin', $query), 'users.language', $query);
        $customers = self::by('firstLogin', $this->source->rows('Shopware_Analytics_DailyRegistrations', $customers));

        $turnover = self::amountColumn($query, 'turnover', 'turnover');
        $orderCount = self::column($query, 'orderCount', 'integer', 'orders');
        $visits = self::column($query, 'visits', 'integer', 'visits');
        $newCustomers = self::column($query, 'customers', 'integer', 'newCustomers');
        $conversion = self::column($query, 'conversion', 'percent', 'conversion');
        $average = self::amountColumn($query, 'average', 'average', 'average.help');
        $extra = [
            ...AnalyticsSource::extraColumns(reset($orders) ?: [], ['orderTime', 'orderCount', ...array_map(static fn (string $shop): string => 'turnover' . $shop, ['', ...array_map(strval(...), array_keys($query->comparedShops()))])]),
            ...AnalyticsSource::extraColumns(reset($visitors) ?: [], ['date', 'clicks', 'visits']),
            ...AnalyticsSource::extraColumns(reset($customers) ?: [], ['firstLogin', 'registrations', 'customers']),
        ];

        $rows = [];
        foreach ($query->days() as $day) {
            $order = $orders[$day] ?? [];
            $visitor = $visitors[$day] ?? [];
            $customer = $customers[$day] ?? [];
            $row = [
                'date' => $day,
                'turnover' => self::money($order['turnover'] ?? 0),
                'orderCount' => self::int($order['orderCount'] ?? 0),
                'visits' => self::int($visitor['visits'] ?? 0),
                'customers' => self::int($customer['customers'] ?? 0),
                'registrations' => self::int($customer['registrations'] ?? 0),
                'clicks' => self::int($visitor['clicks'] ?? 0),
            ];
            $row += self::ratios($row['turnover'], $row['orderCount'], $row['visits']);
            foreach (array_keys($query->comparedShops()) as $shopId) {
                $row['turnover' . $shopId] = self::money($order['turnover' . $shopId] ?? 0);
            }
            $rows[] = $row + AnalyticsSource::extraValues($order + $visitor + $customer, $extra);
        }

        $totals = ['turnover' => self::money(self::sum($rows, 'turnover'))];
        foreach (['orderCount', 'visits', 'customers', 'registrations', 'clicks'] as $name) {
            $totals[$name] = (int) self::sum($rows, $name);
        }
        $totals += self::ratios($totals['turnover'], $totals['orderCount'], $totals['visits']);

        return ReportResult::all(
            [
                self::column($query, 'date', 'day', 'day'),
                $turnover,
                $orderCount,
                $visits,
                $newCustomers,
                self::column($query, 'registrations', 'integer', 'registrations'),
                self::column($query, 'clicks', 'integer', 'impressions'),
                $conversion,
                $average,
                self::column($query, 'visitsPerOrder', 'decimal', 'visitsPerOrder'),
                ...self::shopColumns($query, $turnover),
                ...$extra,
            ],
            $rows,
            $totals,
            new ReportChart(ReportChart::LINES, 'date', [
                self::measure($query, $turnover),
                ['label' => $orderCount->label, 'columns' => ['orderCount']],
                ['label' => $visits->label, 'columns' => ['visits']],
                ['label' => $newCustomers->label, 'columns' => ['customers']],
                ['label' => $conversion->label, 'columns' => ['conversion']],
                ['label' => $average->label, 'columns' => ['average']],
            ])
        );
    }

    /**
     * @return array{conversion: float|null, average: float|null, visitsPerOrder: float|null}
     */
    private static function ratios(float $turnover, int $orders, int $visits): array
    {
        return [
            'conversion' => self::percent($orders, $visits),
            'average' => self::average($turnover, $orders),
            'visitsPerOrder' => self::average($visits, $orders),
        ];
    }
}
