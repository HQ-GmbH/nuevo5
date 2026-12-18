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

namespace HQGmbHEnterpriseSearch\Bundle56\ESIndexingBundle\Supplier;

use Doctrine\DBAL\Connection;
use Elasticsearch\Client;
use Shopware\Bundle\ESIndexingBundle\Console\ProgressHelperInterface;
use Shopware\Bundle\ESIndexingBundle\DataIndexerInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\ShopIndex;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Supplier\SupplierProvider;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Supplier\SupplierMapping;

/**
 * Description of SupplierDataIndex
 *
 * @author christopher
 */
class SupplierDataIndexer implements DataIndexerInterface {

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var Client
     */
    private $client;

    /**
     * @var SupplierProvider
     */
    private $provider;

    /**
     * @var string
     */
    private $esVersion;

    public function __construct(Connection $connection, Client $client, SupplierProvider $provider, string $esVersion) {
        $this->connection = $connection;
        $this->client = $client;
        $this->provider = $provider;
        $this->esVersion = $esVersion;
    }

    public function populate(ShopIndex $index, ProgressHelperInterface $progress) {
        $ids = $this->getSupplierIds($index->getShop());
        $progress->start(count($ids), 'Indexing Supplier');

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

        $supplier = $this->provider->get($ids);
        $remove = array_diff($ids, array_keys($supplier));

        $documents = [];
        foreach ($supplier as $sup) {
            $documents[] = ['index' => ['_id' => $sup->getId()]];
            $documents[] = $sup;
        }

        foreach ($remove as $id) {
            $documents[] = ['delete' => ['_id' => $id]];
        }

        if (empty($documents))
            return;

        $this->client->bulk([
            'index' => $index->getName(),
            'type' => SupplierMapping::TYPE,
            'body' => $documents
        ]);
    }

    private function getSupplierIds(Shop $shop) {
        return $this->connection->createQueryBuilder()
                        ->select(['supplier.id'])
                        ->from('s_articles_supplier', 'supplier')
                        ->execute()
                        ->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function supports(): string {
        return SupplierMapping::TYPE;
    }

}
