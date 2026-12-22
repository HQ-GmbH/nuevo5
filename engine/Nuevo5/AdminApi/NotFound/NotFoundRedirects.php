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

namespace Nuevo5\AdminApi\NotFound;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Http\ProblemException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Permanent redirects (301) of addresses that were not found to a page of the same shop.
 *
 * The shop keeps former SEO URLs in s_core_rewrite_urls with main = 0 and redirects them to the current address of the
 * record. A redirect here is such a row. sRewriteTable::sInsertUrl() does not fit: it makes the address the main one.
 *
 * @phpstan-type Target array{type: string, id: int, label: string|null, path: string|null, active: bool}
 */
final class NotFoundRedirects
{
    /**
     * type => [table, query of the names, query of the target]
     */
    private const TARGETS = [
        'article' => ['s_articles', 'SELECT id, name FROM s_articles WHERE id IN (?)', 'sViewport=detail&sArticle='],
        'category' => ['s_categories', 'SELECT id, description FROM s_categories WHERE id IN (?)', 'sViewport=cat&sCategory='],
        'manufacturer' => ['s_articles_supplier', 'SELECT id, name FROM s_articles_supplier WHERE id IN (?)', 'sViewport=listing&sAction=manufacturer&sSupplier='],
        'shop-page' => ['s_cms_static', 'SELECT id, description FROM s_cms_static WHERE id IN (?)', 'sViewport=custom&sCustom='],
    ];

    private const BLOG_CATEGORY = 'sViewport=blog&sCategory=';

    /**
     * Records that have addresses but are no targets here: query with the id => table
     */
    private const OTHER_RECORDS = [
        '/^sViewport=blog&sAction=detail&sCategory=\d+&blogArticle=(\d{1,10})$/D' => 's_blog',
        '/^sViewport=campaign&emotionId=(\d{1,10})$/D' => 's_emotion',
        '/^sViewport=forms&sFid=(\d{1,10})$/D' => 's_cms_support',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly Enlight_Event_EventManager $events,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return array_keys(self::TARGETS);
    }

    /**
     * 422 with a code for "targetId": "not_found", "inactive" if visitors would find nothing there either, or
     * "no_address" if the page has no address of its own in this shop.
     * 409 with the code "taken" if the address belongs to a record that exists, also as its former address.
     */
    public function create(int $entryId, string $type, int $targetId): void
    {
        $entry = $this->connection->transactional(function () use ($entryId, $type, $targetId): array {
            $entry = $this->entry($entryId);
            $path = (string) $entry['path'];
            $shopId = (int) $entry['shop_id'];
            if ($entry['parameters'] !== '' || $path === '' || NotFoundAddress::isRemoved($path)) {
                throw new ProblemException(409, 'Conflict', 'Only a complete address without parameters can have a redirect.', extensions: ['code' => 'incomplete']);
            }
            $target = $this->target($type, $targetId);
            $address = $this->connection->fetchOne('SELECT path FROM s_core_rewrite_urls WHERE subshopID = ? AND org_path = ? AND main = 1 LIMIT 1', [$shopId, $target]);
            if ($address === false) {
                throw ProblemException::invalidFields([['field' => 'targetId', 'code' => 'no_address']]);
            }
            $present = $this->connection->fetchAssociative('SELECT id, org_path, main FROM s_core_rewrite_urls WHERE path = ? AND subshopID = ? FOR UPDATE', [$path, $shopId]);
            // The address of a deleted record is free; that of an inactive one comes back with it. A redirect of this
            // entry can get another target.
            $own = $present !== false && (int) $present['main'] === 0 && $present['org_path'] === $entry['redirect_to'];
            if ($present !== false && !$own && $this->exists((string) $present['org_path'])) {
                throw new ProblemException(409, 'Conflict', 'The address belongs to a record that exists.', extensions: ['code' => 'taken']);
            }
            if ($present !== false) {
                $this->connection->update('s_core_rewrite_urls', ['org_path' => $target, 'main' => 0], ['id' => (int) $present['id']]);
            } else {
                try {
                    $this->connection->insert('s_core_rewrite_urls', ['org_path' => $target, 'path' => $path, 'main' => 0, 'subshopID' => $shopId]);
                } catch (UniqueConstraintViolationException) {
                    throw new ProblemException(409, 'Conflict', 'The address belongs to a record that exists.', extensions: ['code' => 'taken']);
                }
            }
            $this->connection->update(NotFoundLog::TABLE, ['redirect_to' => $target], ['id' => $entryId]);

            return $entry;
        });
        $this->refresh((string) $entry['address_hash']);
    }

