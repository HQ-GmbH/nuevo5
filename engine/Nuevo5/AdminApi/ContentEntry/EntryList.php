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

namespace Nuevo5\AdminApi\ContentEntry;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\ContentType\FieldType;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Listing\ListQuery;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * List of the entries of a content type; its columns follow the definition of the type.
 */
final class EntryList
{
    /**
     * Before the name of a field, which can contain "_" and can be e.g. "id" in another spelling
     */
    public const PREFIX = 'field.';

    private const TYPES = [
        FieldType::KIND_INTEGER => ListColumn::TYPE_INTEGER,
        FieldType::KIND_BOOLEAN => ListColumn::TYPE_BOOLEAN,
        FieldType::KIND_DATE => ListColumn::TYPE_DATE,
    ];

    /**
     * Without index: the table has only the primary key
     */
    private const SORTABLE = [FieldType::KIND_TEXT, FieldType::KIND_INTEGER, FieldType::KIND_BOOLEAN, FieldType::KIND_DATE, FieldType::KIND_CHOICE];

    public function __construct(private readonly Connection $connection, private readonly EntryCells $cells)
    {
    }

    public static function definition(EntryType $type): ListDefinition
    {
        $columns = [new ListColumn('id', 'e.id', ListColumn::TYPE_INTEGER)];
        foreach ($type->fields as $field) {
            $name = $field->name;
            // A name with other characters, e.g. of a plugin, cannot be the name of a column of the list
            if (preg_match('/^[A-Za-z0-9_]{1,64}$/D', $name) !== 1) {
                continue;
            }
            $kind = $field->type->kind;
            $isLink = $field->type->isLink();
            $isChoice = $kind === FieldType::KIND_CHOICE && $field->settings['options'] !== [];
            $columns[] = new ListColumn(
                self::PREFIX . $name,
                // Entries older than the field have no value; the list shows them as "no"
                $kind === FieldType::KIND_BOOLEAN ? 'COALESCE(' . self::column($name) . ', 0)' : self::column($name),
                self::TYPES[$kind] ?? ListColumn::TYPE_STRING,
                sortable: \in_array($kind, self::SORTABLE, true),
                filterable: !$isLink && $kind !== FieldType::KIND_OTHER,
                // The ids of linked records say nothing to the user, order numbers do
                searchable: $field->searchable && $kind !== FieldType::KIND_BOOLEAN && (!$isLink || $field->type->target === 'product'),
                slowSort: true,
                options: $isChoice ? $field->settings['options'] : null,
            );
        }
        $columns[] = new ListColumn('createdAt', 'e.created_at', ListColumn::TYPE_DATETIME, slowSort: true);
        $columns[] = new ListColumn('updatedAt', 'e.updated_at', ListColumn::TYPE_DATETIME, slowSort: true);

        // The newest entry first, as in the classic backend
        return new ListDefinition($columns, '-id', 'e.id');
    }

    /**
     * @param bool $full whole texts, for exports
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    public function page(EntryType $type, ListQuery $query, bool $full, AdminApiContext $context): array
    {
        $builder = $this->connection->createQueryBuilder()->select('e.*')->from('`' . $type->table() . '`', 'e');
        $total = self::definition($type)->apply($builder, $query);
        $rows = array_map($type->row(...), $builder->executeQuery()->fetchAllAssociative());
        $data = [];
        foreach ($this->cells->of($type, $rows, $full, $context) as $index => $cells) {
            $id = (int) $rows[$index]['id'];
            $item = ['id' => $id, 'label' => EntryCells::label($type, $id, $cells)];
            foreach ($cells as $name => $value) {
                $item[self::PREFIX . $name] = $value;
            }
            $data[] = $item + ['createdAt' => self::time($rows[$index]['created_at'] ?? null), 'updatedAt' => self::time($rows[$index]['updated_at'] ?? null)];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    public static function column(string $name): string
    {
        return 'e.`' . str_replace('`', '``', $name) . '`';
    }

    public static function time(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000') ? (new DateTimeImmutable($value))->format(\DATE_ATOM) : null;
    }
}
