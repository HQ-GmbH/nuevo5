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
 * Turnover by the website the customer came from.
 */
final class ReferrerTurnoverReport extends CoreReport
{
    private const SUMS = ['orderCount', 'turnover', 'newCustomers', 'turnoverNewCustomer', 'regularCustomers', 'turnoverRegularCustomer'];

    public function __construct(AnalyticsSource $source, private readonly ReferrerHosts $hosts)
    {
        parent::__construct($source);
    }

    public function name(): string
    {
        return 'referrer-turnover';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'referrer-turnover'),
            self::text($language, 'referrer-turnover.hint'),
            'turnover',
            90,
            amounts: true,
            note: self::text($language, 'referrer-turnover.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $amount = AnalyticsSource::amount($query);
        $new = 'users.firstlogin = DATE(orders.ordertime)';
        $host = ReferrerHosts::expression('orders.referer');
        $builder = $this->source->orders($query)
            ->select(
                $host . ' AS referrer',
                'COUNT(orders.id) AS orderCount',
                'SUM(' . $amount . ') AS turnover',
                'SUM(CASE WHEN ' . $new . ' THEN 1 ELSE 0 END) AS newCustomers',
                'SUM(CASE WHEN ' . $new . ' THEN ' . $amount . ' ELSE 0 END) AS turnoverNewCustomer',
                'SUM(CASE WHEN ' . $new . ' THEN 0 ELSE 1 END) AS regularCustomers',
                'SUM(CASE WHEN ' . $new . ' THEN 0 ELSE ' . $amount . ' END) AS turnoverRegularCustomer'
            )
            ->leftJoin('orders', 's_user', 'users', 'orders.userID = users.id')
            ->andWhere("orders.referer LIKE 'http%//%'")
            ->groupBy($host);
        $data = $this->source->rows('Shopware_Analytics_ReferrerRevenue', $builder);

        $extra = AnalyticsSource::extraColumns($data[0] ?? [], ['referrer', ...self::SUMS]);
        $own = $this->hosts->own();
        $sums = [];
        foreach ($data as $source) {
            $name = ReferrerHosts::name((string) $source['referrer']);
            if ($name === null || isset($own[$name])) {
                continue;
            }
            $sums[$name] ??= array_fill_keys(self::SUMS, 0.0) + ['extra' => AnalyticsSource::extraValues($source, $extra)];
            foreach (self::SUMS as $column) {
                $sums[$name][$column] += (float) $source[$column];
            }
        }

        $rows = [];
        foreach ($sums as $name => $sum) {
            $rows[] = ['referrer' => (string) $name] + self::figures($sum) + $sum['extra'];
        }
        usort($rows, static fn (array $a, array $b): int => $b['turnover'] <=> $a['turnover']);
        $total = [];
        foreach (self::SUMS as $column) {
            $total[$column] = (float) array_sum(array_column($sums, $column));
        }

        $orderCount = self::column($query, 'orderCount', 'integer', 'orders');
        $turnover = self::amountColumn($query, 'turnover', 'turnover');

        return ReportResult::all(
            [
                self::column($query, 'referrer', 'text', 'referrer'),
                $orderCount,
                $turnover,
                self::amountColumn($query, 'average', 'average', 'average.help'),
                self::column($query, 'newCustomers', 'integer', 'newCustomersOrders'),
                self::amountColumn($query, 'turnoverNewCustomer', 'turnoverNew'),
                self::amountColumn($query, 'averageNewCustomer', 'averageNew', 'average.help'),
                self::column($query, 'regularCustomers', 'integer', 'oldCustomersOrders'),
                self::amountColumn($query, 'turnoverRegularCustomer', 'turnoverOld'),
                self::amountColumn($query, 'averageRegularCustomer', 'averageOld', 'average.help'),
                ...$extra,
            ],
            $rows,
            self::figures($total),
            new ReportChart(ReportChart::SHARES, 'referrer', [
                ['label' => $turnover->label, 'columns' => ['turnover']],
                ['label' => $orderCount->label, 'columns' => ['orderCount']],
            ])
        );
    }

    /**
     * @param array{orderCount: float, turnover: float, newCustomers: float, turnoverNewCustomer: float, regularCustomers: float, turnoverRegularCustomer: float, ...} $sum
     *
     * @return array<string, int|float|null>
     */
    private static function figures(array $sum): array
    {
        return [
            'orderCount' => (int) $sum['orderCount'],
            'turnover' => self::money($sum['turnover']),
            'average' => self::average($sum['turnover'], (int) $sum['orderCount']),
            'newCustomers' => (int) $sum['newCustomers'],
            'turnoverNewCustomer' => self::money($sum['turnoverNewCustomer']),
            'averageNewCustomer' => self::average($sum['turnoverNewCustomer'], (int) $sum['newCustomers']),
            'regularCustomers' => (int) $sum['regularCustomers'],
            'turnoverRegularCustomer' => self::money($sum['turnoverRegularCustomer']),
            'averageRegularCustomer' => self::average($sum['turnoverRegularCustomer'], (int) $sum['regularCustomers']),
        ];
    }
}
