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
namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Category;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Category\Struct\Category;
/**
 * Description of CategoryProvider
 *
 * @author christopher
 */
class CategoryProvider {
    
    /**
     * @var Connection
     */
    private $connection;
    
    public function __construct(Connection $connection) {
        $this->connection = $connection;
    }

    /**
     * @TODO MultiLanguage-Support
     * @param int[] $ids
     * @return Category[]
     */
    public function get($ids){
        $query = $this->getQuery($ids);
        $data = $query->execute()->fetchAll(\PDO::FETCH_ASSOC);

        $result = [];
        foreach ($data as $row) {
            $category = new Category((int)$row['id'], $row['description']);

            $category->setBlog(boolval($row['blog']));
            $category->setMetadescription($row['metadescription']);
            $category->setMetatitle($row['meta_title']);
            $category->setMetakeywords($row['metakeywords']);
            $category->setActive(boolval($row['active']));
            
            $result[$category->getId()] = $category;            
        }

        return $result;
    }

    private function getQuery($ids)
    {
        return $this->connection->createQueryBuilder()
            ->select(['category.id', 'category.description', 'category.blog', 'category.metadescription', 'category.meta_title', 'category.metakeywords', 'category.active'])
            ->from('s_categories', 'category')
            ->where('category.id IN (:ids)')
            ->setParameter('ids', $ids, \Doctrine\DBAL\ArrayParameterType::INTEGER);
    }
}
