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
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Sold articles, the most often sold first.
 */
final class ProductsSoldReport extends CoreReport
{
    public function name(): string
    {
        return 'products-sold';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'products-sold'),
            self::text($language, 'products-sold.hint'),
            'products',
            10,
            amounts: true,
            note: self::text($language, 'products-sold.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $builder = $this->source->orders($query)
            ->select(
                'COALESCE(articles.id, 0) AS articleId',
                'MAX(articles.name) AS name',
                'MAX(mainVariant.ordernumber) AS ordernumber',
                'SUM(details.quantity) AS sales',
                'SUM(' . AnalyticsSource::positionAmount($query) . ') AS turnover'
            )
            ->innerJoin('orders', 's_order_details', 'details', 'orders.id = details.orderID AND details.modus = 0')
            ->leftJoin('details', 's_articles', 'articles', 'articles.id = details.articleID')
            ->leftJoin('articles', 's_articles_details', 'mainVariant', 'mainVariant.id = articles.main_detail_id')
            ->groupBy('articles.id');
        $sortable = ['name' => 'name', 'ordernumber' => 'ordernumber', 'sales' => 'sales', 'turnover' => 'turnover'];
        $page = $this->source->page('Shopware_Analytics_ProductSales', $builder, $query, $sortable, ['-sales', 'articleId'], ['sales', 'turnover']);

        $extra = AnalyticsSource::extraColumns($page['rows'][0] ?? [], ['articleId', ...array_values($sortable)]);
        $rows = [];
        foreach ($page['rows'] as $source) {
            $articleId = self::int($source['articleId']);
            $rows[] = [
                'name' => self::named($source['name'], $query->language, $articleId === 0 ? 'deletedArticles' : 'none'),
                'articleId' => $articleId === 0 ? null : $articleId,
                'ordernumber' => $source['ordernumber'] === null ? null : (string) $source['ordernumber'],
                'sales' => self::int($source['sales']),
                'turnover' => self::money($source['turnover']),
            ] + AnalyticsSource::extraValues($source, $extra);
        }
        $sales = self::column($query, 'sales', 'integer', 'sales');

        return ReportResult::page(
            [
                self::column($query, 'name', 'text', 'article', 'articleId'),
                self::column($query, 'ordernumber', 'text', 'ordernumber'),
                $sales,
                self::amountColumn($query, 'turnover', 'positionTurnover', 'positionTurnover.help'),
                ...self::unsortable($extra),
            ],
            $rows,
            $page['total'],
            ['sales' => (int) $page['sums']['sales'], 'turnover' => self::money($page['sums']['turnover'])],
            self::topChart($query, 'name', $sales)
        );
    }
}
