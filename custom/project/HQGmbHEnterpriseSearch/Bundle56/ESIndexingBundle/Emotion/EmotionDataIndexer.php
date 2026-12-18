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

namespace HQGmbHEnterpriseSearch\Bundle56\ESIndexingBundle\Emotion;

use Doctrine\DBAL\Connection;
use Elasticsearch\Client;
use Shopware\Bundle\ESIndexingBundle\Console\ProgressHelperInterface;
use Shopware\Bundle\ESIndexingBundle\DataIndexerInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\ShopIndex;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Emotion\EmotionMapping;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Emotion\EmotionProvider;

/**
 * Description of EmotionDataIndexer
 *
 * @author christopher
 */
class EmotionDataIndexer implements DataIndexerInterface {

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var Client
     */
    private $client;

    /**
     * @var EmotionProvider
     */
    private $provider;

    /**
     * @var string
     */
    private $esVersion;

    public function __construct(Connection $connection, Client $client, EmotionProvider $provider, string $esVersion) {
        $this->connection = $connection;
        $this->client = $client;
        $this->provider = $provider;
        $this->esVersion = $esVersion;
    }

    public function populate(ShopIndex $index, ProgressHelperInterface $progress) {
        $ids = $this->getEmotionIds($index->getShop());
        $progress->start(count($ids), 'Indexing Emotions');

        $chunks = array_chunk($ids, 100);
        foreach ($chunks AS $chunk) {
            $this->index($index, $chunk);
            $progress->advance(100);
        }

        $progress->finish();
    }

    public function index(ShopIndex $index, $ids) {
        if (empty($ids))
            return;

        $emotions = $this->provider->get($ids);
        $remove = array_diff($ids, array_keys($emotions));

        $documents = [];
        foreach ($emotions as $emotion) {
            $documents[] = ['index' => ['_id' => $emotion->getId()]];
            $documents[] = $emotion;
        }

        foreach ($remove as $id) {
            $documents[] = ['delete' => ['_id' => $id]];
        }

        if (empty($documents))
            return;

        $this->client->bulk([
            'index' => $index->getName(),
            'type' => EmotionMapping::TYPE,
            'body' => $documents
        ]);
    }

    private function getEmotionIds(Shop $shop) {
        $query = $this->connection->createQueryBuilder();
//        $query->select(['emotion.id'])
//                ->from('s_emotion', 'emotion')
//                ->leftJoin('emotion', 's_emotion_categories', 'emotion_categories', 'emotion.id = emotion_categories.emotion_id')
//                ->leftJoin('emotion_categories', 's_categories', 'category', 'category.id = emotion_categories.category_id')
//                ->where('category.path LIKE :path')
//                ->setParameter('path', '%|' . (int) $shop->getCategory()->getId() . '|%');
        $query->select(['emotion.id'])
                ->from('s_emotion', 'emotion');
        return $query->execute()->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function supports(): string {
        return EmotionMapping::TYPE;
    }

}
