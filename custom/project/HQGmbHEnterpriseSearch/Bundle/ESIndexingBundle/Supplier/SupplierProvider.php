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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Supplier;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Supplier\Struct\Supplier;
/**
 * Description of SupplierProvider
 *
 * @author christopher
 */
class SupplierProvider {
    
    /**
     * @var Connection
     */
    private $connection;
    
    function __construct(Connection $connection) {
        $this->connection = $connection;
    }
    
    public function get($ids){
        $query = $this->getQuery($ids);
        $data = $query->execute()->fetchAll(\PDO::FETCH_ASSOC);
        
        $result = [];
        foreach($data AS $row){
            $supplier = new Supplier((int)$row['id'], $row['name']);
            $supplier->setMetatitle($row['meta_title']);
            $supplier->setMetadescription($row['meta_description']);
            $supplier->setMetakeywords($row['meta_keywords']);
            $supplier->setDescription($row['description']);
            if($row['img']){
                $supplier->setImg($row['img']);
            }
            $result[$supplier->getId()] = $supplier;
        }
        return $result;
    }

    private function getQuery($ids){
        return $this->connection->createQueryBuilder()
                ->select(['supplier.id','supplier.name','supplier.img','supplier.description','supplier.meta_description','supplier.meta_title','supplier.meta_keywords'])
                ->from('s_articles_supplier','supplier')
                ->where('supplier.id IN (:ids)')
                ->setParameter('ids', $ids, \Doctrine\DBAL\ArrayParameterType::INTEGER);
    }
}
