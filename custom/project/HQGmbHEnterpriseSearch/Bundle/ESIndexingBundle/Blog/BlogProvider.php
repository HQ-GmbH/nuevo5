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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Blog;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Blog\Struct\Blog;

/**
 * Description of BlogProvider
 *
 * @author christopher
 */
class BlogProvider {

    /**
     *
     * @var Connection
     */
    private $connection;
    
    public function __construct(Connection $connection) {
        $this->connection = $connection;
    }

    public function get($ids){
        $query = $this->getQuery($ids);
        $data = $query->execute()->fetchAll(\PDO::FETCH_ASSOC);

        $result = [];
        foreach ($data as $row) {
            $blog = new Blog((int)$row['blogid'], $row['title']);
            $blog->setCategory($row['description']);
            $blog->setCategoryId($row['categoryid']);
            $blog->setMetadescription($row['meta_description']);
            $blog->setMetakeywords($row['meta_keywords']);
            $blog->setMetatitle($row['meta_title']);
            $blog->setDescription($row['short_description']);
            $blog->setActive(boolval($row['active']));
            $result[$blog->getId()] = $blog;            
        }

        return $result;
    }

    private function getQuery($ids)
    {
        return $this->connection->createQueryBuilder()
            ->select(['blog.id as blogid', 'blog.title', 'blog.short_description', 'category.description', 'category.id as categoryid', 
                'blog.meta_description', 'blog.meta_title', 'blog.meta_keywords', 'blog.active'])
            ->from('s_blog', 'blog')
            ->leftJoin('blog', 's_categories', 'category', 'category.id = blog.category_id')
            ->where('blog.id IN (:ids) AND blog.active = 1 AND category.active = 1')
            ->setParameter('ids', $ids, \Doctrine\DBAL\ArrayParameterType::INTEGER);
    }
    
}
