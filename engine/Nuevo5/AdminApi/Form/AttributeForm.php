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

use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\AttributeBundle\Service\ConfigurationStruct;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\AttributeBundle\Service\DataLoaderInterface;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Bundle\AttributeBundle\Service\TableMappingInterface;
use Shopware\Models\Media\Media;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;

/**
 * Free text fields of a record (step C2c, used by the modules of C3): describes the fields of an attribute table,
 * reads and checks their values and stores them with the DataPersister of the AttributeBundle, like the attribute
 * form of the Ext JS backend (Shopware.attribute.Form, Shopware_Controllers_Backend_AttributeData).
 *
 * Values in the Admin API: text as string, booleans as bool, numbers as int or float, dates "YYYY-MM-DD", dates
 * with time "YYYY-MM-DD HH:MM:SS"; null for an empty field (except booleans). Fields that select records: the id, the
 * order number of an article or a list of them.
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
        private readonly EntityTypeRegistry $entityTypes,
        private readonly RecordFieldChecker $recordChecker,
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
                'selection' => $this->selection($column),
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
            $values[$name] = self::fromDatabase((string) $field['type'], $row[$name] ?? null, $field);
        }

        return $values;
    }

    /**
     * Checks the values sent by a client. Fields that are not sent keep their value; read-only fields and fields
     * that are not described (unknown, unsupported type) are refused.
     *
     * Fields that select records: the records must exist and the user must be allowed to select them. Values the
     * record already contains stay valid, for that the caller names the record ($table, $foreignKey; 0: there
     * is none, as for an order without a delivery address).
     *
     * @param list<array<string, mixed>> $fields
     *
     * @return array{values: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    public function validate(array $fields, mixed $input, string $errorPrefix = 'attributes.', ?string $table = null, ?int $foreignKey = null, ?AdminApiContext $context = null): array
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
            $error = $result['error'] ?? null;
            if ($field['type'] === ConfigFieldMapper::TYPE_MEDIA || $field['type'] === ConfigFieldMapper::TYPE_ENTITY) {
                $stored = $table !== null && $foreignKey !== null && $foreignKey > 0 ? $this->values($table, $foreignKey, [$field])[$name] : null;
                if ($value === $stored) {
                    // Not changed, so the column keeps what it has
                    continue;
                }
                $error ??= $this->recordChecker->check($field, $result['value'] ?? null, $stored, $context);
            }
            if ($error !== null) {
                $errors[] = ['field' => $errorPrefix . $name, 'code' => $error];
                continue;
            }
            $values[$name] = $result['value'] ?? null;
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
        $data = array_map(self::toDatabase(...), $values);
        // Also creates the row if it is missing, as the Ext JS backend does
        $this->dataPersister->persist($data, $table, $foreignKey);
    }

    /**
     * Checked value as the Ext JS backend stores it: booleans as 0 or 1, lists as "|17|21|", empty lists as null.
     */
    public static function toDatabase(mixed $value): mixed
    {
        if (\is_array($value)) {
            return $value !== [] ? '|' . implode('|', array_map(static fn (mixed $item): string => \is_scalar($item) ? (string) $item : '', $value)) . '|' : null;
        }

        return \is_bool($value) ? (int) $value : $value;
    }

    /**
     * Value of a column as stored, in the form of the Admin API (see above); also used by lists (C3c13).
     *
     * @param array<string, mixed> $field description of the field, needed for fields that select media or records
     */
    public static function fromDatabase(string $type, mixed $value, array $field = []): mixed
    {
        if ($type === ConfigFieldMapper::TYPE_MEDIA || $type === ConfigFieldMapper::TYPE_ENTITY) {
            return ConfigValueFormat::records($value, $field);
        }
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

    /**
     * What a selection field selects. Articles and variants are stored with their order number, other records with
     * their id, as the fields of the Ext JS backend do.
     *
     * @return 'media'|array{type: string, key: 'id'|'number'}|null
     */
    private function selection(ConfigurationStruct $column): string|array|null
    {
        $entity = ltrim((string) $column->getEntity(), '\\');
        if ($entity === '' || !\in_array($column->getColumnType(), [AttributeFieldMapper::SINGLE_SELECTION, AttributeFieldMapper::MULTI_SELECTION], true)) {
            return null;
        }
        if (strcasecmp($entity, Media::class) === 0) {
            return 'media';
        }
        $type = $this->entityTypes->forModel($entity);
        if ($type === null) {
            return null;
        }

        return ['type' => $type->name(), 'key' => \in_array($type->name(), ['article', 'variant'], true) ? 'number' : 'id'];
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
