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

namespace Nuevo5\AdminApi\Translation;

use Closure;
use Doctrine\DBAL\Connection;

/**
 * Translation type of a database table. Table and columns come from the code that creates the type, never from the
 * request.
 */
final class TableTranslationType implements TranslationType
{
    /**
     * @param list<array{0: string, 1: string}>                                                                $readRights
     * @param list<array{0: string, 1: string}>                                                                $saveRights
     * @param string                                                                                           $table       as in SQL, quoted if needed
     * @param string                                                                                           $labelColumn column with the name of a record
     * @param array<string, array{0: TranslationField, 1: string}>|list<array{0: TranslationField, 1: string}> $columns     field and column of the original
     * @param (Closure(int, array<string, mixed>): list<array{0: TranslationField, 1: mixed}>)|null            $extra       fields that depend on the record, with the original
     * @param (Closure(int, int): void)|null                                                                   $saved       called with id and shop after saving
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $name,
        private readonly array $readRights,
        private readonly array $saveRights,
        private readonly TranslationStorage $storage,
        private readonly string $table,
        private readonly string $labelColumn,
        private readonly array $columns,
        private readonly ?string $attributeTable = null,
        private readonly ?Closure $extra = null,
        private readonly ?Closure $saved = null,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function readRights(): array
    {
        return $this->readRights;
    }

    public function saveRights(): array
    {
        return $this->saveRights;
    }

    public function storage(): TranslationStorage
    {
        return $this->storage;
    }

    public function fields(int $id): array
    {
        $fields = array_map(static fn (array $column): TranslationField => $column[0], array_values($this->columns));
        $row = $this->extra !== null ? $this->row($id) : null;
        if ($this->extra !== null && $row !== null) {
            foreach (($this->extra)($id, $row) as [$field]) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    public function attributeTable(): ?string
    {
        return $this->attributeTable;
    }

    public function original(int $id): ?array
    {
        $row = $this->row($id);
        if ($row === null) {
            return null;
        }
        $values = [];
        foreach ($this->columns as [$field, $column]) {
            $values[$field->name] = $row[$column] ?? null;
        }
        foreach ($this->extra !== null ? ($this->extra)($id, $row) : [] as [$field, $value]) {
            $values[$field->name] = $value;
        }
        $label = $row[$this->labelColumn] ?? null;

        return ['label' => \is_scalar($label) && trim((string) $label) !== '' ? (string) $label : '#' . $id, 'values' => $values];
    }

    public function saved(int $id, int $shopId): void
    {
        if ($this->saved !== null) {
            ($this->saved)($id, $shopId);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $id): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . $this->table . ' WHERE id = ?', [$id]);

        return $row !== false ? $row : null;
    }
}