    /**
     * Removes the redirect unless the address has become the one of a record in the meantime.
     */
    public function remove(int $entryId): void
    {
        $entry = $this->connection->transactional(function () use ($entryId): array {
            $entry = $this->entry($entryId);
            if ($entry['redirect_to'] === null) {
                throw ProblemException::notFound('This address has no redirect.');
            }
            $this->connection->executeStatement(
                'DELETE FROM s_core_rewrite_urls WHERE path = ? AND subshopID = ? AND org_path = ? AND main = 0',
                [$entry['path'], (int) $entry['shop_id'], $entry['redirect_to']]
            );
            $this->connection->update(NotFoundLog::TABLE, ['redirect_to' => null], ['id' => $entryId]);

            return $entry;
        });
        $this->refresh((string) $entry['address_hash']);
    }

    /**
     * Targets of the rows of a list.
     *
     * @param list<array<string, mixed>> $rows with id, shop_id, path and redirect_to
     *
     * @return array<int, Target> by id of the entry
     */
    public function targets(array $rows): array
    {
        $wanted = [];
        $records = [];
        foreach ($rows as $row) {
            $record = $row['redirect_to'] !== null ? self::record((string) $row['redirect_to']) : null;
            if ($record !== null) {
                $wanted[(int) $row['id']] = [$record, $row];
                $records[$record[0]][] = $record[1];
            }
        }
        $labels = [];
        foreach ($records as $type => $ids) {
            $labels[$type] = $this->connection->fetchAllKeyValue(self::TARGETS[$type][1], [array_values(array_unique($ids))], [ArrayParameterType::INTEGER]);
        }
        $result = [];
        foreach ($wanted as $id => [[$type, $recordId], $row]) {
            $result[$id] = [
                'type' => $type,
                'id' => $recordId,
                'label' => isset($labels[$type][$recordId]) ? (string) $labels[$type][$recordId] : null,
                'path' => $this->text('SELECT path FROM s_core_rewrite_urls WHERE subshopID = ? AND org_path = ? AND main = 1 LIMIT 1', [(int) $row['shop_id'], $row['redirect_to']]),
                'active' => $this->text('SELECT id FROM s_core_rewrite_urls WHERE path = ? AND subshopID = ? AND org_path = ? AND main = 0', [$row['path'], (int) $row['shop_id'], $row['redirect_to']]) !== null,
            ];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(int $id): array
    {
        return $this->connection->fetchAssociative('SELECT * FROM ' . NotFoundLog::TABLE . ' WHERE id = ? FOR UPDATE', [$id]) ?: throw ProblemException::notFound('Unknown address.');
    }

    private function target(string $type, int $id): string
    {
        [$table, , $query] = self::TARGETS[$type];
        $row = $this->connection->fetchAssociative(sprintf('SELECT * FROM `%s` WHERE id = ?', $table), [$id]);
        if ($row === false) {
            throw ProblemException::invalidFields([['field' => 'targetId', 'code' => 'not_found']]);
        }
        // Browsers remember a permanent redirect, even to a page that shows nothing
        if (isset($row['active']) && (int) $row['active'] !== 1) {
            throw ProblemException::invalidFields([['field' => 'targetId', 'code' => 'inactive']]);
        }

        return ($type === 'category' && !empty($row['blog']) ? self::BLOG_CATEGORY : $query) . $id;
    }

    /**
     * @return array{0: string, 1: int}|null type and id
     */
    private static function record(string $target): ?array
    {
        if (preg_match('/^(.+=)(\d{1,10})$/D', $target, $match) !== 1) {
            return null;
        }
        if ($match[1] === self::BLOG_CATEGORY) {
            return ['category', (int) $match[2]];
        }
        foreach (self::TARGETS as $type => [, , $query]) {
            if ($match[1] === $query) {
                return [$type, (int) $match[2]];
            }
        }

        return null;
    }

    /**
     * True as well for pages of other kinds, e.g. of a plugin: nobody knows here whether they exist.
     */
    private function exists(string $target): bool
    {
        foreach (self::OTHER_RECORDS as $pattern => $table) {
            if (preg_match($pattern, $target, $match) === 1) {
                return $this->text(sprintf('SELECT id FROM `%s` WHERE id = ?', $table), [(int) $match[1]]) !== null;
            }
        }
        $record = self::record($target);

        return $record === null || $this->text(sprintf('SELECT id FROM `%s` WHERE id = ?', self::TARGETS[$record[0]][0]), [$record[1]]) !== null;
    }

    /**
     * @param list<mixed> $parameters
     */
    private function text(string $sql, array $parameters): ?string
    {
        $value = $this->connection->fetchOne($sql, $parameters);

        return $value !== false && $value !== null ? (string) $value : null;
    }

    /**
     * The HTTP cache can still have the page "not found" or the redirect.
     */
    private function refresh(string $hash): void
    {
        try {
            $this->events->notify('Shopware_Plugins_HttpCache_InvalidateCacheId', ['cacheId' => NotFoundSubscriber::cacheId($hash)]);
        } catch (Throwable $exception) {
            $this->logger->error('A cached page could not be removed.', ['exception' => $exception::class]);
        }
    }
}
