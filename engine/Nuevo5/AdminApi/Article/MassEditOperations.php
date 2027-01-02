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

namespace Nuevo5\AdminApi\Article;

use Nuevo5\AdminApi\Form\ArticleLegalInput;
use Nuevo5\AdminApi\Form\ArticlePriceInput;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\DateInput;
use Nuevo5\AdminApi\Form\FieldValidator;
use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Changes of the mass editing (step C3c12, docs/BACKEND-ARCHITEKTUR.md), in place of the operations of the Ext JS
 * module (Shopware\Components\MultiEdit\Resource\Product\BatchProcess::getEditableColumns: set, add, subtract,
 * multiply, divide, append, prepend, removeString, dql). Only the fields of FIELDS and the free text fields of
 * s_articles_attributes can be changed; there are no free expressions ("dql").
 *
 * Operators: "set", "add", "subtract", "percent" (+10 raises by 10 %, -10 lowers), "clear" (empty value), for
 * categories "add" and "remove". Prices are changed per customer group, as the group enters them (gross with tax
 * input): "set" changes the price from quantity 1 (and creates it if the group has no prices yet; the pseudo price
 * only where prices exist), the other operators change every graduated price of the group. Amounts are rounded to
 * two decimals, like the forms.
 *
 * Error codes (field "operations.<index>…"): "type", "unknown", "option", "required", "duplicate", "min", "max",
 * "length", "characters" (a text with characters that cannot be stored, e.g. emojis).
 *
 * The pure calculations are here; reading and saving through the REST resources is in {@see ArticleMassEditor}.
 */
final class MassEditOperations
{
    public const MAX_OPERATIONS = 20;

    public const MAX_CATEGORIES = 50;

    public const SCOPE_ARTICLE = 'article';
    public const SCOPE_VARIANT = 'variant';
    public const SCOPE_PRICE = 'price';
    public const SCOPE_ATTRIBUTE = 'attribute';

    public const MAX_PERCENT = 1000.0;

    /**
     * Fields: scope, type, operators. Types: boolean, id (one record), ids (several records), integer, number, text
     * (with maximum length), date.
     */
    public const FIELDS = [
        'active' => ['scope' => self::SCOPE_ARTICLE, 'type' => 'boolean', 'operators' => ['set']],
        'highlight' => ['scope' => self::SCOPE_ARTICLE, 'type' => 'boolean', 'operators' => ['set']],
        'supplierId' => ['scope' => self::SCOPE_ARTICLE, 'type' => 'id', 'operators' => ['set']],
        'categories' => ['scope' => self::SCOPE_ARTICLE, 'type' => 'ids', 'operators' => ['add', 'remove']],
        'variantActive' => ['scope' => self::SCOPE_VARIANT, 'type' => 'boolean', 'operators' => ['set']],
        'inStock' => ['scope' => self::SCOPE_VARIANT, 'type' => 'integer', 'operators' => ['set', 'add', 'subtract']],
        'stockMin' => ['scope' => self::SCOPE_VARIANT, 'type' => 'integer', 'operators' => ['set', 'add', 'subtract']],
        'lastStock' => ['scope' => self::SCOPE_VARIANT, 'type' => 'boolean', 'operators' => ['set']],
        'shippingFree' => ['scope' => self::SCOPE_VARIANT, 'type' => 'boolean', 'operators' => ['set']],
        'shippingTime' => ['scope' => self::SCOPE_VARIANT, 'type' => 'text', 'operators' => ['set', 'clear'], 'maxLength' => 11],
        'releaseDate' => ['scope' => self::SCOPE_VARIANT, 'type' => 'date', 'operators' => ['set', 'clear']],
        'weight' => ['scope' => self::SCOPE_VARIANT, 'type' => 'number', 'operators' => ['set', 'add', 'subtract', 'percent', 'clear']],
        'purchasePrice' => ['scope' => self::SCOPE_VARIANT, 'type' => 'number', 'operators' => ['set', 'add', 'subtract', 'percent']],
        'price' => ['scope' => self::SCOPE_PRICE, 'type' => 'number', 'operators' => ['set', 'add', 'subtract', 'percent']],
        'pseudoPrice' => ['scope' => self::SCOPE_PRICE, 'type' => 'number', 'operators' => ['set', 'add', 'subtract', 'percent', 'clear']],
    ];

