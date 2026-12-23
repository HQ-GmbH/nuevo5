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
 * Variants in abandoned carts, the largest quantity first. Shown on the page of cancelled orders, not in the catalogue.
 */
final class BasketArticlesReport extends BasketReport
{
    public function name(): string
    {
        return 'basket-articles';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'basket-articles'),
            self::text($language, 'basket-articles.hint'),
            'visitors',
            shops: false,
            amounts: true,
            listed: false,
            note: self::text($language, 'basket-articles.note'),
            searchable: true,
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $builder = $this->baskets($query)
            ->select(
                'basket.ordernumber',
                // The name of today; articles that no longer exist keep the one from the cart
                'COALESCE(MAX(articles.name), MAX(basket.articlename)) AS name',
                'MAX(articles.id) AS articleId',
                'COUNT(DISTINCT basket.sessionID) AS baskets',
                'SUM(basket.quantity) AS quantity',
                'SUM(' . self::value($query) . ') AS amount'
            )
            ->leftJoin('basket', 's_articles', 'articles', 'articles.id = basket.articleID')
            ->groupBy('basket.ordernumber');
        if ($query->search !== null) {
            $builder->andWhere('basket.ordernumber LIKE :search OR articles.name LIKE :search OR (articles.id IS NULL AND basket.articlename LIKE :search)')
                ->setParameter('search', '%' . addcslashes($query->search, '%_\\') . '%');
        }
        $sortable = ['ordernumber' => 'ordernumber', 'name' => 'name', 'baskets' => 'baskets', 'quantity' => 'quantity', 'amount' => 'amount'];
        $page = $this->source->page('Nuevo5_CancelledOrders_BasketArticles', $builder, $query, $sortable, ['-quantity', 'ordernumber'], ['quantity', 'amount']);

        $extra = AnalyticsSource::extraColumns($page['rows'][0] ?? [], ['articleId', ...array_values($sortable)]);
        $rows = [];
        foreach ($page['rows'] as $source) {
            $rows[] = [
                'name' => self::named($source['name'], $query->language),
                'articleId' => $source['articleId'] === null ? null : self::int($source['articleId']),
                'ordernumber' => (string) $source['ordernumber'],
                'baskets' => self::int($source['baskets']),
                'quantity' => self::int($source['quantity']),
                'amount' => self::money($source['amount']),
            ] + AnalyticsSource::extraValues($source, $extra);
        }

        $quantity = self::column($query, 'quantity', 'integer', 'basketQuantity');

        return ReportResult::page(
            [
                self::column($query, 'name', 'text', 'article', 'articleId'),
                self::column($query, 'ordernumber', 'text', 'ordernumber'),
                self::column($query, 'baskets', 'integer', 'baskets'),
                $quantity,
                self::amountColumn($query, 'amount', 'basketAmount', 'basketAmount.help'),
                ...self::unsortable($extra),
            ],
            $rows,
            $page['total'],
            ['quantity' => (int) $page['sums']['quantity'], 'amount' => self::money($page['sums']['amount'])],
            self::topChart($query, 'name', $quantity)
        );
    }
}
