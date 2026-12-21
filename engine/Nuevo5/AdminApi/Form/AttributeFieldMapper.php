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
 * Turns a free text field (s_attribute_configuration, Shopware's AttributeBundle) into a field description of
 * the new backend (step C2c, docs/BACKEND-ARCHITEKTUR.md).
 *
 * Fields that select records (single_selection, multi_selection) become "media" or "entity" fields if the model has
 * a registered entity type; the others are reported as unsupported.
 */
final class AttributeFieldMapper
{
    /**
     * Length of string columns created by the AttributeBundle (VARCHAR(500))
     */
    public const STRING_LENGTH = 500;

    public const SINGLE_SELECTION = 'single_selection';

    public const MULTI_SELECTION = 'multi_selection';

    private const TYPES = [
        'string' => ConfigFieldMapper::TYPE_TEXT,
        'text' => ConfigFieldMapper::TYPE_TEXTAREA,
        'html' => ConfigFieldMapper::TYPE_HTML,
        'integer' => ConfigFieldMapper::TYPE_INTEGER,
        'float' => ConfigFieldMapper::TYPE_FLOAT,
        'boolean' => ConfigFieldMapper::TYPE_BOOLEAN,
        'date' => ConfigFieldMapper::TYPE_DATE,
        'datetime' => ConfigFieldMapper::TYPE_DATETIME,
        'combobox' => ConfigFieldMapper::TYPE_SELECT,
    ];

    /**
     * @param array{name: string, type: string, label: string|null, helpText: string|null, supportText: string|null, readonly: bool, translatable: bool, defaultValue: mixed, options: list<array{value: string, label: string}>, selection?: 'media'|array{type: string, key: 'id'|'number'}|null} $attribute
     *
     * @return array{field: array<string, mixed>}|array{unsupported: array{name: string, label: string, reason: string}}
     */
    public static function map(array $attribute): array
    {
        $label = $attribute['label'] !== null && $attribute['label'] !== '' ? $attribute['label'] : $attribute['name'];
        $type = self::TYPES[$attribute['type']] ?? null;
        $selection = $attribute['selection'] ?? null;
        $multiple = $attribute['type'] === self::MULTI_SELECTION;
        if ($selection !== null && ($multiple || $attribute['type'] === self::SINGLE_SELECTION)) {
            $type = $selection === 'media' ? ConfigFieldMapper::TYPE_MEDIA : ConfigFieldMapper::TYPE_ENTITY;
        }
        if ($type === null) {
            return ['unsupported' => ['name' => $attribute['name'], 'label' => $label, 'reason' => 'type']];
        }

        $help = array_filter([
            ConfigFieldMapper::plainText($attribute['helpText']),
            ConfigFieldMapper::plainText($attribute['supportText']),
        ], static fn (?string $text): bool => $text !== null);

        $field = [
            'name' => $attribute['name'],
            'type' => $type,
            'label' => ConfigFieldMapper::plainText($label) ?? $attribute['name'],
            'help' => $help !== [] ? implode("\n", $help) : null,
            'required' => false,
            'scope' => 'record',
            'default' => \is_scalar($attribute['defaultValue']) ? $attribute['defaultValue'] : null,
            'readOnly' => $attribute['readonly'],
            'translatable' => $attribute['translatable'],
        ];
        if ($type === ConfigFieldMapper::TYPE_TEXT) {
            $field['maxLength'] = self::STRING_LENGTH;
        } elseif ($type === ConfigFieldMapper::TYPE_TEXTAREA || $type === ConfigFieldMapper::TYPE_HTML) {
            $field['maxLength'] = ConfigFieldMapper::MAX_TEXT_LENGTH;
        }
        if ($type === ConfigFieldMapper::TYPE_SELECT) {
            $field['options'] = array_map(static fn (array $option): array => [
                'value' => $option['value'],
                'label' => ConfigFieldMapper::plainText($option['label']) ?? $option['value'],
            ], $attribute['options']);
            $field['multiple'] = false;
        }

        if ($type === ConfigFieldMapper::TYPE_MEDIA || $type === ConfigFieldMapper::TYPE_ENTITY) {
            $field['default'] = null;
            $field += \is_array($selection)
                ? ConfigFieldMapper::entity($selection['type'], $selection['key'], $multiple, $multiple)
                : ConfigFieldMapper::media('any', 'id', $multiple);
        }

        return ['field' => $field];
    }

    /**
     * Options of a combobox (s_attribute_configuration.array_store, JSON [{"key": …, "value": …}]).
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(?string $arrayStore): array
    {
        if ($arrayStore === null || $arrayStore === '') {
            return [];
        }
        $store = json_decode($arrayStore, true);
        if (!\is_array($store)) {
            return [];
        }
        $options = [];
        foreach ($store as $option) {
            if (\is_array($option) && isset($option['key']) && \is_scalar($option['key'])) {
                $value = (string) $option['key'];
                $options[] = ['value' => $value, 'label' => isset($option['value']) && \is_scalar($option['value']) ? (string) $option['value'] : $value];
            }
        }

        return $options;
    }
}