    /**
     * Operators of the free text fields by type of the field description.
     */
    private const ATTRIBUTE_OPERATORS = [
        ConfigFieldMapper::TYPE_TEXT => ['set', 'clear'],
        ConfigFieldMapper::TYPE_TEXTAREA => ['set', 'clear'],
        ConfigFieldMapper::TYPE_HTML => ['set', 'clear'],
        ConfigFieldMapper::TYPE_INTEGER => ['set', 'add', 'subtract', 'clear'],
        ConfigFieldMapper::TYPE_FLOAT => ['set', 'add', 'subtract', 'percent', 'clear'],
        ConfigFieldMapper::TYPE_BOOLEAN => ['set'],
        ConfigFieldMapper::TYPE_DATE => ['set', 'clear'],
        ConfigFieldMapper::TYPE_DATETIME => ['set', 'clear'],
        ConfigFieldMapper::TYPE_SELECT => ['set', 'clear'],
    ];

    private const MAX_INT = 2147483647;

    /**
     * Free text fields that can be changed: shown in the backend, not read-only, of a supported type; without the
     * legal information of the article page (C3c9), which has its own checks. Exception: the notice for perishable
     * goods ("perishableNotice", migration 3170) is a plain text of at most 255 characters (as on the article page) and
     * can be changed.
     *
     * @param list<array<string, mixed>> $attributeFields descriptions of AttributeForm::describe()
     *
     * @return array<string, array<string, mixed>> field name ("attr.<column>") => description
     */
    public static function attributeFields(array $attributeFields): array
    {
        $fields = [];
        foreach ($attributeFields as $field) {
            $column = (string) ($field['name'] ?? '');
            if (($field['readOnly'] ?? false) === true || (\in_array($column, ArticleLegalInput::COLUMNS, true) && $column !== ArticleLegalInput::COLUMNS['perishableNotice']) || !isset(self::ATTRIBUTE_OPERATORS[(string) ($field['type'] ?? '')])) {
                continue;
            }
            if ($column === ArticleLegalInput::COLUMNS['perishableNotice']) {
                $field['maxLength'] = ArticleLegalInput::MAX_LENGTH['perishableNotice'];
            }
            $fields[ArticleFilterFields::ATTRIBUTE_PREFIX . $column] = $field;
        }

        return $fields;
    }

    /**
     * Fields for clients: name, scope, type, operators; free text fields with label, options and maximum length.
     *
     * @param list<array<string, mixed>> $attributeFields
     *
     * @return list<array<string, mixed>>
     */
    public static function describe(array $attributeFields): array
    {
        $fields = [];
        foreach (self::FIELDS as $name => $definition) {
            $fields[] = ['name' => $name] + $definition;
        }
        foreach (self::attributeFields($attributeFields) as $name => $field) {
            $description = [
                'name' => $name,
                'scope' => self::SCOPE_ATTRIBUTE,
                'type' => (string) $field['type'],
                'operators' => self::ATTRIBUTE_OPERATORS[(string) $field['type']],
                'label' => $field['label'] ?? $field['name'],
            ];
            foreach (['options', 'maxLength'] as $key) {
                if (isset($field[$key])) {
                    $description[$key] = $field[$key];
                }
            }
            $fields[] = $description;
        }

        return $fields;
    }

