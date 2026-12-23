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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\ContentType\FieldTypes;
use Nuevo5\AdminApi\Entity\ContentTypes;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Bundle\EmotionBundle\ComponentHandler\ContentTypeComponentHandler;

/**
 * Entries of other content types, shopping worlds and free text fields that select entries of a content type. The shop
 * leaves out selected entries that are gone, so nothing prevents deleting them.
 */
final class EntryUsageProvider implements UsageProvider
{
    /**
     * @param array<string, Type> $types all content types by the name in the API
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $recordType,
        private readonly string $name,
        private readonly array $types,
    ) {
    }

    public function recordType(): string
    {
        return $this->recordType;
    }

    public function usages(array $ids): array
    {
        $usages = [];
        $freeText = $this->freeTextFields();
        foreach ($ids as $id) {
            $found = [...$this->entries($id), ...$this->emotions($id), ...$this->freeTexts($id, $freeText)];
            if ($found !== []) {
                $usages[$id] = $found;
            }
        }

        return $usages;
    }

    /**
     * @return iterable<int, Usage>
     */
    private function entries(int $id): iterable
    {
        foreach ($this->types as $using => $type) {
            $conditions = [];
            $parameters = [];
            foreach ($type->getFields() as $field) {
                $kind = strtolower($field->getTypeName());
                if ($kind === strtolower($this->name) . FieldTypes::SINGLE) {
                    $conditions[] = 'e.' . ContentTypes::column($field->getName()) . ' = :id';
                    $parameters['id'] = (string) $id;
                } elseif ($kind === strtolower($this->name) . FieldTypes::LIST) {
                    $conditions[] = 'e.' . ContentTypes::column($field->getName()) . ' LIKE :listed';
                    $parameters['listed'] = '%|' . $id . '|%';
                }
            }
            if ($conditions === []) {
                continue;
            }
            $usage = $this->usage(
                $using,
                'FROM ' . ContentTypes::table($type) . ' e WHERE (' . implode(' OR ', $conditions) . ')' . ($using === $this->recordType ? ' AND e.id <> :self' : ''),
                'e.id',
                $parameters + ($using === $this->recordType ? ['self' => $id] : []),
                $type->getName()
            );
            if ($usage !== null) {
                yield $usage;
            }
        }
    }

    /**
     * @return iterable<int, Usage>
     */
    private function emotions(int $id): iterable
    {
        $usage = $this->usage(
            'emotion',
            "FROM s_library_component c
             INNER JOIN s_library_component_field f ON f.componentID = c.id AND f.name = 'ids'
             INNER JOIN s_library_component_field tf ON tf.componentID = c.id AND tf.name = 'content_type'
             INNER JOIN s_library_component_field mf ON mf.componentID = c.id AND mf.name = 'mode'
             INNER JOIN s_emotion_element_value v ON v.fieldID = f.id
             INNER JOIN s_emotion_element_value t ON t.elementID = v.elementID AND t.fieldID = tf.id AND t.value = :type
             INNER JOIN s_emotion_element_value m ON m.elementID = v.elementID AND m.fieldID = mf.id AND m.value = :mode
             INNER JOIN s_emotion_element l ON l.id = v.elementID
             INNER JOIN s_emotion e ON e.id = l.emotionID AND e.preview_id IS NULL
             WHERE c.x_type = 'emotion-components-content-type' AND CONCAT('|', v.value, '|') LIKE :listed",
            'e.id',
            ['type' => $this->name, 'mode' => (string) ContentTypeComponentHandler::MODE_SELECTED, 'listed' => '%|' . $id . '|%']
        );
        if ($usage !== null) {
            yield $usage;
        }
    }

    /**
     * @param list<array{table: string, column: string, label: string, id: int}> $fields
     *
     * @return iterable<int, Usage>
     */
    private function freeTexts(int $id, array $fields): iterable
    {
        foreach ($fields as $field) {
            $usage = $this->usage(
                'free-text-field-' . $field['id'],
                sprintf("FROM `%s` a WHERE CONCAT('|', a.`%s`, '|') LIKE :listed", $field['table'], $field['column']),
                'a.id',
                ['listed' => '%|' . $id . '|%'],
                $field['label']
            );
            if ($usage !== null) {
                yield $usage;
            }
        }
    }

    /**
     * Free text fields that select entries of the type.
     *
     * @return list<array{table: string, column: string, label: string, id: int}>
     */
    private function freeTextFields(): array
    {
        $fields = [];
        $rows = $this->connection->fetchAllAssociative('SELECT id, label, column_name, table_name FROM s_attribute_configuration WHERE entity = ? ORDER BY id', [$this->name]);
        foreach ($rows as $row) {
            $table = (string) $row['table_name'];
            $column = (string) $row['column_name'];
            // Not a join: the names there have another collation. The column can be missing, e.g. after a plugin was removed.
            $exists = $this->connection->fetchOne('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
            if ($exists !== false && preg_match('/^\w+_attributes$/D', $table) === 1 && preg_match('/^\w+$/D', $column) === 1) {
                $fields[] = ['table' => $table, 'column' => $column, 'label' => ((string) $row['label']) ?: $column, 'id' => (int) $row['id']];
            }
        }

        return $fields;
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function usage(string $type, string $from, string $column, array $parameters, ?string $label = null): ?Usage
    {
        $count = (int) $this->connection->fetchOne('SELECT COUNT(DISTINCT ' . $column . ') ' . $from, $parameters);
        if ($count === 0) {
            return null;
        }
        $examples = $this->connection->fetchFirstColumn('SELECT DISTINCT ' . $column . ' AS example ' . $from . ' ORDER BY example LIMIT ' . Usage::MAX_EXAMPLES, $parameters);

        return new Usage($type, $count, Usage::EFFECT_BREAKS, array_map(intval(...), $examples), $label);
    }
}
