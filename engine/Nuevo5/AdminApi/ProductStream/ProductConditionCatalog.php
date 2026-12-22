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

namespace Nuevo5\AdminApi\ProductStream;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ProductConditions;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;

/**
 * Conditions that select articles, with what they need from the database: the free text fields, the names of the
 * property groups and whether the chosen records exist. For every module that stores such conditions
 * (docs/backend/product-streams.md, "Bedingungseditor in anderen Modulen").
 */
final class ProductConditionCatalog
{
    private const ATTRIBUTE_TABLE = 's_articles_attributes';

    /**
     * Records a condition refers to: type => [parameter, query for existing ids]
     */
    private const REFERENCES = [
        'manufacturer' => ['manufacturerIds', 'SELECT id FROM s_articles_supplier WHERE id IN (?)'],
        'category' => ['categoryIds', 'SELECT id FROM s_categories WHERE id IN (?)'],
        'property' => ['valueIds', 'SELECT id FROM s_filter_values WHERE id IN (?) AND optionID = ?'],
    ];

    /**
     * @var array<string, array{type: string, shown: bool, label: string}>|null
     */
    private ?array $columns = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly CrudServiceInterface $crudService,
        private readonly AttributeForm $attributeForm,
    ) {
    }

    /**
     * What the condition editor of the client needs: the types with their parameters and the free text fields of
     * articles to choose from. "input" is the kind of value a field takes: text, number, date, datetime, boolean,
     * select (one of "options") or entity (record of the type "entity"; "multiple": the field holds a list
     * "|17|21|").
     *
     * @param mixed $locale locale of the backend user
     *
     * @return array{types: list<array{type: string, parameters: object, repeatedBy: string|null}>, attributeFields: list<array<string, mixed>>}
     */
    public function describe(mixed $locale): array
    {
        $described = array_column($this->attributeForm->describe(self::ATTRIBUTE_TABLE, $locale)['fields'], null, 'name');
        $fields = [];
        foreach ($this->columns() as $name => $column) {
            if (!$column['shown']) {
                continue;
            }
            $field = $described[$name] ?? array_change_key_case($described)[$name] ?? [];
            $input = match ($column['type']) {
                'integer', 'float' => 'number',
                'date', 'datetime', 'boolean' => $column['type'],
                default => match ($field['type'] ?? null) {
                    'select' => 'select',
                    'entity' => 'entity',
                    default => 'text',
                },
            };
            $fields[] = ['name' => $name, 'label' => $field['label'] ?? $column['label'], 'help' => $field['help'] ?? null, 'input' => $input]
                + ($input === 'select' ? ['options' => $field['options'] ?? []] : [])
                + ($input === 'entity' ? ['entity' => $field['entity'], 'multiple' => (bool) ($field['multiple'] ?? false)] : []);
        }

        return ['types' => ProductConditions::describe(), 'attributeFields' => $fields];
    }

    /**
     * Stored conditions as conditions of the API; the rest as unsupported, by the stored key.
     *
     * @return array{conditions: list<array<string, mixed>>, unsupported: array<string, mixed>}
     */
    public function read(?string $json): array
    {
        return $this->conditions()->fromStored($json);
    }

    /**
     * Checks the conditions of a request. Records must exist; those already stored stay valid, so that a stream can be
     * saved although a manufacturer is gone.
     *
     * @param list<array<string, mixed>> $stored conditions from read()
     *
     * @return array{conditions: list<array<string, mixed>>, errors: list<array{field: string, code: string}>}
     */
    public function check(mixed $input, array $stored = [], string $field = 'conditions'): array
    {
        $checked = $this->conditions()->check($input, $field);
        if ($checked['errors'] !== []) {
            return $checked;
        }
        foreach ($checked['conditions'] as $index => $condition) {
            if (!isset(self::REFERENCES[$condition['type']])) {
                continue;
            }
            [$parameter, $sql] = self::REFERENCES[$condition['type']];
            $known = [];
            foreach ($stored as $other) {
                if ($other['type'] === $condition['type'] && ($other['groupId'] ?? null) === ($condition['groupId'] ?? null)) {
                    $known = $other[$parameter];
                }
            }
            $new = array_values(array_diff($condition[$parameter], $known));
            if ($new === []) {
                continue;
            }
            $found = isset($condition['groupId'])
                ? $this->connection->fetchFirstColumn($sql, [$new, $condition['groupId']], [ArrayParameterType::INTEGER])
                : $this->connection->fetchFirstColumn($sql, [$new], [ArrayParameterType::INTEGER]);
            if (array_diff($new, array_map('intval', $found)) !== []) {
                $checked['errors'][] = ['field' => $field . '.' . $index . '.' . $parameter, 'code' => 'not_found'];
            }
        }

        return $checked;
    }

    /**
     * Checked conditions as JSON for the database, in the format of the Ext JS backend; null without any.
     *
     * @param list<array<string, mixed>> $conditions
     * @param array<string, mixed>       $unsupported from read(), to keep them
     */
    public function toStored(array $conditions, array $unsupported = []): ?string
    {
        $groupIds = array_column($conditions, 'groupId');
        $names = [];
        foreach ($groupIds === [] ? [] : $this->connection->fetchAllKeyValue('SELECT id, name FROM s_filter_options WHERE id IN (?)', [$groupIds], [ArrayParameterType::INTEGER]) as $id => $name) {
            $names[(int) $id] = (string) $name;
        }

        return $this->conditions()->toStored($conditions, $unsupported, $names);
    }

    private function conditions(): ProductConditions
    {
        return new ProductConditions(array_map(static fn (array $column): string => $column['type'], $this->columns()));
    }

    /**
     * Columns with free text fields by name in lower case. Those not shown in the backend are not offered, but may be
     * in stored conditions.
     *
     * @return array<string, array{type: string, shown: bool, label: string}>
     */
    private function columns(): array
    {
        if ($this->columns === null) {
            $this->columns = [];
            foreach ($this->crudService->getList(self::ATTRIBUTE_TABLE) as $column) {
                if ($column->isIdentifier()) {
                    continue;
                }
                $name = strtolower((string) $column->getColumnName());
                $label = (string) $column->getLabel();
                $this->columns[$name] = [
                    'type' => (string) $column->getColumnType(),
                    'shown' => (bool) $column->displayInBackend(),
                    'label' => $label !== '' ? $label : $name,
                ];
            }
        }

        return $this->columns;
    }
}
