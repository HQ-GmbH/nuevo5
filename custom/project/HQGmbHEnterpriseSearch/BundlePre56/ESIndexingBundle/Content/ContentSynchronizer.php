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

namespace HQGmbHEnterpriseSearch\BundlePre56\ESIndexingBundle\Content;

use Doctrine\DBAL\Connection;
use Shopware\Bundle\ESIndexingBundle\Struct\ShopIndex;
use Shopware\Bundle\ESIndexingBundle\SynchronizerInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use HQGmbHEnterpriseSearch\BundlePre56\ESIndexingBundle\ORMBacklogSubscriber;
use HQGmbHEnterpriseSearch\BundlePre56\ESIndexingBundle\Content\ContentDataIndexer;

/**
 * Description of ContentSynchronizer
 *
 * @author christopher
 */
class ContentSynchronizer implements SynchronizerInterface {

    /**
     * @var ContentDataIndexer
     */
    private $indexer;

    /**
     * @var Connection
     */
    private $connection;

    public function __construct(ContentDataIndexer $indexer, Connection $connection) {
        $this->indexer = $indexer;
        $this->connection = $connection;
    }

    public function synchronize(ShopIndex $shopIndex, $backlogs) {
        $ids = [];
        foreach ($backlogs as $backlog) {
            switch ($backlog->getEvent()) {
                case ORMBacklogSubscriber::EVENT_SITE_DELETED:
                case ORMBacklogSubscriber::EVENT_SITE_INSERTED:
                case ORMBacklogSubscriber::EVENT_SITE_UPDATE:
                    $payload = $backlog->getPayload();
                    $ids[] = $payload['id'];
                    break;
                default:
                    break;
            }
        }

        $ids = $this->filterShopContents($shopIndex->getShop(), $ids);
        if (empty($ids)) {
            return;
        }
        $this->indexer->index($shopIndex, $ids);
    }

    private function filterShopContents(Shop $shop, $ids) {
        $query = $this->connection->createQueryBuilder();
        $query->select('content.id')
                ->from('s_cms_static', 'content')
                ->where('content.shop_ids IS NULL OR content.shop_ids LIKE :path')
                ->andWhere('content.id IN (:ids)')
                ->setParameter('path', '%|' . (int) $shop->getCategory()->getId() . '|%')
                ->setParameter('ids', $ids, \Doctrine\DBAL\ArrayParameterType::INTEGER);

        return $query->execute()->fetchAll(\PDO::FETCH_COLUMN);
    }
    
    public function supports() {
        return ContentMapping::TYPE;
    }

}
