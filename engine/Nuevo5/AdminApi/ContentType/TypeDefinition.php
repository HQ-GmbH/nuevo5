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

/**
 * Reads and writes the definition of a content type (s_content_types.config, JSON). Settings the page does not know,
 * e.g. of a plugin, stay as they are, and so do groups of fields: the page shows one list.
 *
 * @phpstan-type Option array{value: string, label: string}
 * @phpstan-type Field array{name: string, label: string, type: string, required: bool, helpText: string, supportText: string, showListing: bool, searchable: bool, translatable: bool, min: int|null, max: int|null, options: list<Option>}
 * @phpstan-type Type array{name: string, label: string, showInFrontend: bool, menuIcon: string, menuPosition: int, menuParent: string, titleField: string|null, descriptionField: string|null, imageField: string|null, metaTitleField: string|null, metaDescriptionField: string|null, urlTemplate: string, robots: string, fields: list<Field>}
 */
final class TypeDefinition
{
    public const DEFAULT_ICON = 'sprite-application-block';
    public const DEFAULT_PARENT = 'Content';
    public const DEFAULT_POSITION = 200;
    public const DEFAULT_URL = '{$type.name}/{$item[$type.viewTitleFieldName]}';
    public const DEFAULT_ROBOTS = 'index,follow';

    /**
     * Field of the API => key of the definition
     */
    private const VIEW_FIELDS = [
        'titleField' => 'viewTitleFieldName',
        'descriptionField' => 'viewDescriptionFieldName',
        'imageField' => 'viewImageFieldName',
        'metaTitleField' => 'viewMetaTitleFieldName',
        'metaDescriptionField' => 'viewMetaDescriptionFieldName',
    ];

    private const NEW_FIELD = [
        'name' => '', 'type' => 'text', 'label' => '', 'showListing' => false, 'searchAble' => true, 'translatable' => false, 'helpText' => '',
        'description' => '', 'custom' => [], 'options' => [], 'flags' => [], 'store' => null, 'required' => false,
    ];

    /**
     * @param array<array-key, mixed> $config
     *
     * @return Type
     */
    public static function read(string $name, array $config): array
    {
        $fields = [];
        foreach (self::groups($config) as $group) {
            foreach ($group['fields'] as $field) {
                $fields[] = self::field($field);
            }
        }
        $view = static function (string $key) use ($config): ?string {
            $value = $config[$key] ?? null;

            return \is_string($value) && $value !== '' ? $value : null;
        };

        return [
            'name' => $name,
            'label' => self::string($config['name'] ?? null) ?: $name,
            'showInFrontend' => (bool) ($config['showInFrontend'] ?? false),
            'menuIcon' => self::string($config['menuIcon'] ?? null) ?: self::DEFAULT_ICON,
            'menuPosition' => \is_scalar($config['menuPosition'] ?? null) ? (int) $config['menuPosition'] : self::DEFAULT_POSITION,
            'menuParent' => self::string($config['menuParent'] ?? null) ?: self::DEFAULT_PARENT,
            'titleField' => $view('viewTitleFieldName'),
            'descriptionField' => $view('viewDescriptionFieldName'),
            'imageField' => $view('viewImageFieldName'),
            'metaTitleField' => $view('viewMetaTitleFieldName'),
            'metaDescriptionField' => $view('viewMetaDescriptionFieldName'),
            'urlTemplate' => self::string($config['seoUrlTemplate'] ?? null) ?: self::DEFAULT_URL,
            'robots' => self::string($config['seoRobots'] ?? null) ?: self::DEFAULT_ROBOTS,
            'fields' => $fields,
        ];
    }

    /**
     * @param Type                    $type
     * @param array<array-key, mixed> $config stored definition, [] for a new type
     *
     * @return array<array-key, mixed>
     */
    public static function write(array $type, array $config): array
    {
        $groups = self::groups($config);
        $stored = [];
        $groupOf = [];
        foreach ($groups as $index => $group) {
            foreach ($group['fields'] as $field) {
                $name = self::string($field['name'] ?? null);
                $stored[$name] = $field;
                $groupOf[$name] = $index;
            }
            $groups[$index]['fields'] = [];
        }
        if ($groups === []) {
            $groups = [['label' => null, 'fields' => [], 'options' => []]];
        }

        $all = [];
        $current = 0;
        foreach ($type['fields'] as $field) {
            // A new field belongs to the group of the field above it
            $current = $groupOf[$field['name']] ?? $current;
            $written = self::writeField($field, $stored[$field['name']] ?? []);
            $groups[$current]['fields'][] = $written;
            $all[] = $written;
        }

        $config['internalName'] = $type['name'];
        $config['name'] = $type['label'];
        $config['fields'] = $all;
        $config['fieldSets'] = $groups;
        $config['menuIcon'] = $type['menuIcon'];
        $config['menuPosition'] = $type['menuPosition'];
        $config['menuParent'] = $type['menuParent'];
        $config += ['source' => null, 'custom' => null];
        $config['showInFrontend'] = $type['showInFrontend'];
        foreach (self::VIEW_FIELDS as $name => $key) {
            // Never null: the core reads these settings as text
            $config[$key] = $type[$name] ?? '';
        }
        $config['seoUrlTemplate'] = $type['urlTemplate'];
        $config['seoRobots'] = $type['robots'];

        return $config;
    }

