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

namespace Nuevo5\AdminApi\SystemCheck;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Findings that are intended ("a sample article without a price"), each with the reason someone gave. Valid for one
 * check, one record and one reason; with another reason the finding appears again.
 *
 * @phpstan-type Acknowledgement array{entityId: int, reason: string, code: string, record: string|null, label: string|null, comment: string, userId: int|null, createdAt: string, expiresAt: string|null}
 */
class Acknowledgements
{
    public const TABLE = 's_nuevo5_system_check_acknowledgements';

    public const MAX_REASON = 50;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<int, array<array-key, true>> entity id => reason => true
     */
    public function active(string $key, DateTimeImmutable $now): array
    {
        $active = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT entity_id, reason FROM ' . self::TABLE . ' WHERE check_key = ? AND (expires_at IS NULL OR expires_at > ?)',
            [$key, self::format($now)]
        ) as $row) {
            $active[(int) $row['entity_id']][(string) $row['reason']] = true;
        }

        return $active;
    }

    /**
     * @return array<string, int> check => number of acknowledgements that are valid
     */
    public function counts(DateTimeImmutable $now): array
    {
        return array_map('intval', $this->connection->fetchAllKeyValue(
            'SELECT check_key, COUNT(*) FROM ' . self::TABLE . ' WHERE expires_at IS NULL OR expires_at > ? GROUP BY check_key',
            [self::format($now)]
        ));
    }

    /**
     * The newest first.
     *
     * @return list<Acknowledgement>
     */
    public function list(string $key, DateTimeImmutable $now, int $limit): array
    {
        return array_map(static fn (array $row): array => [
            'entityId' => (int) $row['entity_id'],
            'reason' => (string) $row['reason'],
            'code' => (string) $row['code'],
            'record' => $row['record'] !== null ? (string) $row['record'] : null,
            'label' => $row['label'] !== null ? (string) $row['label'] : null,
            'comment' => (string) $row['comment'],
            'userId' => $row['user_id'] !== null ? (int) $row['user_id'] : null,
            'createdAt' => (string) $row['created_at'],
            'expiresAt' => $row['expires_at'] !== null ? (string) $row['expires_at'] : null,
        ], $this->connection->fetchAllAssociative(
            'SELECT * FROM ' . self::TABLE . ' WHERE check_key = ? AND (expires_at IS NULL OR expires_at > ?) ORDER BY created_at DESC, entity_id, reason LIMIT ' . $limit,
            [$key, self::format($now)]
        ));
    }

    /**
     * @param list<CheckFinding> $findings
     */
    public function add(string $key, array $findings, string $comment, ?int $userId, DateTimeImmutable $now, ?DateTimeImmutable $expiresAt): void
    {
        $this->connection->transactional(function () use ($key, $findings, $comment, $userId, $now, $expiresAt): void {
            foreach ($findings as $finding) {
                $this->connection->executeStatement(
                    'REPLACE INTO ' . self::TABLE . ' (check_key, entity_id, reason, code, record, label, comment, user_id, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $key, $finding->entityId, $finding->reason, $finding->code, $finding->record,
                        // Names of records are read when they are shown: they may change, and may be personal data
                        $finding->record === null && $finding->label !== null ? mb_substr($finding->label, 0, 255) : null,
                        $comment, $userId, self::format($now), $expiresAt !== null ? self::format($expiresAt) : null,
                    ]
                );
            }
        });
    }

    public function remove(string $key, int $entityId, string $reason): void
    {
        $this->connection->delete(self::TABLE, ['check_key' => $key, 'entity_id' => $entityId, 'reason' => $reason]);
    }

    public function removeExpired(DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE expires_at <= ?', [self::format($now)]);
    }

    private static function format(DateTimeImmutable $time): string
    {
        return $time->format('Y-m-d H:i:s');
    }
}
