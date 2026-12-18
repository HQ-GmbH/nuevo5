<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Input;

use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\FieldValidator;

/**
 * Fields of the settings (table s_plugin_hq_enterprise_search_settings) with the limits of the Ext JS module
 * (Resources/views/backend/hq_gmb_h_enterprise_search/view/main/settings.js) and the defaults of the model.
 *
 * Descriptions follow the field description of the generic form (docs/BACKEND-ARCHITEKTUR.md, C2); labels and help
 * texts are translated by the new backend, the API sends the field name as label.
 */
final class SettingsFields
{
    public const PHONETIC_TYPES = ['koelnerphonetik', 'soundex', 'metaphone'];
    public const SEARCH_OPERATIONS = ['or', 'and'];

    /**
     * name => [group, type, default, min, max]; min/max only for numbers.
     *
     * @var array<string, array{0: string, 1: string, 2: int|float|bool|string, 3?: float, 4?: float}>
     */
    private const FIELDS = [
        'replaceDefault' => ['general', ConfigFieldMapper::TYPE_BOOLEAN, false],
        'phoneticType' => ['general', ConfigFieldMapper::TYPE_SELECT, 'koelnerphonetik'],
        'traceAjaxSearch' => ['general', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'searchOperation' => ['general', ConfigFieldMapper::TYPE_SELECT, 'or'],
        'hidePossibleResults' => ['general', ConfigFieldMapper::TYPE_BOOLEAN, false],
        'displaySupplier' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'displayContent' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'displayCategories' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'displayBlogs' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'displayEmotions' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'displayArticleprices' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'displayFilter' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'displaySuggest' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'displayResultSuggest' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, true],
        'displayUnit' => ['display', ConfigFieldMapper::TYPE_BOOLEAN, false],
        'fuzziness' => ['fuzzy', ConfigFieldMapper::TYPE_INTEGER, 0, 0.0, 2.0],
        'fuzzyPrefixLength' => ['fuzzy', ConfigFieldMapper::TYPE_INTEGER, 0, 0.0, 100.0],
        'fuzzyExpansions' => ['fuzzy', ConfigFieldMapper::TYPE_INTEGER, 50, 1.0, 500.0],
        'prefixExpansions' => ['prefix', ConfigFieldMapper::TYPE_INTEGER, 50, 1.0, 500.0],
        'suggestTermCount' => ['suggestion', ConfigFieldMapper::TYPE_INTEGER, 5, 1.0, 10.0],
        'suggestWordLength' => ['suggestion', ConfigFieldMapper::TYPE_INTEGER, 4, 2.0, 100.0],
        'categoryMaxItems' => ['additional', ConfigFieldMapper::TYPE_INTEGER, 5, 0.0, 1000.0],
        'manufacturerMaxItems' => ['additional', ConfigFieldMapper::TYPE_INTEGER, 5, 0.0, 1000.0],
        'contentMaxItems' => ['additional', ConfigFieldMapper::TYPE_INTEGER, 5, 0.0, 1000.0],
        'blogMaxItems' => ['additional', ConfigFieldMapper::TYPE_INTEGER, 5, 0.0, 1000.0],
        'emotionMaxItems' => ['additional', ConfigFieldMapper::TYPE_INTEGER, 5, 0.0, 1000.0],
        'boostTopSeller' => ['additional', ConfigFieldMapper::TYPE_FLOAT, 0, 0.0, 10000.0],
        'boostNew' => ['additional', ConfigFieldMapper::TYPE_FLOAT, 0, 0.0, 10000.0],
    ];

    /**
     * Column names, also used as SQL identifiers: they come from this class, never from the request.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::FIELDS);
    }

    /**
     * Values of a stored row (or of the defaults if there is none), converted to the JSON types of the fields.
     *
     * @param array<string, mixed>|null $row
     *
     * @return array<string, int|float|bool|string>
     */
    public static function values(?array $row): array
    {
        $values = [];
        foreach (self::FIELDS as $name => $spec) {
            $raw = $row !== null && \array_key_exists($name, $row) && $row[$name] !== null ? $row[$name] : $spec[2];
            $values[$name] = match ($spec[1]) {
                ConfigFieldMapper::TYPE_BOOLEAN => (bool) (int) $raw,
                ConfigFieldMapper::TYPE_INTEGER => (int) $raw,
                ConfigFieldMapper::TYPE_FLOAT => (float) $raw,
                default => (string) $raw,
            };
        }

        return $values;
    }

    /**
     * Field descriptions with the given values.
     *
     * @param array<string, int|float|bool|string> $values
     *
     * @return list<array<string, mixed>>
     */
    public static function describe(array $values): array
    {
        $fields = [];
        foreach (array_keys(self::FIELDS) as $name) {
            $field = self::field($name);
            $field['value'] = $values[$name] ?? $field['default'];
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Checks the changed values; nothing is saved if one is invalid.
     *
     * @param array<mixed> $input values by field name
     *
     * @return array{values: array<string, int|float|bool|string>, errors: list<array{field: string, code: string}>}
     */
    public static function validate(array $input): array
    {
        $values = [];
        $errors = [];
        foreach ($input as $name => $value) {
            $name = (string) $name;
            if (!isset(self::FIELDS[$name])) {
                $errors[] = ['field' => $name, 'code' => 'unknown'];
                continue;
            }
            if ($value === null) {
                $errors[] = ['field' => $name, 'code' => 'required'];
                continue;
            }
            $result = FieldValidator::validate(self::field($name), $value, true);
            if (isset($result['error'])) {
                $errors[] = ['field' => $name, 'code' => $result['error']];
                continue;
            }
            $checked = $result['value'];
            if (self::FIELDS[$name][1] === ConfigFieldMapper::TYPE_FLOAT && \is_int($checked)) {
                $checked = (float) $checked;
            }
            if (\is_int($checked) || \is_float($checked) || \is_bool($checked) || \is_string($checked)) {
                $values[$name] = $checked;
            } else {
                $errors[] = ['field' => $name, 'code' => 'type'];
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * @return array<string, mixed>
     */
    private static function field(string $name): array
    {
        $spec = self::FIELDS[$name];
        $field = [
            'name' => $name,
            'group' => $spec[0],
            'type' => $spec[1],
            'label' => $name,
            'help' => null,
            'required' => true,
            'scope' => 'shop',
            'default' => $spec[2],
            'value' => null,
            'inherited' => false,
            'readOnly' => false,
        ];
        if (isset($spec[3])) {
            $field['min'] = $spec[3];
        }
        if (isset($spec[4])) {
            $field['max'] = $spec[4];
        }
        if ($name === 'phoneticType') {
            $field['options'] = array_map(static fn (string $value): array => ['value' => $value, 'label' => $value], self::PHONETIC_TYPES);
            $field['multiple'] = false;
        }
        if ($name === 'searchOperation') {
            $field['options'] = array_map(static fn (string $value): array => ['value' => $value, 'label' => $value], self::SEARCH_OPERATIONS);
            $field['multiple'] = false;
        }

        return $field;
    }
}
