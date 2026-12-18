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

namespace HQGmbHEnterpriseSearch\Components;

use Doctrine\DBAL\Connection;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\MediaServiceInterface;

/**
 * Class SynonymService
 *
 * @autor marcus
 */
class SynonymService implements SynonymServiceInterface
{
    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var MediaServiceInterface
     */
    private $mediaService;

    /**
     * @var ContextServiceInterface
     */
    private $contextService;

    /**
     * @param Connection              $connection
     * @param MediaServiceInterface   $mediaService
     * @param ContextServiceInterface $contextService
     */
    public function __construct(
        Connection $connection,
        MediaServiceInterface $mediaService,
        ContextServiceInterface $contextService
    ) {
        $this->connection = $connection;
        $this->mediaService = $mediaService;
        $this->contextService = $contextService;
    }

    /**
     * {@inheritdoc}
     */
    public function getSynonyms($term, $shopId)
    {
        $synonymGroups = $this->getSynonymGroups($term, $shopId);
//        $synonyms = [];
        $synonymsTemp = [];

        if (!empty($synonymGroups)) {
            $sql = 'SELECT `name`
                    FROM `s_plugin_hq_enterprise_search_synonyms`
                    WHERE `synonymGroupId` = :synonymGroupId';

            foreach ($synonymGroups as $i => $group) {
                $temp = $this->connection->fetchAllAssociative($sql, ['synonymGroupId' => $group['id']]);
                $synonymsTemp[$i]['groupName'] = $group['groupName'];
                $synonymsTemp[$i]['synonyms'] = $temp;
            }

//            foreach ($synonymsTemp as $i => $synonym) {
//                if (strcasecmp($synonym['name'], $term) == 0) {
//                    continue;
//                }
//                $synonyms[] = $synonym['name'];
//            }
        }

//        return $synonyms;
        return $synonymsTemp;
    }

    /**
     * {@inheritdoc}
     */
    public function getSynonymGroups($term, $shopId)
    {
        $sql = 'SELECT `s_plugin_hq_enterprise_search_synonym_groups`.* , `s_emotion`.`device` AS normalSearchEmotionDevices
                FROM `s_plugin_hq_enterprise_search_synonym_groups`
                INNER JOIN `s_plugin_hq_enterprise_search_synonyms`
                  ON `s_plugin_hq_enterprise_search_synonyms`.`synonymGroupId` = `s_plugin_hq_enterprise_search_synonym_groups`.`id`
                LEFT JOIN `s_emotion`
                  ON `s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchEmotionId` = `s_emotion`.`id`
                WHERE `s_plugin_hq_enterprise_search_synonyms`.`name` LIKE :term
                  AND `shopId` = :shopId
                  AND `s_plugin_hq_enterprise_search_synonym_groups`.`active` = 1
                  AND (
                        (UNIX_TIMESTAMP(`s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchValidFrom`) < :nowTimestamp
                        AND UNIX_TIMESTAMP(`s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchValidTo`) > :nowTimestamp)
                    OR 
                        (`s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchValidFrom` IS NULL
                        AND `s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchValidTo` IS NULL)
                    OR 
                        (`s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchValidFrom` IS NULL
                        AND UNIX_TIMESTAMP(`s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchValidTo`) > :nowTimestamp)
                    OR 
                        (UNIX_TIMESTAMP(`s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchValidFrom`) < :nowTimestamp
                        AND `s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchValidTo` IS NULL)
                    )';

        if($term){
            $synonymGroups = $this->connection->fetchAllAssociative($sql, ['term' => $term, 'shopId' => $shopId, 'nowTimestamp' => time()]);
        }else{
            $sql = 'SELECT `s_plugin_hq_enterprise_search_synonym_groups`.* , `s_emotion`.`device` AS normalSearchEmotionDevices
                FROM `s_plugin_hq_enterprise_search_synonym_groups`
                LEFT JOIN `s_emotion`
                  ON `s_plugin_hq_enterprise_search_synonym_groups`.`normalSearchEmotionId` = `s_emotion`.`id`
                WHERE `shopId` = :shopId
                  AND `s_plugin_hq_enterprise_search_synonym_groups`.`active` = 1';
            $synonymGroups = $this->connection->fetchAllAssociative($sql, ['shopId' => $shopId]);
        }

        return $synonymGroups;
    }
}

