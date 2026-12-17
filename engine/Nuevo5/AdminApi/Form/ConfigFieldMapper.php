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

/**
 * Turns an element of a configuration form (s_core_config_elements, e.g. from a plugin's config.xml) into a
 * field description of the new backend (docs/BACKEND-ARCHITEKTUR.md, "Generische Bausteine (C2)").
 *
 * Elements that only the Ext JS backend can show (own Ext JS code, stores defined in Ext JS, trees, buttons, media
 * selection) are reported as unsupported; the new backend links to the compatibility mode for them and never runs
 * code from a form. Date, time and interval values are converted with ConfigValueFormat.
 */
final class ConfigFieldMapper
{
    public const TYPE_TEXT = 'text';
    public const TYPE_TEXTAREA = 'textarea';
    public const TYPE_PASSWORD = 'password';
    public const TYPE_HTML = 'html';
    public const TYPE_COLOR = 'color';
    public const TYPE_BOOLEAN = 'boolean';
    public const TYPE_INTEGER = 'integer';
    public const TYPE_FLOAT = 'float';
    public const TYPE_SELECT = 'select';
    public const TYPE_DATE = 'date';
    public const TYPE_DATETIME = 'datetime';
    public const TYPE_TIME = 'time';
    public const TYPE_INTERVAL = 'interval';

    /**
     * Longest text value: the size of a TEXT column, as for the values in s_core_config_values
     */
    public const MAX_TEXT_LENGTH = 65535;

    /**
     * Options that carry Ext JS behaviour; a form element with one of them is left to the Ext JS backend
     */
    private const EXTJS_OPTIONS = ['xtype', 'handler', 'listeners', 'plugins', 'renderer', 'validator', 'tpl', 'displayTpl'];

    private const SIMPLE_TYPES = [
        'text' => self::TYPE_TEXT,
        'textfield' => self::TYPE_TEXT,
        'textarea' => self::TYPE_TEXTAREA,
        'password' => self::TYPE_PASSWORD,
        'html' => self::TYPE_HTML,
        'color' => self::TYPE_COLOR,
        'boolean' => self::TYPE_BOOLEAN,
        'checkbox' => self::TYPE_BOOLEAN,
        'number' => self::TYPE_FLOAT,
        'numberfield' => self::TYPE_FLOAT,
        'select' => self::TYPE_SELECT,
        'combo' => self::TYPE_SELECT,
        'date' => self::TYPE_DATE,
        'datefield' => self::TYPE_DATE,
        'datetime' => self::TYPE_DATETIME,
        'time' => self::TYPE_TIME,
        'timefield' => self::TYPE_TIME,
        'interval' => self::TYPE_INTERVAL,
    ];

    /**
     * @param array{name: string, type: string, label: string, description: string, required: bool, scope: int, value: mixed, options: array<string, mixed>} $element
     * @param string                                                                                                                                         $language locale of the user, e.g. "de_DE"
     *
     * @return array{field: array<string, mixed>}|array{unsupported: array{name: string, label: string, reason: string}}
     */
    public static function map(array $element, string $language): array
    {
        $options = $element['options'];
        $label = $element['label'] !== '' ? $element['label'] : $element['name'];
        $unsupported = static fn (string $reason): array => ['unsupported' => ['name' => $element['name'], 'label' => $label, 'reason' => $reason]];

        $type = self::SIMPLE_TYPES[strtolower($element['type'])] ?? null;
        if ($type === null) {
            return $unsupported('type');
        }
        foreach (self::EXTJS_OPTIONS as $option) {
            if (\array_key_exists($option, $options)) {
                return $unsupported('extjs');
            }
        }
        if ($type === self::TYPE_TEXT && ($options['inputType'] ?? null) === 'password') {
            $type = self::TYPE_PASSWORD;
        }

        $field = [
            'name' => $element['name'],
            'type' => $type,
            'label' => $label,
            'help' => self::plainText($element['description']),
            'required' => $element['required'],
            'scope' => $element['scope'] === 1 ? 'shop' : 'global',
            'default' => $type === self::TYPE_PASSWORD ? null : ConfigValueFormat::toApi($type, $element['value']),
        ];

        if ($type === self::TYPE_FLOAT && ($options['allowDecimals'] ?? true) === false) {
            $field['type'] = self::TYPE_INTEGER;
        }
        if ($field['type'] === self::TYPE_FLOAT || $field['type'] === self::TYPE_INTEGER) {
            foreach (['minValue' => 'min', 'maxValue' => 'max'] as $option => $key) {
                if (isset($options[$option]) && is_numeric($options[$option])) {
                    $field[$key] = (float) $options[$option];
                }
            }
        }
        if (\in_array($type, [self::TYPE_TEXT, self::TYPE_TEXTAREA, self::TYPE_PASSWORD, self::TYPE_HTML, self::TYPE_COLOR], true)) {
            $maxLength = isset($options['maxLength']) && is_numeric($options['maxLength']) ? (int) $options['maxLength'] : self::MAX_TEXT_LENGTH;
            $field['maxLength'] = max(1, min($maxLength, self::MAX_TEXT_LENGTH));
        }

        if ($type === self::TYPE_SELECT) {
            $store = $options['store'] ?? null;
            if (!\is_array($store) || !empty($options['translateUsingSnippets'])) {
                // A store name (e.g. "Shopware.apps.Base.store.Category") or labels from snippets: Ext JS only
                return $unsupported('extjs');
            }
            $choices = self::choices($store, $language);
            if ($choices === null) {
                return $unsupported('extjs');
            }
            $field['options'] = $choices;
            $field['multiple'] = !empty($options['multiSelect']);
        }

        return ['field' => $field];
    }

    /**
     * Text of a label or description without markup; the new backend shows these as text, never as HTML.
     */
    public static function plainText(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $plain = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $plain === '' ? null : $plain;
    }

    /**
     * Options of a store defined in config.xml: [[value, label or [locale => label]], ...]. Labels are chosen in
     * the order of the Ext JS backend: language of the user, its two letters, en_GB, en, then the first one.
     *
     * @param array<mixed> $store
     *
     * @return list<array{value: string|int|float|bool, label: string}>|null
     */
    public static function choices(array $store, string $language): ?array
    {
        $tryLocales = [$language, substr($language, 0, 2), 'en_GB', 'en'];
        $choices = [];
        foreach ($store as $row) {
            if (!\is_array($row) || \count($row) < 2) {
                return null;
            }
            $row = array_values($row);
            $value = $row[0];
            if (!\is_scalar($value)) {
                return null;
            }
            $label = $row[1];
            if (\is_array($label)) {
                $translated = null;
                foreach ($tryLocales as $locale) {
                    if (isset($label[$locale]) && \is_string($label[$locale])) {
                        $translated = $label[$locale];
                        break;
                    }
                }
                $first = reset($label);
                $label = $translated ?? (\is_string($first) ? $first : (string) $value);
            }
            $choices[] = ['value' => $value, 'label' => self::plainText(\is_scalar($label) ? (string) $label : '') ?? (string) $value];
        }

        return $choices;
    }
}
