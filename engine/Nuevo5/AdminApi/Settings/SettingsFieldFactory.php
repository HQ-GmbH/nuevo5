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

namespace Nuevo5\AdminApi\Settings;

use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\ConfigValueFormat;
use Nuevo5\Components\Config\SecretSetting;
use Shopware_Components_Snippet_Manager;

/**
 * Turns the elements of a settings form into fields of the new backend: as ConfigFieldMapper does for plugins, plus
 * the named stores and widgets of the core, translated options and the FormDescription of the form.
 *
 * @phpstan-type Element array{name: string, type: string, label: string, description: string, required: bool, scope: int, value: mixed, options: array<string, mixed>}
 */
final class SettingsFieldFactory
{
    /**
     * Ext JS widgets of the core ("config-element-<type>"), as type and options of a normal element
     */
    private const WIDGETS = [
        'custom-sorting-selection' => ['type' => 'select', 'options' => ['store' => 'base.CustomSorting']],
        'custom-sorting-grid' => ['type' => 'select', 'options' => ['store' => 'base.CustomSorting', 'multiSelect' => true]],
        'custom-facet-grid' => ['type' => 'select', 'options' => ['store' => 'base.CustomFacet', 'multiSelect' => true]],
        'product-box-layout-select' => ['type' => 'select', 'options' => ['store' => 'base.ProductBoxLayout']],
    ];

    /**
     * Widgets that store their list as "|1|2|"
     */
    private const PIPE_LISTS = ['custom-sorting-grid', 'custom-facet-grid'];

    /**
     * Elements that store text whatever is typed in
     */
    private const TEXT_ELEMENTS = ['text', 'textfield', 'textarea'];

    /**
     * Keys of a FormDescription that become part of the field without a change
     */
    private const FIELD_KEYS = ['label', 'help', 'group', 'min', 'max', 'maxLength', 'visibleWhen', 'requiredWhen', 'confirm', 'confirmValue', 'followUp', 'preview'];

    /**
     * @param iterable<SettingsOptionSource> $sources
     */
    public function __construct(private readonly iterable $sources, private readonly Shopware_Components_Snippet_Manager $snippets)
    {
    }

    /**
     * Null for elements that are never shown (option "hidden").
     *
     * @param Element              $element
     * @param array<string, mixed> $description of the field, see FormDescription
     *
     * @return array{field: array<string, mixed>}|array{unsupported: array{name: string, label: string, reason: string}}|null
     */
    public function create(array $element, array $description, string $language): ?array
    {
        $options = $element['options'];
        if (\is_array($options['attributes'] ?? null)) {
            $options += $options['attributes'];
        }
        if (self::isHidden($options)) {
            return null;
        }
        $widget = self::WIDGETS[strtolower($element['type'])] ?? null;
        if ($widget !== null) {
            $element['type'] = $widget['type'];
            $options = array_replace($options, $widget['options']);
        }
        if (isset($description['type'])) {
            $element['type'] = (string) $description['type'];
        }
        if (\is_array($description['options'] ?? null)) {
            $options = array_replace($options, $description['options']);
        }
        if (\is_bool($description['required'] ?? null)) {
            $element['required'] = $description['required'];
        }
        $element['options'] = $this->resolveStore($options, $language);

        $mapped = ConfigFieldMapper::map($element, $language);
        if (!isset($mapped['field'])) {
            return $mapped;
        }
        $field = $mapped['field'];
        foreach (self::FIELD_KEYS as $key) {
            if (\array_key_exists($key, $description)) {
                $field[$key] = \in_array($key, ['min', 'max'], true) ? (float) $description[$key] : $description[$key];
            }
        }
        if ($field['type'] !== ConfigFieldMapper::TYPE_PASSWORD) {
            $field['default'] = self::toApi($field, $element['value']);
        } else {
            // A default is in use as well, although no shop has stored a value
            $field['isSet'] = \is_scalar($element['value']) && (string) $element['value'] !== '';
        }

        return ['field' => $field];
    }

    /**
     * Field of an element of a plugin (config.xml), with the lists behind the store names the core knows, e.g. the order
     * states.
     *
     * @param Element $element
     *
     * @return array{field: array<string, mixed>}|array{unsupported: array{name: string, label: string, reason: string}}
     */
    public function map(array $element, string $language): array
    {
        $options = $element['options'];
        // Another "valueField" stores something else than the id of the list
        if (\is_string($options['store'] ?? null) && ($options['valueField'] ?? 'id') === 'id') {
            $element['options'] = $this->resolveStore($options, $language);
        }

        return ConfigFieldMapper::map($element, $language);
    }

    /**
     * @param array<mixed> $options of the element
     */
    public static function isHidden(array $options): bool
    {
        return SecretSetting::isHidden($options);
    }

    /**
     * Stored value in the format of the API.
     *
     * @param array<string, mixed> $field
     */
    public static function toApi(array $field, mixed $stored): mixed
    {
        if ($field['type'] === ConfigFieldMapper::TYPE_BOOLEAN) {
            // Nothing stored means "no" here
            return (bool) $stored;
        }

        return ConfigValueFormat::toApi($field['type'], $stored, $field);
    }

    /**
     * Checked value in the format of the element, so that the classic backend, the core and plugins read the same as
     * before.
     *
     * @param array<string, mixed> $field
     * @param string               $elementType type of the stored element (s_core_config_elements.type)
     */
    public static function toStorage(array $field, string $elementType, mixed $value): mixed
    {
        $elementType = strtolower($elementType);
        if (\in_array($elementType, self::PIPE_LISTS, true)) {
            return \is_array($value) && $value !== [] ? '|' . implode('|', $value) . '|' : '';
        }
        if (\in_array($elementType, self::TEXT_ELEMENTS, true) && \is_scalar($value)) {
            return \is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }

        return ConfigValueFormat::toStorage($field['type'], $value);
    }

    /**
     * Named stores and options with text modules as a fixed list of values and labels.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function resolveStore(array $options, string $language): array
    {
        $store = $options['store'] ?? null;
        if (\is_string($store)) {
            $name = preg_match('/^(?:base|Shopware\.apps\.Base\.store)\.([A-Za-z]+)$/D', $store, $match) === 1 ? strtolower($match[1]) : $store;
            foreach ($this->sources as $source) {
                $choices = $source->choices($name, $language);
                if ($choices !== null) {
                    $options['store'] = $choices;
                    break;
                }
            }

            return $options;
        }
        if (\is_array($store) && !empty($options['translateUsingSnippets']) && \is_string($options['namespace'] ?? null)) {
            $namespace = $this->snippets->getNamespace($options['namespace']);
            foreach ($store as $index => $row) {
                if (!\is_array($row) || !\is_array($row[1] ?? null)) {
                    continue;
                }
                $snippet = $row[1]['snippet'] ?? reset($row[1]);
                $text = \is_string($snippet) ? $namespace->get($snippet) : null;
                unset($row[1]['snippet']);
                $store[$index] = [$row[0] ?? '', \is_string($text) && $text !== '' ? $text : $row[1]];
            }
            $options['store'] = $store;
            unset($options['translateUsingSnippets']);
        }

        return $options;
    }
}
