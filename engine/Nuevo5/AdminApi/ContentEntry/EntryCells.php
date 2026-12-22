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

use Nuevo5\AdminApi\ContentType\FieldType;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;

/**
 * Values of entries as a list shows them: linked records and choices with their names, formatted text without markup.
 */
final class EntryCells
{
    private const MAX_LENGTH = 200;

    public function __construct(private readonly EntityTypeRegistry $entityTypes)
    {
    }

    /**
     * @param list<array<string, mixed>> $rows rows of the table
     * @param bool                       $full whole texts, for exports
     *
     * @return list<array<string, string|int|bool|null>> per row the values by the name of the field
     */
    public function of(EntryType $type, array $rows, bool $full, AdminApiContext $context): array
    {
        $cells = array_fill(0, \count($rows), []);
        foreach ($type->fields as $name => $field) {
            $values = array_map(static fn (array $row): mixed => $field->toApi($row[$name] ?? null), $rows);
            $names = $field->type->isLink() ? $this->names($field, $values, $context) : [];
            foreach ($values as $index => $value) {
                $cells[$index][$name] = self::cell($field, $value, $names, $full);
            }
        }

        return $cells;
    }

    /**
     * Name of an entry: the value of the title field as text, "#5" without one.
     *
     * @param array<string, string|int|bool|null> $cells
     */
    public static function label(EntryType $type, int $id, array $cells): string
    {
        $value = $cells[$type->title()->name ?? ''] ?? null;
        $text = \is_string($value) || \is_int($value) ? trim((string) $value) : '';

        return $text !== '' ? mb_strimwidth($text, 0, self::MAX_LENGTH, '…') : '#' . $id;
    }

    /**
     * @param array<string, string> $names
     */
    private static function cell(EntryField $field, mixed $value, array $names, bool $full): string|int|bool|null
    {
        if ($value === null || $value === [] || \is_int($value) && !$field->type->isLink() || \is_bool($value)) {
            return \is_array($value) ? null : $value;
        }
        if ($field->type->isLink()) {
            return implode(', ', array_map(static fn (mixed $item): string => $names[(string) $item] ?? (string) $item, \is_array($value) ? $value : [$value]));
        }
        $text = \is_scalar($value) ? (string) $value : '';
        if ($field->type->kind === FieldType::KIND_CHOICE) {
            return array_column($field->settings['options'], 'label', 'value')[$text] ?? $text;
        }
        if ($field->type->kind === FieldType::KIND_HTML) {
            // Blocks are lines, not words glued together
            $text = ConfigFieldMapper::plainText((string) preg_replace('#</(?:p|div|li|h[1-6]|tr)>#i', "$0\n", $text)) ?? '';
        }
        if ($full) {
            return $text;
        }

        return mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, self::MAX_LENGTH, '…');
    }

    /**
     * Names of the linked records; without the right to read them, the numbers stay.
     *
     * @param list<mixed> $values
     *
     * @return array<string, string>
     */
    private function names(EntryField $field, array $values, AdminApiContext $context): array
    {
        $input = $field->input();
        if ($input === null) {
            return [];
        }
        $entity = \is_array($input['entity'] ?? null) ? $input['entity'] : ['type' => 'media', 'key' => 'id'];
        $wanted = [];
        foreach ($values as $value) {
            foreach (\is_array($value) ? $value : [$value] as $item) {
                if (\is_int($item) || \is_string($item)) {
                    $wanted[(string) $item] = $item;
                }
            }
        }
        $type = $this->entityTypes->get((string) $entity['type']);
        if ($wanted === [] || $type === null || !RegisteredRights::isAllowed($context, $type->rights())) {
            return [];
        }
        $names = [];
        foreach ($type->resolve(array_values($wanted), (string) $entity['key']) as $item) {
            $names[(string) $item->value] = $entity['key'] === 'number' ? $item->label . ' (' . $item->value . ')' : $item->label;
        }

        return $names;
    }
}
