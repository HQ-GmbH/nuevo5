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
use Nuevo5\AdminApi\Report\ReportColumn;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * How often the pages of the articles were opened, by device.
 */
final class ProductViewsReport extends CoreReport
{
    private const DEVICES = ['desktop', 'tablet', 'mobile'];

    public function name(): string
    {
        return 'product-views';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(self::text($language, 'product-views'), self::text($language, 'product-views.hint'), 'products', 40, note: self::text($language, 'product-views.note'));
    }

    public function load(ReportQuery $query): ReportResult
    {
        $impressions = 'articleImpression.impressions';
        $builder = $this->source->builder()
            ->select('articleImpression.articleId', 'MAX(article.name) AS articleName', 'SUM(' . $impressions . ') AS totalImpressions')
            ->from('s_statistics_article_impression', 'articleImpression')
            ->leftJoin('articleImpression', 's_articles', 'article', 'articleImpression.articleId = article.id')
            ->groupBy('articleImpression.articleId');
        $names = ['totalImpressions'];
        foreach (self::DEVICES as $device) {
            $builder->addSelect(sprintf("SUM(CASE WHEN articleImpression.deviceType = '%s' THEN %s ELSE 0 END) AS %1\$sImpressions", $device, $impressions));
            $names[] = $device . 'Impressions';
        }
        AnalyticsSource::shops(AnalyticsSource::period($builder, 'articleImpression.date', $query), 'articleImpression.shopId', $query);
        AnalyticsSource::selectPerShop($builder, 'totalImpressions', $impressions, 'articleImpression.shopId', $query);
        foreach (array_keys($query->comparedShops()) as $shopId) {
            $names[] = 'totalImpressions' . $shopId;
        }
        $page = $this->source->page(
            'Shopware_Analytics_ProductImpressions',
            $builder,
            $query,
            ['articleName' => 'articleName'] + array_combine($names, $names),
            ['-totalImpressions', 'articleId'],
            $names
        );

        $extra = AnalyticsSource::extraColumns($page['rows'][0] ?? [], ['articleId', 'articleName', ...$names]);
        $rows = [];
        foreach ($page['rows'] as $source) {
            $row = [
                'articleName' => self::named($source['articleName'], $query->language, 'deletedArticle'),
                'articleId' => $source['articleName'] === null ? null : self::int($source['articleId']),
            ];
            foreach ($names as $name) {
                $row[$name] = self::int($source[$name]);
            }
            $rows[] = $row + AnalyticsSource::extraValues($source, $extra);
        }
        $total = self::column($query, 'totalImpressions', 'integer', 'productViews');

        return ReportResult::page(
            [
                self::column($query, 'articleName', 'text', 'article', 'articleId'),
                $total,
                ...array_map(static fn (string $device): ReportColumn => self::column($query, $device . 'Impressions', 'integer', $device), self::DEVICES),
                ...self::shopColumns($query, $total),
                ...self::unsortable($extra),
            ],
            $rows,
            $page['total'],
            array_map(intval(...), $page['sums']),
            self::topChart($query, 'articleName', $total)
        );
    }
}