    /**
     * Checks the operations sent by a client. Whether manufacturers and categories exist is checked by the caller.
     *
     * @param list<array<string, mixed>> $attributeFields
     * @param list<string>               $customerGroups  keys of the customer groups
     *
     * @return array{operations: list<MassEditOperation>, errors: list<array{field: string, code: string}>}
     */
    public static function check(mixed $input, array $attributeFields, array $customerGroups): array
    {
        if (!\is_array($input) || !array_is_list($input) || $input === []) {
            return ['operations' => [], 'errors' => [['field' => 'operations', 'code' => \is_array($input) && $input === [] ? 'required' : 'type']]];
        }
        if (\count($input) > self::MAX_OPERATIONS) {
            return ['operations' => [], 'errors' => [['field' => 'operations', 'code' => 'length']]];
        }
        $attributes = self::attributeFields($attributeFields);
        $operations = [];
        $errors = [];
        $seen = [];
        foreach ($input as $index => $item) {
            $path = 'operations.' . $index;
            if (!\is_array($item) || ($item !== [] && array_is_list($item))) {
                $errors[] = ['field' => $path, 'code' => 'type'];
                continue;
            }
            foreach (array_keys($item) as $key) {
                if (!\in_array($key, ['field', 'operator', 'value', 'customerGroup'], true)) {
                    $errors[] = ['field' => $path . '.' . $key, 'code' => 'unknown'];
                }
            }
            $name = $item['field'] ?? null;
            $definition = \is_string($name) ? (self::FIELDS[$name] ?? null) : null;
            $attribute = \is_string($name) ? ($attributes[$name] ?? null) : null;
            if (!\is_string($name) || ($definition === null && $attribute === null)) {
                $errors[] = ['field' => $path . '.field', 'code' => 'unknown'];
                continue;
            }
            $scope = $definition['scope'] ?? self::SCOPE_ATTRIBUTE;
            $type = $definition !== null ? $definition['type'] : (string) ($attribute['type'] ?? '');
            $operators = $definition !== null ? $definition['operators'] : self::ATTRIBUTE_OPERATORS[$type];
            $operator = $item['operator'] ?? null;
            if (!\is_string($operator) || !\in_array($operator, $operators, true)) {
                $errors[] = ['field' => $path . '.operator', 'code' => 'option'];
                continue;
            }

            $group = $item['customerGroup'] ?? null;
            if ($scope === self::SCOPE_PRICE) {
                if (!\is_string($group) || !\in_array($group, $customerGroups, true)) {
                    $errors[] = ['field' => $path . '.customerGroup', 'code' => 'option'];
                    continue;
                }
            } elseif ($group !== null) {
                $errors[] = ['field' => $path . '.customerGroup', 'code' => 'unknown'];
                continue;
            }

            // One change per field (prices: per customer group; categories: per operator)
            $key = $name . '|' . ($scope === self::SCOPE_PRICE ? $group : ($name === 'categories' ? $operator : ''));
            if (isset($seen[$key])) {
                $errors[] = ['field' => $path . '.field', 'code' => 'duplicate'];
                continue;
            }
            $seen[$key] = true;

            $count = \count($errors);
            $value = $attribute !== null
                ? self::attributeValue($attribute, $operator, $item['value'] ?? null, $path . '.value', $errors)
                : self::value($name, $type, $operator, $item['value'] ?? null, $path . '.value', $errors);
            if (\count($errors) === $count && !TranslationStore::isStorable($value)) {
                $errors[] = ['field' => $path . '.value', 'code' => 'characters'];
            }
            if (\count($errors) === $count) {
                $operations[] = new MassEditOperation($name, $operator, $value, \is_string($group) ? $group : null, $scope, $type, $attribute);
            }
        }

        return ['operations' => $errors === [] ? $operations : [], 'errors' => $errors];
    }

    /**
     * New value of a number: rounded to $decimals, null for "clear".
     */
    public static function number(string $operator, ?float $current, float $value, int $decimals): ?float
    {
        $current ??= 0.0;
        $result = match ($operator) {
            'clear' => null,
            'add' => $current + $value,
            'subtract' => $current - $value,
            'percent' => $current * (100 + $value) / 100,
            default => $value,
        };

        return $result === null ? null : round($result, $decimals);
    }

    /**
     * New value of a whole number, null for "clear"; limited to the range of the columns.
     */
    public static function integer(string $operator, ?int $current, int $value): ?int
    {
        $current ??= 0;
        $result = match ($operator) {
            'clear' => null,
            'add' => $current + $value,
            'subtract' => $current - $value,
            default => $value,
        };

        return $result === null ? null : max(-self::MAX_INT - 1, min(self::MAX_INT, $result));
    }

