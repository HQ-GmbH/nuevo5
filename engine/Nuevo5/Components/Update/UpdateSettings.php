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

namespace Nuevo5\Components\Update;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * The one row with the switch and the result of the last search, and the updates started from the backend. Off by
 * default: the shop asks no server before someone switches it on.
 *
 * @phpstan-type Settings array{enabled: bool, dailySearch: bool, preReleases: bool, enabledBy: string|null, enabledAt: string|null, searchedAt: string|null, searchResult: string|null, manifest: string|null, highestVersion: string|null, highestCreated: string|null, preManifest: string|null, preHighestVersion: string|null, preHighestCreated: string|null}
 * @phpstan-type HistoryRow array{id: int, fromVersion: string, toVersion: string, sha256: string, userName: string|null, startedAt: string, finishedAt: string|null}
 */
class UpdateSettings
{
    public const TABLE = 's_nuevo5_update_settings';
    public const HISTORY = 's_nuevo5_update_history';

    private const HISTORY_ROWS = 20;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param bool $lock keeps others from changing the settings until the transaction ends
     *
     * @return Settings
     */
    public function read(bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = 1' . ($lock ? ' FOR UPDATE' : '')) ?: [];

        return [
            'enabled' => (int) ($row['enabled'] ?? 0) === 1,
            'dailySearch' => (int) ($row['daily_search'] ?? 0) === 1,
            'preReleases' => (int) ($row['pre_releases'] ?? 0) === 1,
            'enabledBy' => self::text($row['enabled_by'] ?? null),
            'enabledAt' => self::text($row['enabled_at'] ?? null),
            'searchedAt' => self::text($row['searched_at'] ?? null),
            'searchResult' => self::text($row['search_result'] ?? null),
            'manifest' => self::text($row['manifest'] ?? null),
            'highestVersion' => self::text($row['highest_version'] ?? null),
            'highestCreated' => self::text($row['highest_created'] ?? null),
            'preManifest' => self::text($row['pre_manifest'] ?? null),
            'preHighestVersion' => self::text($row['pre_highest_version'] ?? null),
            'preHighestCreated' => self::text($row['pre_highest_created'] ?? null),
        ];
    }

    /**
     * @param array<string, int|string|null> $values columns
     */
    public function update(array $values): void
    {
        $this->connection->executeStatement('INSERT IGNORE INTO ' . self::TABLE . ' (id) VALUES (1)');
        $query = $this->connection->createQueryBuilder()->update(self::TABLE)->where('id = 1');
        foreach ($values as $column => $value) {
            $query->set($column, ':' . $column)->setParameter($column, $value);
        }
        $query->executeStatement();
    }

    public function started(string $from, UpdateManifest $manifest, ?string $userName, DateTimeImmutable $now): int
    {
        $this->connection->insert(self::HISTORY, [
            'from_version' => $from,
            'to_version' => $manifest->version,
            'sha256' => $manifest->sha256,
            'user_name' => $userName,
            'started_at' => $now->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * The updater does not know this table: an update is finished as soon as the shop runs with the new version.
     */
    public function finished(string $installed, DateTimeImmutable $now): bool
    {
        return (int) $this->connection->executeStatement(
            'UPDATE ' . self::HISTORY . ' SET finished_at = ? WHERE to_version = ? AND finished_at IS NULL ORDER BY id DESC LIMIT 1',
            [$now->format('Y-m-d H:i:s'), $installed]
        ) > 0;
    }

    /**
     * Whether the installed version came with this very package. After going back to an older version it is needed again.
     */
    public function isFinished(string $installed, string $sha256): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM ' . self::HISTORY . ' WHERE to_version = ? AND sha256 = ? AND finished_at IS NOT NULL LIMIT 1',
            [$installed, $sha256]
        ) !== false;
    }

    public function forget(int $id): void
    {
        $this->connection->delete(self::HISTORY, ['id' => $id]);
    }

    /**
     * @return list<HistoryRow>
     */
    public function history(): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'fromVersion' => (string) $row['from_version'],
            'toVersion' => (string) $row['to_version'],
            'sha256' => (string) $row['sha256'],
            'userName' => self::text($row['user_name']),
            'startedAt' => (string) $row['started_at'],
            'finishedAt' => self::text($row['finished_at']),
        ], $this->connection->fetchAllAssociative('SELECT * FROM ' . self::HISTORY . ' ORDER BY id DESC LIMIT ' . self::HISTORY_ROWS));
    }

    private static function text(mixed $value): ?string
    {
        return $value !== null ? (string) $value : null;
    }
}
