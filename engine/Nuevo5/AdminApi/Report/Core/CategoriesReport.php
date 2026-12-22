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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Report\AnalyticsSource;
use Nuevo5\AdminApi\Report\ReportChart;
use Nuevo5\AdminApi\Report\ReportDrill;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Turnover of the articles by category, one level at a time.
 */
final class CategoriesReport extends CoreReport
{
    private const ROOT = 1;

    private const MAX_LEVELS = 50;

    public function __construct(AnalyticsSource $source, private readonly Connection $connection)
    {
        parent::__construct($source);
    }

    public function name(): string
    {
        return 'categories';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'categories'),
            self::text($language, 'categories.hint'),
            'products',
            20,
            amounts: true,
            note: self::text($language, 'categories.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        if ($query->parent !== null && preg_match('/^[1-9]\d{0,9}$/D', $query->parent) !== 1) {
            throw ProblemException::badRequest('"parent" must be the id of a category.');
        }
        $parent = $query->parent === null ? self::ROOT : (int) $query->parent;
        $path = $this->path($parent, $query->parent !== null);

        // An article is in the table once for each subcategory it is assigned to: counted once for each category
        $builder = $this->source->orders($query)
            ->select(
                'MAX(categories.description) AS name',
                'categories.id AS node',
                'COUNT(DISTINCT orders.id) AS orderCount',
                'SUM(' . AnalyticsSource::positionAmount($query) . ') AS turnover',
                'EXISTS (SELECT 1 FROM s_categories children WHERE children.parent = categories.id AND children.active = 1) AS hasChildren'
            )
            ->innerJoin('orders', 's_order_details', 'details', 'orders.id = details.orderID AND details.modus = 0')
            ->innerJoin('details', 's_articles', 'articles', 'details.articleID = articles.id')
            ->innerJoin(
                'articles',
                '(SELECT DISTINCT assigned.articleID, assigned.categoryID FROM s_articles_categories_ro assigned INNER JOIN s_categories level ON level.id = assigned.categoryID WHERE level.parent = :parent)',
                'articleCategories',
                'articles.id = articleCategories.articleID'
            )
            ->innerJoin('articleCategories', 's_categories', 'categories', 'articleCategories.categoryID = categories.id')
            ->andWhere('categories.active = 1')
            ->setParameter('parent', $parent)
            ->groupBy('categories.id');
        $data = $this->source->rows('Shopware_Analytics_ProductAmountPerCategory', $builder);

        $extra = AnalyticsSource::extraColumns($data[0] ?? [], ['name', 'node', 'orderCount', 'turnover', 'hasChildren']);
        $rows = [];
        foreach ($data as $source) {
            $rows[] = [
                'name' => self::named($source['name'], $query->language),
                'categoryId' => self::int($source['node']),
                'hasChildren' => (bool) $source['hasChildren'],
                'orderCount' => self::int($source['orderCount']),
                'turnover' => self::money($source['turnover']),
            ] + AnalyticsSource::extraValues($source, $extra);
        }
        usort($rows, static fn (array $a, array $b): int => $b['turnover'] <=> $a['turnover']);

        $orderCount = self::column($query, 'orderCount', 'integer', 'orders');
        $turnover = self::amountColumn($query, 'turnover', 'positionTurnover', 'positionTurnover.help');

        return ReportResult::all(
            [self::column($query, 'name', 'text', 'categories.column'), $orderCount, $turnover, ...$extra],
            $rows,
            [],
            new ReportChart(ReportChart::SHARES, 'name', [
                ['label' => $turnover->label, 'columns' => ['turnover']],
                ['label' => $orderCount->label, 'columns' => ['orderCount']],
            ]),
            [new ReportDrill('categories', self::text($query->language, 'categories.drill'), 'categoryId', 'hasChildren')],
            $path
        );
    }

    /**
     * The category and those above it, without the root.
     *
     * @return list<array{parent: string, label: string}>
     */
    private function path(int $id, bool $mustExist): array
    {
        $path = [];
        for ($level = 0; $id > self::ROOT && $level < self::MAX_LEVELS; ++$level) {
            $category = $this->connection->fetchAssociative('SELECT parent, description FROM s_categories WHERE id = ?', [$id]);
            if ($category === false) {
                if ($mustExist && $path === []) {
                    throw ProblemException::notFound('The category does not exist.');
                }
                break;
            }
            array_unshift($path, ['parent' => (string) $id, 'label' => (string) $category['description']]);
            $id = (int) $category['parent'];
        }

        return $path;
    }
}
