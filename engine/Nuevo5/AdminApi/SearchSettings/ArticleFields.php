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

namespace Nuevo5\AdminApi\SearchSettings;

use Nuevo5\AdminApi\ProductStream\ProductConditionCatalog;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface as Type;

/**
 * Free text fields of articles for filters and sortings. The shop puts their names into SQL, so only columns of
 * s_articles_attributes are accepted.
 */
final class ArticleFields
{
    /**
     * @var array<string, array{name: string, type: string, label: string}>|null
     */
    private ?array $columns = null;

    public function __construct(
        private readonly CrudServiceInterface $crudService,
        private readonly ProductConditionCatalog $catalog,
    ) {
    }

    /**
     * Name of the column for each name in lower case.
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        return array_map(static fn (array $column): string => $column['name'], $this->columns());
    }

    /**
     * Label for each column.
     *
     * @return array<string, string>
     */
    public function labels(): array
    {
        return array_column($this->columns(), 'label', 'name');
    }

    /**
     * Ways to show a filter that fit the type of the column; empty if there is no such column.
     *
     * @return list<string>
     */
    public function modes(string $field): array
    {
        return self::modesOf($this->columns()[strtolower($field)]['type'] ?? null);
    }

    /**
     * Fields for the forms: name, label, help, kind of input and modes. "entity": the field holds ids of records, which
     * the shop shows as numbers.
     *
     * @param mixed $locale locale of the backend user
     *
     * @return list<array{name: string, label: string, help: string|null, input: string, modes: list<string>}>
     */
    public function describe(mixed $locale): array
    {
        $fields = [];
        foreach ($this->catalog->describe($locale)['attributeFields'] as $field) {
            $column = $this->columns()[strtolower((string) $field['name'])] ?? null;
            if ($column !== null) {
                $fields[] = [
                    'name' => $column['name'],
                    'label' => (string) $field['label'],
                    'help' => $field['help'] !== null ? (string) $field['help'] : null,
                    'input' => (string) $field['input'],
                    'modes' => self::modesOf($column['type']),
                ];
            }
        }

        return $fields;
    }

    /**
     * @return list<string>
     */
    private static function modesOf(?string $type): array
    {
        return match ($type) {
            null => [],
            Type::TYPE_BOOLEAN => ['boolean'],
            Type::TYPE_INTEGER, Type::TYPE_FLOAT, Type::TYPE_DATE, Type::TYPE_DATETIME => FacetDefinition::MODES,
            default => array_values(array_diff(FacetDefinition::MODES, ['range'])),
        };
    }

    /**
     * @return array<string, array{name: string, type: string, label: string}> by name in lower case
     */
    private function columns(): array
    {
        if ($this->columns === null) {
            $this->columns = [];
            foreach ($this->crudService->getList('s_articles_attributes') as $column) {
                $name = (string) $column->getColumnName();
                if (!$column->isIdentifier() && preg_match('/^\w+$/D', $name) === 1) {
                    $label = (string) $column->getLabel();
                    $this->columns[strtolower($name)] = ['name' => $name, 'type' => (string) $column->getColumnType(), 'label' => $label !== '' ? $label : $name];
                }
            }
        }

        return $this->columns;
    }
}