    /**
     * Groups of the form of an entry with the names of their fields. A group without a label has the label "".
     *
     * @param array<array-key, mixed> $config
     *
     * @return list<array{label: string, fields: list<string>}>
     */
    public static function sections(array $config): array
    {
        return array_map(static fn (array $group): array => [
            'label' => self::string($group['label']),
            'fields' => array_map(static fn (array $field): string => self::string($field['name'] ?? null), $group['fields']),
        ], self::groups($config));
    }

    /**
     * Choices of a field with a fixed list. [] also for the name of a store of the classic backend: only Ext JS knows its
     * records.
     *
     * @param mixed ...$stores where a definition can have them; the first list counts
     *
     * @return list<Option>
     */
    public static function choices(mixed ...$stores): array
    {
        $options = [];
        $store = array_values(array_filter($stores, is_array(...)))[0] ?? [];
        foreach ($store as $option) {
            if (\is_array($option) && \is_scalar($option['id'] ?? null)) {
                $label = $option['name'] ?? null;
                // Choices of a plugin can have one text per language
                if (\is_array($label)) {
                    $label = $label['de_DE'] ?? $label['en_GB'] ?? reset($label);
                }
                $options[] = ['value' => (string) $option['id'], 'label' => \is_scalar($label) ? (string) $label : (string) $option['id']];
            }
        }

        return $options;
    }

    /**
     * @param array<array-key, mixed> $field
     *
     * @return Field
     */
    private static function field(array $field): array
    {
        $settings = \is_array($field['options'] ?? null) ? $field['options'] : [];
        $number = static fn (string $key): ?int => is_numeric($settings[$key] ?? null) ? (int) $settings[$key] : null;

        return [
            'name' => self::string($field['name'] ?? null),
            'label' => self::string($field['label'] ?? null),
            'type' => self::string($field['type'] ?? null) ?: 'text',
            'required' => (bool) ($field['required'] ?? false),
            'helpText' => self::string($field['helpText'] ?? null),
            'supportText' => self::string($field['description'] ?? null),
            'showListing' => (bool) ($field['showListing'] ?? false),
            'searchable' => (bool) ($field['searchAble'] ?? true),
            'translatable' => (bool) ($field['translatable'] ?? false),
            'min' => $number('minValue'),
            'max' => $number('maxValue'),
            'options' => self::choices($settings['store'] ?? null, $field['store'] ?? null),
        ];
    }

    /**
     * @param Field                   $field
     * @param array<array-key, mixed> $stored
     *
     * @return array<array-key, mixed>
     */
    private static function writeField(array $field, array $stored): array
    {
        $before = $stored !== [] ? self::field($stored) : null;
        $written = $stored + self::NEW_FIELD;
        $written['name'] = $field['name'];
        $written['type'] = $field['type'];
        $written['label'] = $field['label'];
        $written['showListing'] = $field['showListing'];
        $written['searchAble'] = $field['searchable'];
        $written['translatable'] = $field['translatable'];
        $written['helpText'] = $field['helpText'];
        $written['description'] = $field['supportText'];
        $written['required'] = $field['required'];

        $settings = \is_array($written['options']) ? $written['options'] : [];
        foreach (['minValue' => 'min', 'maxValue' => 'max'] as $key => $name) {
            $limit = $field[$name];
            if ($limit === ($before[$name] ?? null)) {
                continue;
            }
            if ($limit !== null) {
                $settings[$key] = $limit;
            } else {
                unset($settings[$key]);
            }
        }
        if ($field['options'] !== ($before['options'] ?? [])) {
            unset($settings['store']);
            $written['store'] = null;
            if ($field['options'] !== []) {
                $settings['store'] = array_map(static fn (array $option): array => ['id' => $option['value'], 'name' => $option['label']], $field['options']);
            }
        }
        $written['options'] = $settings;

        return $written;
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return list<array{label: mixed, fields: list<array<array-key, mixed>>, options: mixed, ...}>
     */
    private static function groups(array $config): array
    {
        $groups = [];
        foreach (\is_array($config['fieldSets'] ?? null) ? $config['fieldSets'] : [] as $group) {
            if (\is_array($group)) {
                $fields = \is_array($group['fields'] ?? null) ? array_values(array_filter($group['fields'], is_array(...))) : [];
                $groups[] = ['fields' => $fields] + $group + ['label' => null, 'options' => []];
            }
        }

        return $groups;
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
