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
 * Payment methods of the orders that were not completed. Shown on the page of cancelled orders, not in the catalogue.
 */
final class CancelledPaymentsReport extends CoreReport
{
    public function name(): string
    {
        return 'cancelled-payment-methods';
    }

    public function rights(): array
    {
        return [['canceledorder', 'read']];
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'cancelled-payment-methods'),
            self::text($language, 'cancelled-payment-methods.hint'),
            'visitors',
            amounts: true,
            listed: false,
            note: self::text($language, 'cancelled-orders.note'),
            searchable: true,
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $cancelled = 'CASE WHEN orders.status = -1 THEN 1 ELSE 0 END';
        $amount = 'CASE WHEN orders.status = -1 THEN ' . AnalyticsSource::amount($query) . ' ELSE 0 END';
        $builder = $this->source->builder()
            ->select('payment.id AS paymentId', 'MAX(payment.description) AS name', 'SUM(' . $cancelled . ') AS cancelledOrders', 'SUM(' . $amount . ') AS amount', 'COUNT(orders.id) AS startedOrders')
            ->from('s_order', 'orders')
            ->leftJoin('orders', 's_core_paymentmeans', 'payment', 'payment.id = orders.paymentID')
            ->groupBy('payment.id');
        AnalyticsSource::shops(AnalyticsSource::period($builder, 'orders.ordertime', $query), 'orders.language', $query);
        AnalyticsSource::selectPerShop($builder, 'cancelledOrders', $cancelled, 'orders.language', $query);
        $data = $this->source->rows('Nuevo5_CancelledOrders_Payments', $builder);

        $shopIds = array_map(strval(...), array_keys($query->comparedShops()));
        $extra = AnalyticsSource::extraColumns($data[0] ?? [], ['paymentId', 'name', 'cancelledOrders', 'amount', 'startedOrders', ...array_map(static fn (string $shopId): string => 'cancelledOrders' . $shopId, $shopIds)]);
        $all = (int) self::sum($data, 'cancelledOrders');
        $rows = [];
        foreach ($data as $source) {
            $number = self::int($source['cancelledOrders']);
            $name = self::named($source['name'], $query->language);
            // Payment methods without a cancelled order are left out
            if ($number === 0 || !self::matches($query, [$name])) {
                continue;
            }
            $row = [
                'name' => $name,
                'cancelledOrders' => $number,
                'share' => self::percent($number, $all),
                'amount' => self::money($source['amount']),
                'rate' => self::percent($number, self::int($source['startedOrders'])),
            ];
            foreach ($shopIds as $shopId) {
                $row['cancelledOrders' . $shopId] = self::int($source['cancelledOrders' . $shopId] ?? 0);
            }
            $rows[] = $row + AnalyticsSource::extraValues($source, $extra);
        }
        $rows = self::largestFirst($rows, 'cancelledOrders');

        $number = self::column($query, 'cancelledOrders', 'integer', 'cancelledOrders');
        $value = self::amountColumn($query, 'amount', 'cancelledAmount', 'cancelledAmount.help');

        return ReportResult::all(
            [
                self::column($query, 'name', 'text', 'payment-methods.column'),
                $number,
                self::column($query, 'share', 'percent', 'share'),
                $value,
                self::column($query, 'rate', 'percent', 'cancelledRate'),
                ...self::shopColumns($query, $number),
                ...$extra,
            ],
            $rows,
            ['cancelledOrders' => (int) self::sum($rows, 'cancelledOrders'), 'amount' => self::money(self::sum($rows, 'amount'))],
            new ReportChart(ReportChart::SHARES, 'name', [
                ['label' => $number->label, 'columns' => ['cancelledOrders']],
                ['label' => $value->label, 'columns' => ['amount']],
            ])
        );
    }
}
