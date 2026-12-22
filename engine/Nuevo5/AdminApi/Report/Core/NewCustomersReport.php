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
use Nuevo5\AdminApi\Report\ReportColumn;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Orders of new and of regular customers for each day.
 */
final class NewCustomersReport extends CoreReport
{
    private const COUNTS = [
        'orderCount' => 'orders',
        'newCustomersOrders' => 'newCustomersOrders',
        'oldCustomersOrders' => 'oldCustomersOrders',
        'registration' => 'newCustomers',
        'female' => 'ordersFemale',
        'male' => 'ordersMale',
        'otherSalutation' => 'ordersOther',
    ];

    /**
     * Shares of all orders of the day: name of the column => its number, text
     */
    private const SHARES = [
        'newShare' => ['newCustomersOrders', 'shareNew'],
        'oldShare' => ['oldCustomersOrders', 'shareOld'],
        'femaleShare' => ['female', 'shareFemale'],
        'maleShare' => ['male', 'shareMale'],
    ];

    public function name(): string
    {
        return 'new-customers';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'new-customers'),
            self::text($language, 'new-customers.hint'),
            'customers',
            20,
            maxDays: ReportInfo::MAX_DAYS_DAILY,
            note: self::text($language, 'new-customers.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $new = 'users.firstlogin = DATE(orders.ordertime)';
        $builder = $this->source->orders($query)
            ->select(
                'DATE(orders.ordertime) AS orderTime',
                'COUNT(orders.id) AS orderCount',
                'SUM(CASE WHEN ' . $new . ' THEN 1 ELSE 0 END) AS newCustomersOrders',
                'SUM(CASE WHEN ' . $new . ' THEN 0 ELSE 1 END) AS oldCustomersOrders',
                'COUNT(DISTINCT CASE WHEN ' . $new . ' THEN orders.userID END) AS registration',
                "SUM(CASE WHEN billing.salutation IN ('ms', 'mrs') THEN 1 ELSE 0 END) AS female",
                "SUM(CASE WHEN billing.salutation = 'mr' THEN 1 ELSE 0 END) AS male",
                "SUM(CASE WHEN billing.salutation IN ('ms', 'mrs', 'mr') THEN 0 ELSE 1 END) AS otherSalutation"
            )
            ->leftJoin('orders', 's_user', 'users', 'orders.userID = users.id')
            ->leftJoin('users', 's_user_addresses', 'billing', 'billing.id = users.default_billing_address_id AND billing.user_id = users.id')
            ->groupBy('DATE(orders.ordertime)');
        $data = self::by('orderTime', $this->source->rows('Shopware_Analytics_OrdersOfCustomers', $builder));

        $names = array_keys(self::COUNTS);
        $extra = AnalyticsSource::extraColumns(reset($data) ?: [], ['orderTime', ...$names]);
        $rows = [];
        foreach ($query->days() as $day) {
            $row = ['date' => $day];
            foreach ($names as $name) {
                $row[$name] = self::int($data[$day][$name] ?? 0);
            }
            $rows[] = $row + self::shares($row) + AnalyticsSource::extraValues($data[$day] ?? [], $extra);
        }
        $totals = [];
        foreach ($names as $name) {
            $totals[$name] = (int) self::sum($rows, $name);
        }
        $totals += self::shares($totals);

        return ReportResult::all(
            [
                self::column($query, 'date', 'day', 'day'),
                ...array_map(static fn (string $name): ReportColumn => self::column($query, $name, 'integer', self::COUNTS[$name]), $names),
                ...array_map(static fn (string $name): ReportColumn => self::column($query, $name, 'percent', self::SHARES[$name][1]), array_keys(self::SHARES)),
                ...$extra,
            ],
            $rows,
            $totals,
            new ReportChart(ReportChart::LINES, 'date', [
                ['label' => self::text($query->language, 'orders'), 'columns' => ['newCustomersOrders', 'oldCustomersOrders']],
                ['label' => self::text($query->language, 'newCustomers'), 'columns' => ['registration']],
            ])
        );
    }

    /**
     * @param array<string, int|string> $counts
     *
     * @return array<string, float|null>
     */
    private static function shares(array $counts): array
    {
        return array_map(static fn (array $share): ?float => self::percent((int) $counts[$share[0]], (int) $counts['orderCount']), self::SHARES);
    }
}
