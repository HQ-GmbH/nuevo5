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

namespace HQGmbHEnterpriseSearch\Controllers\Backend;

use HQGmbHEnterpriseSearch\AdminApi\AclResource;

/**
 * Description of HQGmbHEnterpriseSearchStatistics
 *
 * @author HQ GmbH
 */
class HQGmbHEnterpriseSearchStatistics extends \Shopware_Controllers_Backend_ExtJs {

    public function getStatisticsAction() {
        /* @var $connection \Doctrine\DBAL\Connection */
        $connection = $this->container->get('dbal_connection');
        $query = $connection->createQueryBuilder();
//        $minDate = $this->Request()->getParam('fromDate', date(\DateTime::ISO8601, time() - 30 * 86400));
//        $maxDate = $this->Request()->getParam('toDate', date(\DateTime::ISO8601, time()));
        $start = $this->Request()->getParam('start', 0);
        $limit = $this->Request()->getParam('limit', null);
        $sorts = $this->Request()->getParam('sort', [
            [
                'property' => 'searchesCount',
                'direction' => 'DESC',
            ],
                ]
        );
        /* @var $query \Doctrine\DBAL\Query\QueryBuilder */
        $query->select('stats.*', 'shops.name AS shopName')
                ->from('s_plugin_hq_enterprise_search_statistics', 'stats')
                ->leftJoin('stats', 's_core_shops', 'shops', 'shops.id = stats.shopId')
                ->setFirstResult((int) $start)
                ->setMaxResults($limit === null ? null : (int) $limit);
        // Only known columns and directions: the sort parameter comes from the request.
        $sortable = ['searchTerm', 'firstSearchDate', 'lastSearchDate', 'searchesCount', 'resultsCount', 'minScore', 'avgScore', 'maxScore', 'suggestions', 'shopId', 'shopName'];
        foreach ((array) $sorts as $sort) {
            if (!\is_array($sort) || !\in_array($sort['property'] ?? null, $sortable, true)) {
                continue;
            }
            $direction = strtoupper((string) ($sort['direction'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
            $query->addOrderBy($sort['property'] === 'shopName' ? 'shops.name' : 'stats.' . $sort['property'], $direction);
        }
        $query->addOrderBy('stats.id', 'ASC');



        $idList = (string) $this->Request()->getParam('selectedShops');
        if (!empty($idList)) {
            $shops = array_map('intval', explode(',', $idList));
            $query->andWhere('stats.shopId IN (:shopList)');
            $query->setParameter('shopList', $shops, \Doctrine\DBAL\ArrayParameterType::INTEGER);
        }
        $result = new \Shopware\Components\Model\DBAL\Result($query);
        $data = $result->getData();
        $total = $result->getTotalCount();




        $this->View()->assign([
            'success' => true,
            'data' => $data,
            'total' => $total
        ]);
    }

    protected function initAcl(): void
    {
        $this->setAclResourceName(AclResource::NAME);
        // The same rights as for the report in the new backend
        $this->addAclPermissionAnyOf([['analytics', 'read'], [AclResource::NAME, AclResource::READ]], ['getStatistics']);
    }
}
