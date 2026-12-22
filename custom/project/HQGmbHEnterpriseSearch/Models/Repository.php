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
 *
 * Parts of this file are derived from Shopware 5
 * (engine/Shopware/Models/Analytics/Repository.php, v5.7.20):
 * Copyright (c) shopware AG, licensed under the GNU Affero General Public
 * License, version 3 (see license.txt). The nuevo5 plugin exception does not
 * apply to these parts.
 */

namespace HQGmbHEnterpriseSearch\Models;

use DateTimeInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\Components\StatisticsImport;
use Shopware\Components\Model\DBAL\Result;
use Shopware\Components\Model\ModelRepository;

/**
 * Repository of the search statistics and the synonyms.
 */
class Repository extends ModelRepository
{
    /**
     * Names callers may sort by => expression of the query
     */
    private const ORDER = [
        'search.searchTerm' => 'entry.searchTerm',
        'search.lastSearchDate' => 'entry.lastSearchDate',
        'search.searchesCount' => 'entry.searchesCount',
        'shop' => 'shop',
    ];

    /**
     * What visitors searched for in vain: one row per shop and term whose latest search had no hits, with the keys
     * searchTerm, lastSearchDate, searchesCount and shop (name, null if the shop was deleted). The result also knows
     * the number of all rows, for paging. Other names than those of ORDER are ignored in $sort.
     *
     * The statistics hold a running total per term, so the period selects terms by the date of their latest search;
     * searchesCount still counts all searches.
     *
     * @param array<int, array{property?: string, direction?: string}> $sort
     * @param string                                                   $searchTerm part of the term
     * @param int[]                                                    $shopIds    empty for all shops
     * @param DateTimeInterface|null                                   $from       latest search at this time or later
     * @param DateTimeInterface|null                                   $to         latest search at this time or earlier
     *
     * @return Result
     */
    public function getSearchesWithoutResults(
        Connection $connection,
        int $offset,
        ?int $limit,
        array $sort = [],
        string $searchTerm = '',
        array $shopIds = [],
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null
    ) {
        $query = $connection->createQueryBuilder()
            ->from(StatisticsImport::TABLE, 'entry')
            ->select('entry.searchTerm', 'entry.lastSearchDate', 'entry.searchesCount')
            ->addSelect('(SELECT s_core_shops.name FROM s_core_shops WHERE s_core_shops.id = entry.shopId) AS shop');

        $conditions = ['entry.resultsCount = 0'];
        if ($shopIds !== []) {
            $conditions[] = 'entry.shopId IN (' . $query->createNamedParameter(array_map(intval(...), $shopIds), ArrayParameterType::INTEGER) . ')';
        }
        if ($searchTerm !== '') {
            $conditions[] = 'entry.searchTerm LIKE ' . $query->createNamedParameter('%' . $searchTerm . '%');
        }
        foreach (['>=' => $from, '<=' => $to] as $operator => $time) {
            if ($time !== null) {
                $conditions[] = 'entry.lastSearchDate ' . $operator . ' ' . $query->createNamedParameter($time->format('Y-m-d H:i:s'));
            }
        }
        $query->where(implode(' AND ', $conditions));

        foreach ($sort as $order) {
            $expression = self::ORDER[$order['property'] ?? ''] ?? null;
            if ($expression !== null) {
                $query->addOrderBy($expression, strcasecmp($order['direction'] ?? '', 'desc') === 0 ? 'DESC' : 'ASC');
            }
        }
        // Rows that are equal otherwise keep their place from page to page
        $query->addOrderBy('entry.id', 'ASC')->setFirstResult($offset)->setMaxResults($limit);

        return new Result($query);
    }
}
