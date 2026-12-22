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
 * Turnover of the articles by manufacturer.
 */
final class ManufacturersReport extends CoreReport
{
    public function name(): string
    {
        return 'manufacturers';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'manufacturers'),
            self::text($language, 'manufacturers.hint'),
            'products',
            30,
            amounts: true,
            note: self::text($language, 'manufacturers.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $amount = AnalyticsSource::positionAmount($query);
        $builder = $this->source->orders($query)
            ->select('MAX(suppliers.name) AS name', 'COUNT(DISTINCT orders.id) AS orderCount', 'SUM(' . $amount . ') AS turnover')
            ->innerJoin('orders', 's_order_details', 'details', 'orders.id = details.orderID AND details.modus = 0')
            ->leftJoin('details', 's_articles', 'articles', 'details.articleID = articles.id')
            ->leftJoin('articles', 's_articles_supplier', 'suppliers', 'articles.supplierID = suppliers.id')
            ->groupBy('suppliers.id');
        AnalyticsSource::selectPerShop($builder, 'turnover', $amount, 'orders.language', $query);
        $data = $this->source->rows('Shopware_Analytics_ProductAmountPerManufacturer', $builder);

        $shopIds = array_map(strval(...), array_keys($query->comparedShops()));
        $names = array_map(static fn (string $shopId): string => 'turnover' . $shopId, ['', ...$shopIds]);
        $extra = AnalyticsSource::extraColumns($data[0] ?? [], ['name', 'orderCount', ...$names]);
        $rows = [];
        foreach ($data as $source) {
            $row = ['name' => self::named($source['name'], $query->language), 'orderCount' => self::int($source['orderCount'])];
            foreach ($names as $name) {
                $row[$name] = self::money($source[$name]);
            }
            $rows[] = $row + AnalyticsSource::extraValues($source, $extra);
        }
        usort($rows, static fn (array $a, array $b): int => $b['turnover'] <=> $a['turnover']);

        $orderCount = self::column($query, 'orderCount', 'integer', 'orders');
        $turnover = self::amountColumn($query, 'turnover', 'positionTurnover', 'positionTurnover.help');

        return ReportResult::all(
            [self::column($query, 'name', 'text', 'manufacturers.column'), $orderCount, $turnover, ...self::shopColumns($query, $turnover), ...$extra],
            $rows,
            // No sum of the orders: an order with articles of two manufacturers counts for both
            ['turnover' => self::money(array_sum(array_column($rows, 'turnover')))],
            new ReportChart(ReportChart::SHARES, 'name', [
                ['label' => $turnover->label, 'columns' => ['turnover']],
                ['label' => $orderCount->label, 'columns' => ['orderCount']],
            ])
        );
    }
}
