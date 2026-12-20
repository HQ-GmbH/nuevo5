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

namespace Nuevo5\AdminApi\Form;

use Shopware\Bundle\AttributeBundle\Service\ConfigurationStruct;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\AttributeBundle\Service\DataLoaderInterface;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Bundle\AttributeBundle\Service\TableMappingInterface;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;

/**
 * Free text fields of a record (step C2c, used by the modules of C3): describes the fields of an attribute table,
 * reads and checks their values and stores them with the DataPersister of the AttributeBundle, like the attribute
 * form of the Ext JS backend (Shopware.attribute.Form, Shopware_Controllers_Backend_AttributeData).
 *
 * Values in the Admin API: text as string, booleans as bool, numbers as int or float, dates "YYYY-MM-DD", dates
 * with time "YYYY-MM-DD HH:MM:SS"; null for an empty field (except booleans).
 */
final class AttributeForm
{
    public const TABLE_PATTERN = '/^s_[a-z0-9_]{1,60}_attributes$/';

    public function __construct(
        private readonly TableMappingInterface $tableMapping,
        private readonly CrudServiceInterface $crudService,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly DataLoaderInterface $dataLoader,
        private readonly DataPersisterInterface $dataPersister,
    ) {
    }

    public function isAttributeTable(string $table): bool
    {
        return preg_match(self::TABLE_PATTERN, $table) === 1 && $this->tableMapping->isAttributeTable($table);
    }

    /**
     * Fields shown in the backend, in the order of the free text field management, with labels in the language
     * of the user (snippets of the namespace backend/attribute_columns first, as AttributeData::translateColumns).
     * $locale is the locale of the backend user (identity of the session); other values use the default locale.
     *
     * @return array{fields: list<array<string, mixed>>, unsupported: list<array{name: string, label: string, reason: string}>}
     */
    public function describe(string $table, mixed $locale): array
    {
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
        }
        $snippets = $this->snippets->getNamespace('backend/attribute_columns');

        // getList sorts by position, then by column name (natural order)
        $columns = array_filter(
            $this->crudService->getList($table),
            static fn (ConfigurationStruct $column): bool => !$column->isIdentifier() && $column->isConfigured() && $column->displayInBackend()
        );

        $fields = [];
        $unsupported = [];
        foreach ($columns as $column) {
            $key = $table . '_' . $column->getColumnName() . '_';
            $options = [];
            foreach (AttributeFieldMapper::options($column->getArrayStore()) as $option) {
                $snippet = $snippets->get(sprintf('%soptions_store_%s', $key, strtolower($option['value'])));
                $options[] = ['value' => $option['value'], 'label' => \is_string($snippet) && $snippet !== '' ? $snippet : $option['label']];
            }
            $mapped = AttributeFieldMapper::map([
                'name' => (string) $column->getColumnName(),
                'type' => (string) $column->getColumnType(),
                'label' => self::text($snippets->get($key . 'label')) ?? self::text($column->getLabel()),
                'helpText' => self::text($snippets->get($key . 'helpText')) ?? self::text($column->getHelpText()),
                'supportText' => self::text($snippets->get($key . 'supportText')) ?? self::text($column->getSupportText()),
                'readonly' => $column->isReadonly(),
                'translatable' => (bool) $column->isTranslatable(),
                'defaultValue' => $column->getDefaultValue(),
                'options' => $options,
            ]);
            if (isset($mapped['field'])) {
                $fields[] = $mapped['field'];
            } else {
                $unsupported[] = $mapped['unsupported'];
            }
        }

        return ['fields' => $fields, 'unsupported' => $unsupported];
    }

    /**
     * Stored values of the given fields; fields without a stored row are null (booleans false).
     *
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    public function values(string $table, int $foreignKey, array $fields): array
    {
        $row = $this->dataLoader->load($table, $foreignKey);
        $values = [];
        foreach ($fields as $field) {
            $name = (string) $field['name'];
            $values[$name] = self::fromDatabase((string) $field['type'], $row[$name] ?? null);
        }

        return $values;
    }

    /**
     * Checks the values sent by a client. Fields that are not sent keep their value; read-only fields and fields
     * that are not described (unknown, unsupported type) are refused.
     *
     * @param list<array<string, mixed>> $fields
     *
     * @return array{values: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    public function validate(array $fields, mixed $input, string $errorPrefix = 'attributes.'): array
    {
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            return ['values' => [], 'errors' => [['field' => rtrim($errorPrefix, '.'), 'code' => 'type']]];
        }

        $byName = [];
        foreach ($fields as $field) {
            $byName[(string) $field['name']] = $field;
        }

        $values = [];
        $errors = [];
        foreach ($input as $name => $value) {
            $name = (string) $name;
            $field = $byName[$name] ?? null;
            if ($field === null) {
                $errors[] = ['field' => $errorPrefix . $name, 'code' => 'unknown'];
                continue;
            }
            if (($field['readOnly'] ?? false) === true) {
                $errors[] = ['field' => $errorPrefix . $name, 'code' => 'readOnly'];
                continue;
            }
            if ($value === null && $field['type'] !== ConfigFieldMapper::TYPE_BOOLEAN) {
                $values[$name] = null;
                continue;
            }
            $result = FieldValidator::validate($field, $value, false);
            if (isset($result['error'])) {
                $errors[] = ['field' => $errorPrefix . $name, 'code' => $result['error']];
                continue;
            }
            $values[$name] = $result['value'];
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Stores checked values (from validate()).
     *
     * @param array<string, mixed> $values
     */
    public function persist(string $table, int $foreignKey, array $values): void
    {
        $data = array_map(static fn (mixed $value): mixed => \is_bool($value) ? (int) $value : $value, $values);
        // Also creates the row if it is missing, as the Ext JS backend does
        $this->dataPersister->persist($data, $table, $foreignKey);
    }

    /**
     * Value of a column as stored, in the form of the Admin API (see above); also used by lists (C3c13).
     */
    public static function fromDatabase(string $type, mixed $value): mixed
    {
        if ($type === ConfigFieldMapper::TYPE_BOOLEAN) {
            return $value !== null && (bool) $value;
        }
        if ($value === null) {
            return null;
        }

        return match ($type) {
            ConfigFieldMapper::TYPE_INTEGER => (int) $value,
            ConfigFieldMapper::TYPE_FLOAT => (float) $value,
            ConfigFieldMapper::TYPE_DATE => self::date((string) $value, 'Y-m-d'),
            ConfigFieldMapper::TYPE_DATETIME => self::date((string) $value, 'Y-m-d H:i:s'),
            default => \is_scalar($value) ? (string) $value : null,
        };
    }

    private static function date(string $value, string $format): ?string
    {
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        $timestamp = strtotime($value);

        return $timestamp === false ? null : date($format, $timestamp);
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }
}
