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

use Doctrine\DBAL\Connection;
use Shopware\Components\Model\DBAL\Result;
use Shopware\Components\Model\ModelRepository;

/**
 * Description of Repository
 *
 * @category Shopware
 *
 * @copyright Copyright (c) shopware AG (http://www.shopware.de)
 */
class Repository extends ModelRepository
{
    /**
     * returns the searches with no results.
     *
     * @param $offset
     * @param $limit
     * @param array $sort
     * @param $searchTerm
     * @param array      $shopIds
     * @param Connection $connection
     *
     * @return Result
     */
    public function getSearchesWithoutResults(
        $offset,
        $limit,
        $sort = [],
        $searchTerm,
        $shopIds = [],
        Connection $connection
    ) {
        $builder = $connection->createQueryBuilder();

        $builder->select(
            [
                'search.searchTerm',
                'search.lastSearchDate',
                'search.searchesCount',
                'shops.name as shop',
            ])
                ->from('s_plugin_h_q_gmb_h_enterprise_search_statistics', 'search')
                ->leftJoin('search', 's_core_shops', 'shops', 'search.shopId = shops.id')
                ->where('search.resultsCount = 0')
                ->setFirstResult($offset)
                ->setMaxResults($limit);

        if (!empty($sort)) {
            foreach ($sort as $condition) {
                $builder->addOrderBy(
                    $condition['property'],
                    $condition['direction']
                );
            }
        }

        if (!empty($searchTerm)) {
            $builder->andWhere('search.searchTerm LIKE :searchTerm')
                    ->setParameter('searchTerm', '%' . $searchTerm . '%');
        }

        if (!empty($shopIds)) {
            $builder->andWhere('search.shopId IN (:shopIds)')
                    ->setParameter('shopIds', $shopIds, \Doctrine\DBAL\ArrayParameterType::INTEGER);
        }

        return new Result($builder);
    }
}

