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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Emotion;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Emotion\Struct\Emotion;
/**
 * Description of EmotionProvider
 *
 * @author christopher
 */
class EmotionProvider {
    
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
        foreach ($data as $row) {
            $emotion = new Emotion((int)$row['id'], $row['name']);
            $emotion->setCategory($row['description']);
            $emotion->setMetadescription($row['seo_description']);
            $emotion->setMetatitle($row['seo_title']);
            $emotion->setMetakeywords($row['seo_keywords']);
            $emotion->setIsLandingpage(boolval($row['is_landingpage']));
            $emotion->setIsIndex(boolval($row['isIndex']));
            $emotion->setActive(boolval($row['active']));
            $result[$emotion->getId()] = $emotion;           
        }

        return $result;
    }
    
    private function getQuery($ids)
    {
        return $this->connection->createQueryBuilder()
            ->select(['emotion.id', 'emotion.name', 'emotion.seo_title', 'emotion.seo_keywords', 'emotion.seo_description', 'category.description',
                'emotion.is_landingpage', '(category.path IS NULL) AS isIndex', 'emotion.active'])
            ->from('s_emotion', 'emotion')
            ->leftJoin('emotion', 's_emotion_categories', 'emotion_category', 'emotion.id = emotion_category.emotion_id')
            ->leftJoin('emotion_category', 's_categories', 'category', 'category.id = emotion_category.category_id')
            ->where('emotion.id IN (:ids) AND emotion.active = 1 AND emotion.is_landingpage = 1 AND parent_id IS NULL')
            ->setParameter('ids', $ids, \Doctrine\DBAL\ArrayParameterType::INTEGER);
    }
}
