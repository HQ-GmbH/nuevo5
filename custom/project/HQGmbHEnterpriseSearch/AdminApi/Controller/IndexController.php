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

declare(strict_types=1);

namespace HQGmbHEnterpriseSearch\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\AdminApi\ElasticsearchGate;
use HQGmbHEnterpriseSearch\AdminApi\Index\CountingProgress;
use HQGmbHEnterpriseSearch\AdminApi\Index\IndexPlan;
use HQGmbHEnterpriseSearch\AdminApi\Lookup;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\ESIndexingBundle\BacklogProcessorInterface;
use Shopware\Bundle\ESIndexingBundle\BacklogReaderInterface;
use Shopware\Bundle\ESIndexingBundle\IndexFactoryInterface;
use Shopware\Bundle\ESIndexingBundle\MappingInterface;
use Shopware\Bundle\ESIndexingBundle\ShopIndexerInterface;
use Shopware\Bundle\StoreFrontBundle\Gateway\ShopGatewayInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Symfony\Component\HttpFoundation\Request;
use Throwable;
use Traversable;

/**
 * State of Elasticsearch and of the backlog, and the long-running actions "rebuild the index" and "synchronise the
 * backlog" in steps (one request per step, the new backend shows the progress), like the step-wise endpoints of the
 * core (POST /v1/customer-streams/search-index). Equivalent console commands: sw:es:index:populate,
 * sw:es:index:cleanup and sw:es:backlog:sync; for large catalogues the console stays the better choice.
 *
 * Every action needs a usable Elasticsearch server; otherwise 503 with code "es_unavailable".
 */
final class IndexController
{
    /**
     * @var list<MappingInterface>
     */
    private readonly array $mappings;

