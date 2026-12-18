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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Content;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Content\Struct\Content;

/**
 * Description of ContentProvider
 *
 * @author christopher
 */
class ContentProvider {
    /**
     * @var Connection
     */
    private $connection;
    
    public function __construct(Connection $connection) {
        $this->connection = $connection;
    }

    /**
     * @TODO MultiLanguage-Support Currently only german to not show englisch sites that dont exist
     * @param int[] $ids
     * @return Category[]
     */
    public function get($ids){
        $query = $this->getQuery($ids);
        $data = $query->execute()->fetchAll(\PDO::FETCH_ASSOC);

        $result = [];
        foreach ($data as $row) {
            $content = new Content((int)$row['id'], $row['description'], $row['html']);
            $content->setMetadescription($row['meta_description']);
            $content->setMetakeywords($row['meta_keywords']);
            $content->setMetatitle($row['page_title']);
            $content->setActive(boolval($row['active']));
            $result[$content->getId()] = $content;            
        }

        return $result;
    }

    private function getQuery($ids)
    {
        return $this->connection->createQueryBuilder()
            ->select(['content.id', 'content.description', 'content.html', 'content.page_title', 'content.meta_keywords', 'content.meta_description',
                'content.active'])
            ->from('s_cms_static', 'content')
            ->where('content.id IN (:ids) AND content.active = 1 AND content.grouping NOT LIKE "gDisabled" AND content.grouping NOT LIKE "eLeft%" AND content.grouping NOT LIKE "eBottom%"')
            ->setParameter('ids', $ids, \Doctrine\DBAL\ArrayParameterType::INTEGER);
    }
}
