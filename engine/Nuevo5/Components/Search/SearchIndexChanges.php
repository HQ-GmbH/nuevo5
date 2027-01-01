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

namespace Nuevo5\Components\Search;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Internal\ChangeSet;
use Nuevo5\PluginSdk\Internal\ChangeSink;
use Psr\Log\LoggerInterface;
use Shopware_Components_Config;
use Throwable;

/**
 * Notes which articles, variants, manufacturers and categories the search index in the database has to read again, in
 * the transaction that saves them. {@see \Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchIndexer::refreshChanges()}
 * does it with the next search or in the background, so that saving and imports only cost one more INSERT.
 *
 * Only for the setting "at once": the cron job and the rebuild by hand read everything anyway.
 */
final class SearchIndexChanges implements ChangeSink
{
    public const ARTICLE = 'article';
    public const VARIANT = 'variant';
    public const MANUFACTURER = 'manufacturer';
    public const CATEGORY = 'category';

    private const TABLE = 's_nuevo5_search_index_changes';

    private const LIVE = 3;

    private const CHUNK = 1000;

    /**
     * Fields the index does not contain. Assignments to categories and manufacturers and whether an article is active
     * are read with every search.
     */
    private const NOT_INDEXED = [
        'active', 'categories', 'seoCategories', 'prices', 'inStock', 'lastStock', 'stockMin', 'pseudoSales', 'images',
        'links', 'downloads', 'esd', 'related', 'similar', 'customerGroups', 'propertyValues', 'supplier',
    ];

    /**
     * @param Closure(): Shopware_Components_Config $config
     * @param bool                                  $searchServer the shop searches with Elasticsearch or OpenSearch
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $config,
        private readonly LoggerInterface $logger,
        private readonly bool $searchServer,
    ) {
    }

    public function isActive(): bool
    {
        if ($this->searchServer) {
            return false;
        }
        try {
            return (int) ($this->config)()->get('searchRefreshStrategy', self::LIVE) === self::LIVE;
        } catch (Throwable) {
            // For example during the installation
            return false;
        }
    }

    public function write(ChangeSet $changes): void
    {
        foreach ($changes->changes(new DateTimeImmutable()) as $change) {
            $kind = match ($change->entity) {
                ChangedEntity::Article => self::ARTICLE,
                ChangedEntity::Variant => self::VARIANT,
                ChangedEntity::Manufacturer => self::MANUFACTURER,
                default => null,
            };
            if ($kind !== null && self::isIndexed($change)) {
                $this->note($kind, $change->ids);
            }
        }
    }

    /**
     * @param array<int> $ids
     */
    public function categories(array $ids): void
    {
        if ($this->isActive()) {
            $this->note(self::CATEGORY, $ids);
        }
    }

    /**
     * The oldest changes.
     *
     * @return array{notes: list<int>, elements: array<string, list<int>>} ids of the notes for {@see self::forget()}, ids of the records by kind
     */
    public function next(int $limit): array
    {
        $notes = [];
        $elements = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, kind, element_id FROM ' . self::TABLE . ' ORDER BY id LIMIT ' . max(1, $limit)) as $row) {
            $notes[] = (int) $row['id'];
            $elements[(string) $row['kind']][(int) $row['element_id']] = (int) $row['element_id'];
        }

        return ['notes' => $notes, 'elements' => array_map(array_values(...), $elements)];
    }

    /**
     * Ids of all notes. The highest one would not do: a transaction that began earlier may still save lower ones.
     *
     * @return list<int>
     */
    public function notes(): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM ' . self::TABLE));
    }

    /**
     * @param list<int> $notes
     */
    public function forget(array $notes): void
    {
        foreach (array_chunk($notes, self::CHUNK) as $chunk) {
            $this->connection->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE id IN (?)', [$chunk], [ArrayParameterType::INTEGER]);
        }
    }

    private static function isIndexed(EntityChange $change): bool
    {
        // Without names of fields it is not known what has changed
        return $change->type !== ChangeType::Updated || $change->fields === [] || array_diff($change->fields, self::NOT_INDEXED) !== [];
    }

    /**
     * Without a unique key, so that two transactions that save the same article do not wait for each other here.
     *
     * @param array<int> $ids
     */
    private function note(string $kind, array $ids): void
    {
        try {
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                $this->connection->executeStatement(
                    'INSERT INTO ' . self::TABLE . " (kind, element_id) VALUES ('" . $kind . "', " . implode("), ('" . $kind . "', ", array_map(intval(...), $chunk)) . ')'
                );
            }
        } catch (DeadlockException|LockWaitTimeoutException $exception) {
            if ($this->connection->isTransactionActive()) {
                // The note belongs to the transaction of the caller, which must not go on without it
                throw $exception;
            }
            $this->failed($exception);
        } catch (Throwable $exception) {
            $this->failed($exception);
        }
    }

    private function failed(Throwable $exception): void
    {
        $this->logger->error('Search index: a change could not be noted, the search shows it after the next rebuild.', ['exception' => $exception]);
    }
}