    /**
     * @param Traversable<MappingInterface> $mappings services tagged "shopware_elastic_search.mapping"
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ElasticsearchGate $elasticsearch,
        private readonly Lookup $lookup,
        private readonly LoggerInterface $logger,
        Traversable $mappings,
        private readonly int $batchSize,
    ) {
        $this->mappings = iterator_to_array($mappings, false);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/status', methods: ['GET'], name: 'plugin.hq_enterprise_search.status', acl: 'hq_enterprise_search:read')]
    public function status(Request $request, AdminApiContext $context): array
    {
        return [
            'elasticsearch' => $this->elasticsearch->status(),
            'backlog' => $this->backlogState(),
        ];
    }

    /**
     * @return array{steps: list<array{shopId: int, shop: string, index: string}>}
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/index/plan', methods: ['GET'], name: 'plugin.hq_enterprise_search.index_plan', acl: 'hq_enterprise_search:index')]
    public function plan(Request $request, AdminApiContext $context): array
    {
        return ['steps' => IndexPlan::steps($this->lookup->shops())];
    }

    /**
     * One step of the rebuild: a new index of one type for one shop, filled and switched live.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/index/rebuild', methods: ['POST'], name: 'plugin.hq_enterprise_search.index_rebuild', acl: 'hq_enterprise_search:index')]
    public function rebuild(Request $request, AdminApiContext $context): array
    {
        $step = IndexPlan::step(JsonBody::decode($request), $this->lookup->shops());
        $this->elasticsearch->requireUsable();

        $started = microtime(true);
        $progress = new CountingProgress();
        try {
            $gateway = $this->elasticsearch->service('shopware_storefront.shop_gateway_dbal');
            $indexer = $this->elasticsearch->service('shopware_elastic_search.shop_indexer');
            if (!$gateway instanceof ShopGatewayInterface || !$indexer instanceof ShopIndexerInterface) {
                throw new ProblemException(500, 'Internal Server Error');
            }
            $shop = $gateway->getList([$step['shopId']])[$step['shopId']] ?? null;
            if (!$shop instanceof Shop) {
                throw ProblemException::notFound('Unknown shop.');
            }
            $indexer->index($shop, $progress, [$step['index']]);
        } catch (ProblemException $problem) {
            throw $problem;
        } catch (Throwable $exception) {
            $this->logger->error('HQ Enterprise Search: index rebuild failed', ['exception' => $exception, 'shopId' => $step['shopId'], 'index' => $step['index']]);
            throw self::failed('index_failed', 'Rebuilding the index failed. Details are in the log of the shop.');
        }

        return [
            'shopId' => $step['shopId'],
            'index' => $step['index'],
            'documents' => $progress->getDone(),
            'durationMs' => (int) \Nuevo5\Math\Rounding::round((microtime(true) - $started) * 1000),
        ];
    }

    /**
     * Removes indices no alias points to any more (after a rebuild), like sw:es:index:cleanup.
     *
     * @return array{cleaned: bool}
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/index/cleanup', methods: ['POST'], name: 'plugin.hq_enterprise_search.index_cleanup', acl: 'hq_enterprise_search:index')]
    public function cleanup(Request $request, AdminApiContext $context): array
    {
        $this->elasticsearch->requireUsable();
        try {
            $indexer = $this->elasticsearch->service('shopware_elastic_search.shop_indexer');
            if (!$indexer instanceof ShopIndexerInterface) {
                throw new ProblemException(500, 'Internal Server Error');
            }
            $indexer->cleanupIndices();
        } catch (ProblemException $problem) {
            throw $problem;
        } catch (Throwable $exception) {
            $this->logger->error('HQ Enterprise Search: index cleanup failed', ['exception' => $exception]);
            throw self::failed('cleanup_failed', 'Removing old indices failed. Details are in the log of the shop.');
        }

        return ['cleaned' => true];
    }

    /**
     * One batch of the backlog (changes of products and other data since the last sync) into the live indices of all
     * shops, like sw:es:backlog:sync. Repeat until "finished" is true.
     *
     * @return array{processed: int, lastId: int, pending: int, finished: bool}
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/backlog/sync', methods: ['POST'], name: 'plugin.hq_enterprise_search.backlog_sync', acl: 'hq_enterprise_search:index')]
    public function syncBacklog(Request $request, AdminApiContext $context): array
    {
        $this->elasticsearch->requireUsable();
        try {
            $reader = $this->elasticsearch->service('shopware_elastic_search.backlog_reader');
            $processor = $this->elasticsearch->service('shopware_elastic_search.backlog_processor');
            $selector = $this->elasticsearch->service('shopware_elastic_search.identifier_selector');
            $factory = $this->elasticsearch->service('shopware_elastic_search.index_factory');
            if (!$reader instanceof BacklogReaderInterface || !$processor instanceof BacklogProcessorInterface
                || !$factory instanceof IndexFactoryInterface || !method_exists($selector, 'getShops')) {
                throw new ProblemException(500, 'Internal Server Error');
            }

            $lastId = (int) $reader->getLastBacklogId();
            $backlogs = $reader->read($lastId, max(1, $this->batchSize));
            if ($backlogs !== []) {
                foreach ($selector->getShops() as $shop) {
                    foreach ($this->mappings as $mapping) {
                        $processor->process($factory->createShopIndex($shop, $mapping->getType()), $backlogs);
                    }
                }
                $lastId = (int) $backlogs[array_key_last($backlogs)]->getId();
                $reader->setLastBacklogId($lastId);
            }
        } catch (ProblemException $problem) {
            throw $problem;
        } catch (Throwable $exception) {
            $this->logger->error('HQ Enterprise Search: backlog sync failed', ['exception' => $exception]);
            throw self::failed('backlog_failed', 'Synchronising the backlog failed. Details are in the log of the shop.');
        }

        $pending = $this->pending($lastId);

        return ['processed' => \count($backlogs), 'lastId' => $lastId, 'pending' => $pending, 'finished' => $pending === 0];
    }

    /**
     * @return array{lastId: int, pending: int}
     */
    private function backlogState(): array
    {
        $value = $this->connection->fetchOne("SELECT value FROM s_core_config_elements WHERE name = 'lastBacklogId' LIMIT 1");
        $stored = \is_string($value) ? unserialize($value, ['allowed_classes' => false]) : 0;
        $lastId = is_numeric($stored) ? (int) $stored : 0;

        return ['lastId' => $lastId, 'pending' => $this->pending($lastId)];
    }

    private function pending(int $lastId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_es_backlog WHERE id > :lastId', ['lastId' => $lastId]);
    }

    private static function failed(string $code, string $detail): ProblemException
    {
        return new ProblemException(502, 'Bad Gateway', $detail, 'about:blank', [], null, ['code' => $code]);
    }
}
