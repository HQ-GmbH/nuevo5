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

namespace Nuevo5\AdminApi\ListExport;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Records of the list exports (s_nuevo5_list_exports, migration 3197). They belong to the user or access token that
 * created them; filters may hold personal data (e.g. a name searched for), so they are deleted with the file.
 */
class ListExportStore
{
    public const TABLE = 's_nuevo5_list_exports';

    public const LOCK_PREFIX = 'nuevo5_list_export_';

    private const LIST = 20;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array{user_id: int|null, token_id: int|null, user_name: string, list_path: string, list_query: string, fields: string, options: string, format: string, personal_data: int, status: string, background: int, total: int, created_at: string} $values
     */
    public function insert(array $values): int
    {
        $this->connection->insert(self::TABLE, $values);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array{status?: string, background?: int, background_error?: string|null, total?: int, done?: int, file_size?: int, next_cursor?: string|null, finished_at?: string} $values
     */
    public function update(int $id, array $values): void
    {
        $this->connection->update(self::TABLE, $values, ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->connection->delete(self::TABLE, ['id' => $id]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]) ?: null;
    }

    /**
     * Exports of an owner, newest first, optionally of one list.
     *
     * @return list<array<string, mixed>>
     */
    public function ofOwner(ListExportOwner $owner, ?string $path): array
    {
        [$condition, $parameters] = self::ownedBy($owner);
        if ($path !== null) {
            $condition .= ' AND list_path = ?';
            $parameters[] = $path;
        }

        return $this->connection->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' WHERE ' . $condition . ' ORDER BY id DESC LIMIT ' . self::LIST, $parameters);
    }

    public function openCount(ListExportOwner $owner): int
    {
        [$condition, $parameters] = self::ownedBy($owner);

        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE ' . $condition . " AND status = 'open'", $parameters);
    }

    /**
     * Open exports in the background, oldest first.
     *
     * @return list<array{id: int, status: string}>
     */
    public function pending(int $limit): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'status' => (string) $row['status']],
            $this->connection->fetchAllAssociative('SELECT id, status FROM ' . self::TABLE . " WHERE background = 1 AND status = 'open' ORDER BY id LIMIT " . max(1, $limit))
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . " WHERE background = 1 AND status = 'open'");
    }

    /**
     * @return list<int>
     */
    public function createdBefore(string $dateTime): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM ' . self::TABLE . ' WHERE created_at < ? ORDER BY id LIMIT 500', [$dateTime]));
    }

    /**
     * Runs $work while holding the lock of the export; 409 "busy" if another request works on it.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function locked(int $id, callable $work): mixed
    {
        if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 0)', [self::LOCK_PREFIX . $id]) !== 1) {
            throw ListExportRuns::conflict('Another request works on this export.', 'busy');
        }
        try {
            return $work();
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [self::LOCK_PREFIX . $id]);
        }
    }

    /**
     * @throws ProblemException 404, also for the export of somebody else
     *
     * @return array<string, mixed>
     */
    public function owned(int $id, ListExportOwner $owner): array
    {
        $row = $this->find($id);
        if ($row === null || !$owner->owns($row)) {
            throw ProblemException::notFound('Unknown export.');
        }

        return $row;
    }

    /**
     * @return array{0: string, 1: list<int|string>}
     */
    private static function ownedBy(ListExportOwner $owner): array
    {
        return $owner->tokenId !== null ? ['token_id = ?', [$owner->tokenId]] : ['user_id = ? AND token_id IS NULL', [(int) $owner->userId]];
    }
}
