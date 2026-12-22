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

namespace Nuevo5\AdminApi\ContentType;

use Doctrine\DBAL\Connection;

/**
 * Translated values of the entries of a content type: s_core_translations, one serialized list of all fields per entry
 * and shop, stored under the name of the table.
 */
final class EntryTranslations
{
    private const BATCH = 500;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Entries per shop with a translated value of one of the fields.
     *
     * @param list<string>|null $fields null: any
     */
    public function count(string $table, ?array $fields = null): int
    {
        if ($fields === []) {
            return 0;
        }
        [$condition, $parameters] = self::condition($fields);

        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_translations WHERE objecttype = ?' . $condition, [$table, ...$parameters]);
    }

    /**
     * @param list<string> $fields
     */
    public function removeFields(string $table, array $fields): void
    {
        if ($fields === []) {
            return;
        }
        [$condition, $parameters] = self::condition($fields);
        $last = 0;
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, objectdata FROM s_core_translations WHERE objecttype = ?' . $condition . ' AND id > ? ORDER BY id LIMIT ' . self::BATCH,
                [$table, ...$parameters, $last]
            );
            foreach ($rows as $row) {
                $last = (int) $row['id'];
                $data = @unserialize((string) $row['objectdata'], ['allowed_classes' => false]);
                if (!\is_array($data)) {
                    continue;
                }
                $kept = array_diff_key($data, array_flip($fields));
                if ($kept === []) {
                    $this->connection->delete('s_core_translations', ['id' => $last]);
                } elseif (\count($kept) !== \count($data)) {
                    $this->connection->update('s_core_translations', ['objectdata' => serialize($kept)], ['id' => $last]);
                }
            }
        } while (\count($rows) === self::BATCH);
    }

    /**
     * Of one entry in all shops, also values nobody knows here.
     */
    public function remove(string $table, int $id): void
    {
        $this->connection->delete('s_core_translations', ['objecttype' => $table, 'objectkey' => $id]);
    }

    public function removeAll(string $table): void
    {
        $this->connection->delete('s_core_translations', ['objecttype' => $table]);
    }

    /**
     * Finds the key as serialize() writes it.
     *
     * @param list<string>|null $fields
     *
     * @return array{string, list<string>}
     */
    private static function condition(?array $fields): array
    {
        return $fields === null
            ? ['', []]
            : [' AND (' . implode(' OR ', array_fill(0, \count($fields), 'LOCATE(?, objectdata) > 0')) . ')', array_map(serialize(...), $fields)];
    }
}
