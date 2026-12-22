<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Search terms of the visitors (table s_plugin_hq_enterprise_search_statistics, statistics of the Ext JS module)
 * as a list of the list schema (C2b), one row per shop and term: sorting only by the columns declared here, filter by shop with
 * filter[shopId]=1 or filter[shopId][in]=1,2.
 *
 * Search terms are entered by visitors: the new backend shows them as text only.
 */
final class StatisticsController
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('searchTerm', 'stats.searchTerm', searchable: true, operators: ['eq', 'contains']),
            new ListColumn('shopId', 'stats.shopId', ListColumn::TYPE_INTEGER, operators: ['eq', 'in']),
            new ListColumn('shopName', 'shop.name', filterable: false),
            new ListColumn('firstSearchDate', 'stats.firstSearchDate', ListColumn::TYPE_DATETIME),
            new ListColumn('lastSearchDate', 'stats.lastSearchDate', ListColumn::TYPE_DATETIME),
            new ListColumn('searchesCount', 'stats.searchesCount', ListColumn::TYPE_INTEGER),
            new ListColumn('resultsCount', 'stats.resultsCount', ListColumn::TYPE_INTEGER),
            new ListColumn('noResults', '(stats.resultsCount = 0)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('minScore', 'stats.minScore', ListColumn::TYPE_INTEGER, filterable: false),
            new ListColumn('avgScore', 'stats.avgScore', ListColumn::TYPE_INTEGER, filterable: false),
            new ListColumn('maxScore', 'stats.maxScore', ListColumn::TYPE_INTEGER, filterable: false),
            new ListColumn('suggestions', 'stats.suggestions', ListColumn::TYPE_INTEGER),
        ], '-searchesCount', 'stats.id');
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/statistics/schema', methods: ['GET'], name: 'plugin.hq_enterprise_search.statistics_schema', acl: 'hq_enterprise_search:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/statistics', methods: ['GET'], name: 'plugin.hq_enterprise_search.statistics', acl: 'hq_enterprise_search:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('suchbegriffe', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'stats.id',
                'stats.searchTerm',
                'stats.shopId',
                'shop.name AS shopName',
                'stats.firstSearchDate',
                'stats.lastSearchDate',
                'stats.searchesCount',
                'stats.resultsCount',
                'stats.minScore',
                'stats.avgScore',
                'stats.maxScore',
                'stats.suggestions'
            )
            ->from('s_plugin_hq_enterprise_search_statistics', 'stats')
            ->leftJoin('stats', 's_core_shops', 'shop', 'shop.id = stats.shopId');
        $total = $definition->apply($builder, $query);

        $data = [];
        $rows = $builder->executeQuery()->fetchAllAssociative();
        foreach ($rows as $row) {
            $data[] = [
                'id' => (int) $row['id'],
                'searchTerm' => (string) $row['searchTerm'],
                'shopId' => (int) $row['shopId'],
                'shopName' => $row['shopName'] !== null ? (string) $row['shopName'] : null,
                'firstSearchDate' => self::date($row['firstSearchDate']),
                'lastSearchDate' => self::date($row['lastSearchDate']),
                'searchesCount' => (int) $row['searchesCount'],
                'resultsCount' => (int) $row['resultsCount'],
                'minScore' => \Nuevo5\Math\Rounding::round((float) $row['minScore'], 4),
                'avgScore' => \Nuevo5\Math\Rounding::round((float) $row['avgScore'], 4),
                'maxScore' => \Nuevo5\Math\Rounding::round((float) $row['maxScore'], 4),
                'suggestions' => (int) $row['suggestions'],
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    private static function date(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '' || str_starts_with($value, '0000')) {
            return null;
        }
        $date = date_create_immutable($value);

        return $date !== false ? $date->format(DATE_ATOM) : null;
    }
}
