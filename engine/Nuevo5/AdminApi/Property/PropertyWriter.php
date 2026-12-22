<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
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

namespace Nuevo5\AdminApi\Property;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Shopware\Bundle\ESIndexingBundle\BacklogProcessorInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\Backlog;
use Shopware\Bundle\ESIndexingBundle\Subscriber\ORMBacklogSubscriber;
use Shopware\Components\Model\ModelManager;
use Throwable;

/**
 * What sets, properties and values have in common when they are saved: the transaction, the translations of deleted
 * records, the backlog of the search index and the pages of the shop.
 *
 * The backlog is written here and not only by the ORM subscriber, because the subscriber stores its entries at the end
 * of the dispatch loop, which the Admin API does not run, and does not know sets, assignments and the order of values.
 */
final class PropertyWriter
{
    /**
     * @param Closure(): BacklogProcessorInterface $backlog
     * @param bool                                 $searchIndex  shopware.es.enabled
     * @param bool                                 $writeBacklog shopware.es.write_backlog
     */
    public function __construct(
        private readonly ModelManager $models,
        private readonly Connection $connection,
        private readonly ContentRefresh $refresh,
        private readonly Closure $backlog,
        private readonly bool $searchIndex,
        private readonly bool $writeBacklog,
    ) {
    }

    /**
     * Runs $work in a transaction; $work gets the entity manager.
     *
     * @template T
     *
     * @param Closure(ModelManager): T $work
     *
     * @return T
     */
    public function transaction(Closure $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work($this->models);
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            $this->models->clear();
            throw $exception;
        }
    }

    /**
     * Articles that have a set.
     *
     * @return list<int>
     */
    public function articlesOfSet(int $setId): array
    {
        return $this->ids('SELECT id FROM s_articles WHERE filtergroupID = ?', $setId);
    }

    /**
     * Articles that have a value of a property.
     *
     * @return list<int>
     */
    public function articlesOfGroup(int $groupId): array
    {
        return $this->ids('SELECT DISTINCT a.articleID FROM s_filter_values v INNER JOIN s_filter_articles a ON a.valueID = v.id WHERE v.optionID = ?', $groupId);
    }

    /**
     * Articles that have a value.
     *
     * @return list<int>
     */
    public function articlesOfValue(int $valueId): array
    {
        return $this->ids('SELECT articleID FROM s_filter_articles WHERE valueID = ?', $valueId);
    }

    /**
     * Deletes the translations of deleted records, also those of their free text fields.
     *
     * @param list<string> $types object types of s_core_translations
     * @param list<int>    $ids
     */
    public function deleteTranslations(array $types, array $ids): void
    {
        foreach (array_chunk($ids, 1000) as $chunk) {
            $this->connection->executeStatement(
                'DELETE FROM s_core_translations WHERE objecttype IN (?) AND objectkey IN (?)',
                [$types, $chunk],
                [ArrayParameterType::STRING, ArrayParameterType::INTEGER]
            );
        }
    }

    /**
     * Marks a property for the search index, with all articles that have one of its values. Call it in the transaction.
     *
     * @param ORMBacklogSubscriber::EVENT_PROPERTY_GROUP_* $event
     */
    public function indexGroup(int $groupId, string $event = ORMBacklogSubscriber::EVENT_PROPERTY_GROUP_UPDATED): void
    {
        $this->index([new Backlog($event, ['id' => $groupId])]);
    }

    /**
     * Marks a value for the search index with the events of the ORM subscriber: its property and only the articles that
     * have this value, not all articles of the property. Call it in the transaction.
     *
     * @param ORMBacklogSubscriber::EVENT_PROPERTY_OPTION_* $event
     */
    public function indexValue(int $valueId, int $groupId, string $event): void
    {
        $this->index([new Backlog($event, ['id' => $valueId, 'groupId' => $groupId])]);
    }

    /**
     * Marks articles for the search index: for sets, and before deleting, because a deleted value no longer leads to
     * its articles. Call it in the transaction.
     *
     * @param list<int> $articleIds
     */
    public function indexArticles(array $articleIds): void
    {
        foreach (array_chunk($articleIds, 1000) as $chunk) {
            $this->index(array_map(static fn (int $id): Backlog => new Backlog(ORMBacklogSubscriber::EVENT_ARTICLE_UPDATED, ['id' => $id]), $chunk));
        }
    }

    /**
     * Renews the pages of the shop after the commit: the filters of a listing name the properties and values of all its
     * articles, also of those on other pages of the listing, so the whole HTTP cache is cleared as soon as one article
     * uses the record.
     */
    public function refreshAll(bool $used): void
    {
        if ($used) {
            $this->refresh->everything();
        }
    }

    /**
     * @param list<Backlog> $entries
     */
    private function index(array $entries): void
    {
        if ($this->searchIndex && $this->writeBacklog) {
            ($this->backlog)()->add($entries);
        }
    }

    /**
     * @return list<int>
     */
    private function ids(string $sql, int $id): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn($sql, [$id]));
    }
}