    /**
     * Price rows of one customer group after a change of "price" or "pseudoPrice" (rows ordered by quantity, amounts
     * as the group enters them).
     *
     * @param list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}> $rows
     *
     * @return list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>
     */
    public static function prices(array $rows, MassEditOperation $operation): array
    {
        $value = \is_int($operation->value) || \is_float($operation->value) ? (float) $operation->value : 0.0;
        if ($operation->field === 'price') {
            if ($operation->operator === 'set') {
                if ($rows === []) {
                    return [['from' => 1, 'price' => round($value, 2), 'pseudoPrice' => null, 'percent' => null, 'regulationPrice' => null]];
                }
                $rows[0]['price'] = round($value, 2);

                return $rows;
            }
            foreach ($rows as $index => $row) {
                $rows[$index]['price'] = (float) self::number($operation->operator, $row['price'], $value, 2);
            }

            return $rows;
        }

        if ($operation->operator === 'set') {
            if ($rows !== []) {
                $rows[0]['pseudoPrice'] = round($value, 2);
            }

            return $rows;
        }
        foreach ($rows as $index => $row) {
            if ($operation->operator === 'clear') {
                $rows[$index]['pseudoPrice'] = null;
            } elseif ($row['pseudoPrice'] !== null) {
                $rows[$index]['pseudoPrice'] = self::number($operation->operator, $row['pseudoPrice'], $value, 2);
            }
        }

        return $rows;
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     *
     * @return bool|int|float|string|list<int>|null
     */
    private static function value(string $name, string $type, string $operator, mixed $value, string $path, array &$errors): bool|int|float|string|array|null
    {
        if ($operator === 'clear') {
            if ($value !== null) {
                $errors[] = ['field' => $path, 'code' => 'type'];
            }

            return null;
        }
        if ($value === null) {
            $errors[] = ['field' => $path, 'code' => 'required'];

            return null;
        }

        switch ($type) {
            case 'boolean':
                if (!\is_bool($value)) {
                    $errors[] = ['field' => $path, 'code' => 'type'];
                }

                return $value === true;
            case 'id':
                if (!\is_int($value) || $value < 1) {
                    $errors[] = ['field' => $path, 'code' => 'type'];

                    return null;
                }

                return $value;
            case 'ids':
                if (!\is_array($value) || !array_is_list($value) || $value === []) {
                    $errors[] = ['field' => $path, 'code' => $value === [] ? 'required' : 'type'];

                    return null;
                }
                if (\count($value) > self::MAX_CATEGORIES) {
                    $errors[] = ['field' => $path, 'code' => 'length'];

                    return null;
                }
                $ids = [];
                foreach ($value as $index => $id) {
                    if (!\is_int($id) || $id < 1) {
                        $errors[] = ['field' => $path . '.' . $index, 'code' => 'type'];
                        continue;
                    }
                    $ids[] = $id;
                }

                return array_values(array_unique($ids));
            case 'integer':
                if (!\is_int($value)) {
                    $errors[] = ['field' => $path, 'code' => 'type'];

                    return null;
                }
                if ($value > self::MAX_INT || $value < ($operator === 'set' && $name === 'inStock' ? -self::MAX_INT - 1 : 0)) {
                    $errors[] = ['field' => $path, 'code' => $value < 0 ? 'min' : 'max'];
                }

                return $value;
            case 'number':
                return self::amount($name, $operator, $value, $path, $errors);
            case 'date':
                if (!\is_string($value) || !self::isDate($value, 'Y-m-d')) {
                    $errors[] = ['field' => $path, 'code' => 'type'];

                    return null;
                }

                return $value;
        }

        // Text
        if (!\is_string($value)) {
            $errors[] = ['field' => $path, 'code' => 'type'];

            return null;
        }
        $maxLength = self::FIELDS[$name]['maxLength'] ?? 255;
        if (mb_strlen($value) > $maxLength) {
            $errors[] = ['field' => $path, 'code' => 'length'];
        } elseif (trim($value) === '') {
            // "clear" empties a field
            $errors[] = ['field' => $path, 'code' => 'required'];
        }

        return $value;
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    private static function amount(string $name, string $operator, mixed $value, string $path, array &$errors): ?float
    {
        if ((!\is_int($value) && !\is_float($value)) || !is_finite((float) $value)) {
            $errors[] = ['field' => $path, 'code' => 'type'];

            return null;
        }
        $value = (float) $value;
        if ($operator === 'percent') {
            // -100 % would make every amount 0
            if ($value <= -100) {
                $errors[] = ['field' => $path, 'code' => 'min'];
            } elseif ($value > self::MAX_PERCENT) {
                $errors[] = ['field' => $path, 'code' => 'max'];
            }

            return $value;
        }
        if ($value < 0 || ($value <= 0 && $operator === 'set' && $name === 'price')) {
            $errors[] = ['field' => $path, 'code' => 'min'];
        } elseif ($value > ArticlePriceInput::MAX_AMOUNT) {
            $errors[] = ['field' => $path, 'code' => 'max'];
        }

        return $value;
    }

    /**
     * Value of a free text field, checked against its description like the attribute form ({@see FieldValidator}).
     *
     * @param array<string, mixed>                     $field
     * @param list<array{field: string, code: string}> $errors
     */
    private static function attributeValue(array $field, string $operator, mixed $value, string $path, array &$errors): bool|int|float|string|null
    {
        if ($operator === 'clear') {
            if ($value !== null) {
                $errors[] = ['field' => $path, 'code' => 'type'];
            }

            return null;
        }
        if ($value === null) {
            $errors[] = ['field' => $path, 'code' => 'required'];

            return null;
        }
        if ($operator === 'add' || $operator === 'subtract' || $operator === 'percent') {
            if ($field['type'] === ConfigFieldMapper::TYPE_INTEGER) {
                if (!\is_int($value) || $value < 0 || $value > self::MAX_INT) {
                    $errors[] = ['field' => $path, 'code' => \is_int($value) ? ($value < 0 ? 'min' : 'max') : 'type'];

                    return null;
                }

                return $value;
            }

            return self::amount('', $operator, $value, $path, $errors);
        }
        $result = FieldValidator::validate($field, $value, false);
        if (isset($result['error'])) {
            $errors[] = ['field' => $path, 'code' => $result['error']];

            return null;
        }
        $checked = $result['value'];

        return \is_bool($checked) || \is_int($checked) || \is_float($checked) || \is_string($checked) ? $checked : null;
    }

    private static function isDate(string $value, string $format): bool
    {
        return DateInput::exact($value, $format) !== null;
    }
}
