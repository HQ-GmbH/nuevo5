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

namespace Nuevo5\Components\Datev;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Reads and saves the DATEV settings (table s_nuevo5_datev_settings, one row). Every change is logged with the
 * changed fields (not the values) in s_nuevo5_datev_log.
 */
class DatevSettingsStore
{
    public const TABLE = 's_nuevo5_datev_settings';

    public const LOG = 's_nuevo5_datev_log';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function load(): DatevSettings
    {
        $data = $this->connection->fetchOne('SELECT data FROM ' . self::TABLE . ' WHERE id = 1');
        if (!\is_string($data) || $data === '') {
            return new DatevSettings();
        }
        $decoded = json_decode($data, true);

        return \is_array($decoded) ? DatevSettings::fromStored($decoded) : new DatevSettings();
    }

    public function save(DatevSettings $settings, string $userName): void
    {
        $before = $this->load()->toArray();
        $after = $settings->toArray();
        $changed = array_keys(array_filter($after, static fn (mixed $value, string $field): bool => $value !== ($before[$field] ?? null), ARRAY_FILTER_USE_BOTH));
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        $this->connection->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (id, data, changed_at, changed_by) VALUES (1, :data, :now, :user)
             ON DUPLICATE KEY UPDATE data = VALUES(data), changed_at = VALUES(changed_at), changed_by = VALUES(changed_by)',
            ['data' => json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'now' => $now, 'user' => mb_substr($userName, 0, 255)]
        );
        if ($changed !== []) {
            $this->log('settings', $userName, null, 'Geändert: ' . implode(', ', $changed), LogMessage::SETTINGS, ['fields' => implode(', ', $changed)]);
        }
    }

    /**
     * @param string                     $details German text
     * @param string                     $code    the same as code ({@see LogMessage}) and values, for other languages
     * @param array<string, scalar|null> $values  dates as Y-m-d
     */
    public function log(string $action, string $userName, ?int $exportId, string $details, string $code = '', array $values = []): void
    {
        $this->connection->insert(self::LOG, [
            'created_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
            'user_name' => mb_substr($userName, 0, 255),
            'action' => $action,
            'export_id' => $exportId,
            'details' => mb_substr($details, 0, 60000),
            'message' => $code === '' ? null : json_encode(['code' => $code, 'values' => array_map(static fn (mixed $value): mixed => \is_string($value) ? mb_substr($value, 0, 15000) : $value, $values)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * Entries of the protocol, newest first. Entries are never changed or deleted.
     *
     * @return array{data: list<array{id: int, createdAt: string, userName: string, action: string, exportId: int|null, details: string, message: array{code: string, values: array<string, scalar|null>}|null}>, total: int}
     */
    public function entries(int $page, int $limit): array
    {
        $limit = max(1, $limit);

        return [
            'total' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::LOG),
            'data' => array_map(self::entry(...), $this->connection->fetchAllAssociative('SELECT * FROM ' . self::LOG . ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . (max(0, $page - 1) * $limit))),
        ];
    }

    /**
     * Entries of one export, newest first. Many downloads must not hide the other entries: only older downloads are left
     * out.
     *
     * @return array{data: list<array{id: int, createdAt: string, userName: string, action: string, exportId: int|null, details: string, message: array{code: string, values: array<string, scalar|null>}|null}>, total: int}
     */
    public function entriesOfExport(int $exportId, int $downloads): array
    {
        $first = (int) $this->connection->fetchOne('SELECT id FROM ' . self::LOG . " WHERE export_id = ? AND action = 'download' ORDER BY id DESC LIMIT 1 OFFSET " . max(0, $downloads - 1), [$exportId]);

        return [
            'total' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::LOG . ' WHERE export_id = ?', [$exportId]),
            'data' => array_map(self::entry(...), $this->connection->fetchAllAssociative('SELECT * FROM ' . self::LOG . " WHERE export_id = ? AND (action <> 'download' OR id >= ?) ORDER BY id DESC", [$exportId, $first])),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: int, createdAt: string, userName: string, action: string, exportId: int|null, details: string, message: array{code: string, values: array<string, scalar|null>}|null}
     */
    private static function entry(array $row): array
    {
        $message = \is_string($row['message'] ?? null) ? json_decode($row['message'], true) : null;

        return [
            'id' => (int) $row['id'],
            'createdAt' => (string) $row['created_at'],
            'userName' => (string) $row['user_name'],
            'action' => (string) $row['action'],
            'exportId' => $row['export_id'] !== null ? (int) $row['export_id'] : null,
            'details' => (string) $row['details'],
            'message' => \is_array($message) && \is_string($message['code'] ?? null) && \is_array($message['values'] ?? null) ? ['code' => $message['code'], 'values' => $message['values']] : null,
        ];
    }
}
