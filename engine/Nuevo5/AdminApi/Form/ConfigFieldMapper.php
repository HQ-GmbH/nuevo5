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

use Nuevo5\Components\Config\SecretSetting;

/**
 * Turns an element of a configuration form (s_core_config_elements, e.g. from a plugin's config.xml) into a
 * field description of the new backend (docs/BACKEND-ARCHITEKTUR.md, "Generische Bausteine (C2)").
 *
 * Elements that only the Ext JS backend can show (own Ext JS code, stores defined in Ext JS, trees, buttons, media
 * selection) are reported as unsupported; the new backend links to the compatibility mode for them and never runs
 * code from a form. Stored values are converted with ConfigValueFormat.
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
    public const TYPE_MEDIA = 'media';
    public const TYPE_ENTITY = 'entity';

    /**
     * Records of a field with several values, unless the field says otherwise ("maxItems")
     */
    public const MAX_ITEMS = 100;

    /**
     * Longest number or path of a selected record
     */
    public const MAX_RECORD_LENGTH = 500;

    /**
     * Longest text value: the size of a TEXT column, as for the values in s_core_config_values
     */
    public const MAX_TEXT_LENGTH = 65535;

    /**
     * Options that carry Ext JS behaviour; a form element with one of them is left to the Ext JS backend
     */
    private const EXTJS_OPTIONS = ['xtype', 'handler', 'listeners', 'plugins', 'renderer', 'validator', 'tpl', 'displayTpl'];

    /**
     * Named stores of the Ext JS backend (Shopware.apps.Base.store.*) that contain records with an entity type, and
     * what their fields store: "id", or the number for the fields listed. The field is the "valueField" of the
     * element, "id" if it names none (Shopware.apps.Base.view.element.Select). Other stores stay unsupported; the
     * code of a store is never run.
     */
    private const STORES = [
        'article' => ['article', ['number' => 'number']],
        'blog' => ['blog-article', []],
        'category' => ['category', []],
        'categorytree' => ['category', []],
        'country' => ['country', ['iso' => 'number']],
        'countryarea' => ['country-area', []],
        'countrystate' => ['country-state', []],
        'currency' => ['currency', ['currency' => 'number']],
        'customergroup' => ['customer-group', ['key' => 'number']],
        'customfacet' => ['facet', []],
        'customsorting' => ['sorting', []],
        'dispatch' => ['shipping-method', []],
        'form' => ['form', []],
        'landingpage' => ['emotion', []],
        'locale' => ['locale', ['locale' => 'number']],
        'payment' => ['payment-method', []],
        'shop' => ['shop', []],
        'shoplanguage' => ['shop', []],
        'static' => ['shop-page', []],
        'supplier' => ['manufacturer', []],
        'tax' => ['tax', []],
        'user' => ['user', []],
        'variant' => ['variant', ['number' => 'number', 'ordernumber' => 'number']],
    ];

    /**
     * Elements of the media manager; they store the path of the file (Shopware.MediaManager.MediaSelection)
     */
    private const MEDIA_TYPES = ['media', 'mediafield', 'mediaselection', 'mediaselectionfield'];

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

        $type = self::SIMPLE_TYPES[strtolower($element['type'])]
            ?? (\in_array(strtolower($element['type']), self::MEDIA_TYPES, true) ? self::TYPE_MEDIA : null);
        if ($type === null) {
            return $unsupported('type');
        }
        foreach (self::EXTJS_OPTIONS as $option) {
            if (\array_key_exists($option, $options)) {
                return $unsupported('extjs');
            }
        }
        $isMultiline = $type === self::TYPE_TEXTAREA;
        if (SecretSetting::isSecret($element['type'], $options)) {
            if (!\in_array($type, [self::TYPE_TEXT, self::TYPE_TEXTAREA, self::TYPE_PASSWORD], true)) {
                return $unsupported('type');
            }
            $type = self::TYPE_PASSWORD;
        }

        $field = [
            'name' => $element['name'],
            'type' => $type,
            'label' => $label,
            'help' => self::plainText($element['description']),
            'required' => $element['required'],
            'scope' => $element['scope'] === 1 ? 'shop' : 'global',
            'default' => null,
        ];

        if ($type === self::TYPE_PASSWORD && $isMultiline) {
            // e.g. a private key: a field with one line would lose the line breaks
            $field['multiline'] = true;
        }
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

        if ($type === self::TYPE_MEDIA) {
            if (($options['valueField'] ?? 'path') !== 'path') {
                return $unsupported('extjs');
            }
            $field += self::media('any', 'path', false, isset($options['albumId']) && is_numeric($options['albumId']) ? (int) $options['albumId'] : null);
        }

        if ($type === self::TYPE_SELECT) {
            $store = $options['store'] ?? null;
            $entity = \is_string($store) ? self::storeEntity($store, $options['valueField'] ?? 'id') : null;
            if ($entity !== null) {
                $field['type'] = self::TYPE_ENTITY;
                $field += self::entity($entity['type'], $entity['key'], !empty($options['multiSelect']));
                $field['default'] = ConfigValueFormat::toApi(self::TYPE_ENTITY, $element['value'], $field);

                return ['field' => $field];
            }
            if (!\is_array($store) || !empty($options['translateUsingSnippets'])) {
                // Another store name or labels from snippets: Ext JS only
                return $unsupported('extjs');
            }
            $choices = self::choices($store, $language);
            if ($choices === null) {
                return $unsupported('extjs');
            }
            $field['options'] = $choices;
            $field['multiple'] = !empty($options['multiSelect']);
        }
        if ($type !== self::TYPE_PASSWORD) {
            $field['default'] = ConfigValueFormat::toApi($field['type'], $element['value'], $field);
        }

        return ['field' => $field];
    }

    /**
     * Heading of the elements that follow. config.xml has none, so plugins use a button without function and draw a line
     * in its label ("--- Orders ---"). Returns the text without the line, '' for a line without text and null if the
     * element is no heading.
     *
     * @param array{type: string, label: string, options?: array<string, mixed>, ...} $element
     */
    public static function heading(array $element): ?string
    {
        if (array_intersect_key($element['options'] ?? [], ['handler' => true, 'listeners' => true]) !== []) {
            return null;
        }
        $label = self::plainText($element['label']) ?? '';
        if (strtolower($element['type']) !== 'button' || preg_match('/^[-–—=_*#~]{2,}(?:(.*[^-–—=_*#~\\s].*?)[-–—=_*#~]{2,})?$/Dsu', $label, $match) !== 1) {
            return null;
        }

        return trim($match[1] ?? '');
    }

    /**
     * Properties of a field that selects media.
     *
     * @param 'image'|'video'|'any' $accept
     * @param 'id'|'path'           $store
     *
     * @return array{multiple: bool, media: array{accept: string, albumId: int|null, store: string, allowExternal: bool}, maxItems?: int}
     */
    public static function media(string $accept, string $store, bool $multiple, ?int $albumId = null, bool $allowExternal = false): array
    {
        return ['multiple' => $multiple, 'media' => ['accept' => $accept, 'albumId' => $albumId, 'store' => $store, 'allowExternal' => $allowExternal]]
            + ($multiple ? ['maxItems' => self::MAX_ITEMS] : []);
    }

    /**
     * Properties of a field that selects records of an entity type.
     *
     * @param 'id'|'number'                  $key    what the field stores
     * @param array<string, bool|int|string> $filter fixed filters of the search
     *
     * @return array{multiple: bool, entity: array{type: string, key: string, sortable: bool, filter: object}, maxItems?: int}
     */
    public static function entity(string $type, string $key, bool $multiple, bool $sortable = false, array $filter = []): array
    {
        return ['multiple' => $multiple, 'entity' => ['type' => $type, 'key' => $key, 'sortable' => $sortable, 'filter' => (object) $filter]]
            + ($multiple ? ['maxItems' => self::MAX_ITEMS] : []);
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

    /**
     * Entity type of a named store of the Ext JS backend, null for a store that is not known here.
     *
     * @return array{type: string, key: 'id'|'number'}|null
     */
    public static function storeEntity(string $store, mixed $valueField): ?array
    {
        if (preg_match('/^(?:base|Shopware\.apps\.Base\.store)\.([A-Za-z]+)$/D', $store, $match) !== 1 || !\is_string($valueField)) {
            return null;
        }
        $definition = self::STORES[strtolower($match[1])] ?? null;
        if ($definition === null) {
            return null;
        }
        $key = $valueField === 'id' ? 'id' : ($definition[1][$valueField] ?? null);

        return $key !== null ? ['type' => $definition[0], 'key' => $key] : null;
    }
}
