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

namespace Nuevo5\AdminApi\FreeText;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Translated values of a field in s_core_translations: serialized lists with the key "__attribute_<column>".
 */
final class FieldValueTranslations
{
    private const BATCH = 500;

    /**
     * Translations of articles are stored with the article or the variant, those of other records under the table.
     */
    private const OBJECT_TYPES = ['s_articles_attributes' => ['article', 'variant']];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Number of records per language with a translated value.
     *
     * @param list<string> $tables
     */
    public function count(array $tables, string $column): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM s_core_translations WHERE objecttype IN (?) AND LOCATE(?, objectdata) > 0',
            [self::objectTypes($tables), self::marker($column)],
            [ArrayParameterType::STRING, ParameterType::STRING]
        );
    }

    /**
     * @param list<string> $tables
     */
    public function rename(array $tables, string $from, string $to): void
    {
        $this->change($tables, $from, static function (array $data) use ($from, $to): array {
            $renamed = [];
            foreach ($data as $key => $value) {
                $renamed[$key === '__attribute_' . $from ? '__attribute_' . $to : $key] = $value;
            }

            return $renamed;
        });
    }

    /**
     * @param list<string> $tables
     */
    public function remove(array $tables, string $column): void
    {
        $this->change($tables, $column, static function (array $data) use ($column): array {
            unset($data['__attribute_' . $column]);

            return $data;
        });
    }

    /**
     * @param list<string>                                               $tables
     * @param callable(array<array-key, mixed>): array<array-key, mixed> $change
     */
    private function change(array $tables, string $column, callable $change): void
    {
        $last = 0;
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, objectdata FROM s_core_translations WHERE id > ? AND objecttype IN (?) AND LOCATE(?, objectdata) > 0 ORDER BY id LIMIT ' . self::BATCH,
                [$last, self::objectTypes($tables), self::marker($column)],
                [ParameterType::INTEGER, ArrayParameterType::STRING, ParameterType::STRING]
            );
            foreach ($rows as $row) {
                $last = (int) $row['id'];
                $data = @unserialize((string) $row['objectdata'], ['allowed_classes' => false]);
                if (!\is_array($data)) {
                    continue;
                }
                $changed = $change($data);
                if ($changed === []) {
                    $this->connection->delete('s_core_translations', ['id' => $last]);
                } else {
                    $this->connection->update('s_core_translations', ['objectdata' => serialize($changed)], ['id' => $last]);
                }
            }
        } while (\count($rows) === self::BATCH);
    }

    /**
     * @param list<string> $tables
     *
     * @return list<string>
     */
    private static function objectTypes(array $tables): array
    {
        $types = [];
        foreach ($tables as $table) {
            array_push($types, $table, ...(self::OBJECT_TYPES[$table] ?? []));
        }

        return $types;
    }

    /**
     * The key as serialize() writes it, with its length: finds only this field.
     */
    private static function marker(string $column): string
    {
        return serialize('__attribute_' . $column);
    }
}
