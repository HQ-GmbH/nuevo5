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

use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks the settings of a content type sent by a client, without the database. The technical name of the type becomes
 * a table and the names of its fields become columns; both are fixed once they are stored.
 *
 * @phpstan-import-type Option from TypeDefinition
 * @phpstan-import-type Field from TypeDefinition
 * @phpstan-import-type Type from TypeDefinition
 *
 * @phpstan-type FieldError array{field: string, code: string}
 */
final class TypeInput
{
    /**
     * Without "-", which separates the name in the kinds of input "faq-field" and "faq-grid"
     */
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]*$/D';

    /**
     * The name is part of the table, the rights, the snippets and the addresses
     */
    public const NAME_LENGTH = 50;

    public const FIELD_NAME_LENGTH = 64;

    /**
     * More short texts do not fit into a row of the table
     */
    public const MAX_FIELDS = 60;

    public const MAX_OPTIONS = 500;

    public const ROBOTS = ['index,follow', 'index,nofollow', 'noindex,follow', 'noindex,nofollow'];

    private const KEYS = [
        'name', 'label', 'showInFrontend', 'menuIcon', 'menuPosition', 'menuParent', 'titleField', 'descriptionField', 'imageField', 'metaTitleField',
        'metaDescriptionField', 'urlTemplate', 'robots', 'fields',
    ];

    private const FIELD_KEYS = ['name', 'label', 'type', 'required', 'helpText', 'supportText', 'showListing', 'searchable', 'translatable', 'min', 'max', 'options'];

    private const VIEW_FIELDS = ['titleField', 'descriptionField', 'imageField', 'metaTitleField', 'metaDescriptionField'];

    private const TEXT_KINDS = [
        FieldType::KIND_TEXT, FieldType::KIND_LONG, FieldType::KIND_HTML, FieldType::KIND_CODE, FieldType::KIND_CHOICE, FieldType::KIND_INTEGER, FieldType::KIND_DATE,
    ];

    private const INTEGER_MIN = -2147483648;
    private const INTEGER_MAX = 2147483647;

    /**
     * @var list<FieldError>
     */
    private array $errors = [];

    /**
     * @param list<string> $typeNames   technical names of the content types
     * @param list<string> $menuParents entries of the menu a type can stand under
     */
    private function __construct(
        private readonly FieldTypes $types,
        private readonly array $typeNames,
        private readonly array $menuParents,
    ) {
    }

    /**
     * A setting that is not sent keeps its value; a new type starts with the values of the classic module.
     *
     * @param array<array-key, mixed> $body
     * @param Type|null               $stored      null for a new type
     * @param list<string>            $typeNames   technical names of the content types
     * @param list<string>            $menuParents entries of the menu a type can stand under
     *
     * @return array{type: Type, errors: list<FieldError>}
     */
    public static function read(array $body, ?array $stored, FieldTypes $types, array $typeNames, array $menuParents): array
    {
        $input = new self($types, $typeNames, $menuParents);
        $type = $input->type($body, $stored);

        return ['type' => $type, 'errors' => $input->errors];
    }

    /**
     * @param array<array-key, mixed> $body
     * @param Type|null               $stored
     *
     * @return Type
     */
    private function type(array $body, ?array $stored): array
    {
        $this->assertKeys($body, self::KEYS, '');
        $type = $stored ?? TypeDefinition::read('', []);

        if ($stored === null) {
            $type['name'] = $this->name($body['name'] ?? null);
        } elseif (\array_key_exists('name', $body) && $body['name'] !== $stored['name']) {
            $this->error('name', 'readOnly');
        }
        if (\array_key_exists('label', $body) || $stored === null) {
            // Also the address of the overview and a part of the ones of the entries
            $type['label'] = $this->text($body['label'] ?? null, 'label', 100, true);
        }
        $type['showInFrontend'] = $this->flag($body, 'showInFrontend', $type['showInFrontend'], '');

        if (\array_key_exists('menuIcon', $body)) {
            $icon = $this->text($body['menuIcon'], 'menuIcon', 255, true);
            if ($icon !== '' && $icon !== ($stored['menuIcon'] ?? null) && preg_match('/^[A-Za-z0-9_-]+( [A-Za-z0-9_-]+)*$/D', $icon) !== 1) {
                $this->error('menuIcon', 'invalid');
            }
            $type['menuIcon'] = $icon;
        }
        if (\array_key_exists('menuPosition', $body)) {
            $type['menuPosition'] = $this->integer($body['menuPosition'], 'menuPosition', -10000, 10000) ?? $type['menuPosition'];
        }
        $type['menuParent'] = $this->choice($body, 'menuParent', $type['menuParent'], $this->menuParents, $stored['menuParent'] ?? null);
        $type['robots'] = $this->choice($body, 'robots', $type['robots'], self::ROBOTS, $stored['robots'] ?? null);

        if (\array_key_exists('fields', $body) || $stored === null) {
            $type['fields'] = $this->fields($body['fields'] ?? null, $stored['fields'] ?? []);
        }

        $kinds = [];
        foreach ($type['fields'] as $field) {
            $kinds[$field['name']] = $this->types->get($field['type'], $this->typeNames);
        }
        foreach (self::VIEW_FIELDS as $view) {
            $type[$view] = $this->viewField($body, $view, $type[$view], $stored, $kinds);
            if ($type[$view] === null && $type['showInFrontend'] && !str_starts_with($view, 'meta')) {
                $this->error($view, 'required');
            }
        }
        if (\array_key_exists('urlTemplate', $body)) {
            $type['urlTemplate'] = $this->text($body['urlTemplate'], 'urlTemplate', 1000, $type['showInFrontend']) ?: TypeDefinition::DEFAULT_URL;
        }

        return $type;
    }

    private function name(mixed $name): string
    {
        if (!\is_string($name) || $name === '') {
            $this->error('name', $name === null || $name === '' ? 'required' : 'type');

            return '';
        }
        $code = match (true) {
            \strlen($name) > self::NAME_LENGTH => 'too_long',
            preg_match(self::NAME_PATTERN, $name) !== 1 => 'invalid',
            ReservedNames::isType($name) || \in_array($name, $this->types->reservedTypeNames(), true) => 'reserved',
            \in_array($name, array_map(strtolower(...), $this->typeNames), true) => 'taken',
            default => null,
        };
        if ($code !== null) {
            $this->error('name', $code);
        }

        return $name;
    }

    /**
     * @param list<Field> $stored
     *
     * @return list<Field>
     */
    private function fields(mixed $input, array $stored): array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            $this->error('fields', $input === null ? 'required' : 'type');

            return [];
        }
        if ($input === []) {
            $this->error('fields', 'required');
        }
        if (\count($input) > max(self::MAX_FIELDS, \count($stored))) {
            $this->error('fields', 'too_many');

            return [];
        }
        $before = array_column($stored, null, 'name');
        $fields = [];
        $names = [];
        $labels = [];
        foreach ($input as $index => $row) {
            $prefix = 'fields.' . $index;
            if (!\is_array($row)) {
                $this->error($prefix, 'type');
                continue;
            }
            $name = \is_string($row['name'] ?? null) ? $row['name'] : '';
            $field = $this->field($row, $before[$name] ?? null, $prefix . '.');
            if ($name !== '' && isset($names[strtolower($name)])) {
                $this->error($prefix . '.name', 'duplicate');
            }
            $names[strtolower($name)] = true;
            // Two fields with one label look the same in the form; definitions that have them can still be saved
            $label = mb_strtolower($field['label']);
            if ($label !== '' && isset($labels[$label]) && ($before[$name]['label'] ?? null) !== $field['label']) {
                $this->error($prefix . '.label', 'duplicate');
            }
            $labels[$label] = true;
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * @param array<array-key, mixed> $row
     * @param Field|null              $stored
     *
     * @return Field
     */
    private function field(array $row, ?array $stored, string $prefix): array
    {
        $this->assertKeys($row, self::FIELD_KEYS, $prefix);
        $field = $stored ?? [
            'name' => $this->fieldName($row['name'] ?? null, $prefix . 'name'),
            'label' => '', 'type' => 'text', 'required' => false, 'helpText' => '', 'supportText' => '', 'showListing' => true, 'searchable' => true,
            'translatable' => true, 'min' => null, 'max' => null, 'options' => [],
        ];
        if (\array_key_exists('label', $row) || $stored === null) {
            $field['label'] = $this->text($row['label'] ?? null, $prefix . 'label', 255, true);
        }
        if (\array_key_exists('type', $row)) {
            $name = $row['type'];
            if (!\is_string($name) || ($name !== ($stored['type'] ?? null) && !$this->isOffered($name))) {
                $this->error($prefix . 'type', \is_string($name) ? 'option' : 'type');
            } else {
                $field['type'] = $name;
            }
        }
        $type = $this->types->get($field['type'], $this->typeNames);
        foreach (['helpText' => 5000, 'supportText' => 500] as $name => $length) {
            if (\array_key_exists($name, $row)) {
                $field[$name] = $this->text($row[$name], $prefix . $name, $length, false);
            }
        }
        foreach (['required', 'showListing', 'searchable', 'translatable'] as $name) {
            $field[$name] = $this->flag($row, $name, $field[$name], $prefix);
        }
        if ($type->isLink()) {
            // The list and the search would show and compare the numbers of the records
            $field['showListing'] = false;
            $field['searchable'] = false;
        }

        $isNumber = $type->kind === FieldType::KIND_INTEGER;
        $isUnknown = $type->kind === FieldType::KIND_OTHER && $field['type'] === ($stored['type'] ?? null);
        foreach (['min', 'max'] as $name) {
            if ($isUnknown && ($row[$name] ?? $field[$name]) === $field[$name]) {
                // Only the plugin knows what its limits mean, they stay
                continue;
            }
            if (!$isNumber) {
                if (($row[$name] ?? null) !== null) {
                    $this->error($prefix . $name, 'unsupported');
                }
                $field[$name] = null;
            } elseif (\array_key_exists($name, $row)) {
                $field[$name] = $row[$name] === null ? null : $this->integer($row[$name], $prefix . $name, self::INTEGER_MIN, self::INTEGER_MAX);
            }
        }
        if ($field['min'] !== null && $field['max'] !== null && $field['min'] > $field['max']) {
            $this->error($prefix . 'max', 'order');
        }

        if ($type->kind === FieldType::KIND_CHOICE) {
            if (\array_key_exists('options', $row)) {
                $field['options'] = $this->options($row['options'], $prefix . 'options');
            }
            if ($field['options'] === []) {
                $this->error($prefix . 'options', 'required');
            }
        } elseif ($type->kind !== FieldType::KIND_OTHER) {
            if (($row['options'] ?? []) !== []) {
                $this->error($prefix . 'options', 'unsupported');
            }
            $field['options'] = [];
        }

        return $field;
    }

    private function fieldName(mixed $name, string $path): string
    {
        if (!\is_string($name) || $name === '') {
            $this->error($path, $name === null || $name === '' ? 'required' : 'type');

            return '';
        }
        $code = match (true) {
            \strlen($name) > self::FIELD_NAME_LENGTH => 'too_long',
            preg_match(self::NAME_PATTERN, $name) !== 1 => 'invalid',
            ReservedNames::isField($name) => 'reserved',
            default => null,
        };
        if ($code !== null) {
            $this->error($path, $code);
        }

        return $name;
    }

    /**
     * @return list<Option>
     */
    private function options(mixed $input, string $path): array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            $this->error($path, 'type');

            return [];
        }
        if (\count($input) > self::MAX_OPTIONS) {
            $this->error($path, 'too_many');

            return [];
        }
        $options = [];
        $seen = [];
        foreach ($input as $index => $option) {
            $prefix = $path . '.' . $index;
            if (!\is_array($option)) {
                $this->error($prefix, 'type');
                continue;
            }
            $this->assertKeys($option, ['value', 'label'], $prefix . '.');
            $value = $this->text($option['value'] ?? null, $prefix . '.value', ValueConversion::SHORT_TEXT, true);
            $label = $this->text($option['label'] ?? null, $prefix . '.label', 1000, true);
            if ($value !== '' && isset($seen['v' . $value])) {
                $this->error($prefix . '.value', 'duplicate');
            }
            $seen['v' . $value] = true;
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }

    /**
     * Field that is the title, the text or the picture of an entry in the shop.
     *
     * @param array<array-key, mixed>  $body
     * @param Type|null                $stored
     * @param array<string, FieldType> $kinds  by the name of the field
     */
    private function viewField(array $body, string $view, ?string $current, ?array $stored, array $kinds): ?string
    {
        $value = \array_key_exists($view, $body) ? $body[$view] : $current;
        if ($value === null || $value === '') {
            return null;
        }
        if (!\is_string($value)) {
            $this->error($view, 'type');

            return null;
        }
        if (!isset($kinds[$value])) {
            $this->error($view, 'option');

            return $value;
        }
        if ($view === 'imageField') {
            $suits = $kinds[$value]->target === 'media';
        } else {
            $suits = \in_array($kinds[$value]->kind, self::TEXT_KINDS, true);
        }
        if (!$suits) {
            // A combination a plugin or the classic module made stays possible as long as nobody touches it
            $before = array_column($stored['fields'] ?? [], 'type', 'name')[$value] ?? null;
            if ($value !== ($stored[$view] ?? null) || $before !== $kinds[$value]->name) {
                $this->error($view, 'unsuitable');
            }
        }

        return $value;
    }

    private function isOffered(string $name): bool
    {
        foreach ($this->types->all($this->typeNames) as $type) {
            if ($type->name === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $body
     * @param list<string>            $allowed
     */
    private function choice(array $body, string $name, string $current, array $allowed, ?string $stored): string
    {
        if (!\array_key_exists($name, $body)) {
            return $current;
        }
        $value = $body[$name];
        if (!\is_string($value)) {
            $this->error($name, 'type');

            return $current;
        }
        if ($value !== $stored && !\in_array($value, $allowed, true)) {
            $this->error($name, 'option');

            return $current;
        }

        return $value;
    }

    private function text(mixed $value, string $path, int $maxLength, bool $required): string
    {
        if ($value !== null && !\is_string($value)) {
            $this->error($path, 'type');

            return '';
        }
        $value = trim((string) $value);
        $code = match (true) {
            $value === '' => $required ? 'required' : null,
            mb_strlen($value) > $maxLength => 'too_long',
            !TranslationStore::isStorable($value) => 'characters',
            default => null,
        };
        if ($code !== null) {
            $this->error($path, $code);
        }

        return $value;
    }

    private function integer(mixed $value, string $path, int $min, int $max): ?int
    {
        if (!\is_int($value)) {
            $this->error($path, $value === null ? 'required' : 'type');

            return null;
        }
        if ($value < $min || $value > $max) {
            $this->error($path, $value < $min ? 'min' : 'max');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function flag(array $body, string $name, bool $current, string $prefix): bool
    {
        if (!\array_key_exists($name, $body)) {
            return $current;
        }
        if (!\is_bool($body[$name])) {
            $this->error($prefix . $name, 'type');

            return $current;
        }

        return $body[$name];
    }

    /**
     * @param array<array-key, mixed> $body
     * @param list<string>            $allowed
     */
    private function assertKeys(array $body, array $allowed, string $prefix): void
    {
        foreach (array_keys($body) as $key) {
            if (!\in_array((string) $key, $allowed, true)) {
                $this->error($prefix . $key, 'unknown');
            }
        }
    }

    private function error(string $field, string $code): void
    {
        $this->errors[] = ['field' => $field, 'code' => $code];
    }
}
