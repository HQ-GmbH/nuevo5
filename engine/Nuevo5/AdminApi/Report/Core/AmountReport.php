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
 * Number and turnover of the orders by one characteristic: by time (month, week, weekday, hour) or by country, payment
 * method, shipping method, device and customer group. One service for each of them.
 */
final class AmountReport extends CoreReport
{
    /**
     * Name of the report => event, column to group by, column with the name, group and position in the catalogue
     */
    private const KINDS = [
        'month' => ['AmountPerMonth', "DATE_FORMAT(orders.ordertime, '%Y-%m')", null, 'turnover', 10],
        'week' => ['AmountPerWeek', 'DATE_SUB(DATE(orders.ordertime), INTERVAL WEEKDAY(orders.ordertime) DAY)', null, 'turnover', 20],
        'weekday' => ['AmountPerWeekday', 'WEEKDAY(orders.ordertime) + 1', null, 'turnover', 30],
        'hour' => ['AmountPerHour', 'HOUR(orders.ordertime)', null, 'turnover', 40],
        'countries' => ['AmountPerCountry', 'country.id', 'MAX(country.countryname)', 'turnover', 50],
        'payment-methods' => ['AmountPerPayment', 'payment.id', 'MAX(payment.description)', 'turnover', 60],
        'shipping-methods' => ['AmountPerShipping', 'dispatch.id', 'MAX(dispatch.name)', 'turnover', 70],
        'devices' => ['ProductAmountPerDevice', "COALESCE(orders.deviceType, '')", "COALESCE(MAX(orders.deviceType), '')", 'turnover', 80],
        'customer-groups' => ['CustomerGroupAmount', 'users.customergroup', 'COALESCE(MAX(customerGroups.description), users.customergroup)', 'customers', 10],
    ];

    /**
     * Type of the first column of the reports by time
     */
    private const TIMES = ['month' => 'month', 'week' => 'week', 'weekday' => 'weekday', 'hour' => 'hour'];

    private const DEVICES = ['desktop', 'tablet', 'mobile'];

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

    public function info(string $language): ReportInfo
    {
        [, , , $group, $position] = self::KINDS[$this->kind];

        return new ReportInfo(
            self::text($language, $this->kind),
            self::text($language, $this->kind . '.hint'),
            $group,
            $position,
            amounts: true,
            note: self::text($language, 'amount.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        [$event, $key, $label] = self::KINDS[$this->kind];
        $amount = AnalyticsSource::amount($query);
        $builder = $this->source->orders($query)
            ->select('COUNT(orders.id) AS orderCount', 'SUM(' . $amount . ') AS turnover', $key . ' AS groupKey')
            ->leftJoin('orders', 's_premium_dispatch', 'dispatch', 'orders.dispatchID = dispatch.id')
            ->leftJoin('orders', 's_core_paymentmeans', 'payment', 'orders.paymentID = payment.id')
            ->leftJoin('orders', 's_order_billingaddress', 'billing', 'orders.id = billing.orderID')
            ->leftJoin('billing', 's_core_countries', 'country', 'billing.countryID = country.id')
            ->groupBy($key);
        if ($label !== null) {
            $builder->addSelect($label . ' AS name');
        }
        if ($this->kind === 'customer-groups') {
            $builder->leftJoin('orders', 's_user', 'users', 'users.id = orders.userID')
                ->leftJoin('users', 's_core_customergroups', 'customerGroups', 'users.customergroup = customerGroups.groupkey');
        }
        AnalyticsSource::selectPerShop($builder, 'turnover', $amount, 'orders.language', $query);
        AnalyticsSource::selectPerShop($builder, 'orderCount', '1', 'orders.language', $query);
        $data = $this->source->rows('Shopware_Analytics_' . $event, $builder);

        $shopIds = ['', ...array_map(strval(...), array_keys($query->comparedShops()))];
        $known = ['groupKey', 'name'];
        foreach ($shopIds as $shopId) {
            array_push($known, 'turnover' . $shopId, 'orderCount' . $shopId);
        }
        $extra = AnalyticsSource::extraColumns($data[0] ?? [], $known);

        $time = self::TIMES[$this->kind] ?? null;
        // Reports by time have a row for every step, also without orders
        $found = $time !== null ? self::by('groupKey', $data) : $data;
        $rows = [];
        foreach ($time !== null ? $this->steps($query) : array_keys($data) as $step) {
            $source = $found[$step] ?? [];
            $row = ['name' => $time !== null ? $step : $this->label($source['name'] ?? null, $query->language)];
            foreach ($shopIds as $shopId) {
                $row['orderCount' . $shopId] = self::int($source['orderCount' . $shopId] ?? 0);
                $row['turnover' . $shopId] = self::money($source['turnover' . $shopId] ?? 0);
            }
            $row['average'] = self::average($row['turnover'], $row['orderCount']);
            $rows[] = $row + AnalyticsSource::extraValues($source, $extra);
        }
        if ($time === null) {
            usort($rows, static fn (array $a, array $b): int => $b['turnover'] <=> $a['turnover']);
        }

        $orderCount = self::column($query, 'orderCount', 'integer', 'orders');
        $turnover = self::amountColumn($query, 'turnover', 'turnover');
        $average = self::amountColumn($query, 'average', 'average', 'average.help');
        $totals = [
            'orderCount' => (int) array_sum(array_column($rows, 'orderCount')),
            'turnover' => self::money(array_sum(array_column($rows, 'turnover'))),
        ];
        $totals['average'] = self::average($totals['turnover'], $totals['orderCount']);

        return ReportResult::all(
            [
                self::column($query, 'name', $time ?? 'text', $this->kind . '.column'),
                $orderCount,
                $turnover,
                $average,
                ...self::shopColumns($query, $orderCount),
                ...self::shopColumns($query, $turnover),
                ...$extra,
            ],
            $rows,
            $totals,
            $time !== null
                ? new ReportChart($time === 'week' ? ReportChart::LINES : ReportChart::COLUMNS, 'name', [
                    self::measure($query, $turnover),
                    self::measure($query, $orderCount),
                    ['label' => $average->label, 'columns' => ['average']],
                ])
                : new ReportChart(ReportChart::SHARES, 'name', [
                    ['label' => $turnover->label, 'columns' => ['turnover']],
                    ['label' => $orderCount->label, 'columns' => ['orderCount']],
                ])
        );
    }

    /**
     * @return list<int|string>
     */
    private function steps(ReportQuery $query): array
    {
        return match ($this->kind) {
            'month' => $query->months(),
            'week' => $query->weeks(),
            'weekday' => range(1, 7),
            default => range(0, 23),
        };
    }

    private function label(mixed $name, string $language): string
    {
        return $this->kind === 'devices' && \in_array($name, self::DEVICES, true) ? self::text($language, $name) : self::named($name, $language);
    }
}
