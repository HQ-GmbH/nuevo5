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

use DateTimeImmutable;
use ReflectionClass;
use Shopware\Bundle\SearchBundle\Condition as C;
use Shopware\Bundle\SearchBundle\ConditionInterface;

/**
 * Conditions that select articles, e.g. of a product stream. The Admin API takes and returns them as a list of
 * {type, ...parameters}; every parameter is checked and the objects are created here, never from a class name of the
 * client. They are stored in the format of the Ext JS backend (class name, optional "|suffix", named constructor
 * arguments), so the shop, the search and the Ext JS module read the same data. Conditions of plugins or with data this
 * class does not understand are reported as "unsupported".
 *
 * Without access to the database: ProductConditionCatalog knows the free text fields, the names and the existing records.
 */
final class ProductConditions
{
    public const MAX_CONDITIONS = 50;

    /**
     * type => [class, [parameter => kind]]. Kinds: amount (price), size (measure or weight), ids, group (id of a
     * property group), days, count, average (1 to 5), text, direction, field, attributeOperator, attributeValue.
     */
    private const TYPES = [
        'price' => [C\PriceCondition::class, ['minPrice' => 'amount', 'maxPrice' => 'amount']],
        'hasPseudoPrice' => [C\HasPseudoPriceCondition::class, []],
        'manufacturer' => [C\ManufacturerCondition::class, ['manufacturerIds' => 'ids']],
        'category' => [C\CategoryCondition::class, ['categoryIds' => 'ids']],
        'property' => [C\PropertyCondition::class, ['groupId' => 'group', 'valueIds' => 'ids']],
        'productAttribute' => [C\ProductAttributeCondition::class, ['field' => 'field', 'operator' => 'attributeOperator', 'value' => 'attributeValue']],
        'searchTerm' => [C\SearchTermCondition::class, ['term' => 'text']],
        'immediateDelivery' => [C\ImmediateDeliveryCondition::class, []],
        'closeout' => [C\CloseoutCondition::class, []],
        'isNew' => [C\IsNewCondition::class, []],
        'createDate' => [C\CreateDateCondition::class, ['days' => 'days']],
        'releaseDate' => [C\ReleaseDateCondition::class, ['direction' => 'direction', 'days' => 'days']],
        'sales' => [C\SalesCondition::class, ['minSales' => 'count']],
        'voteAverage' => [C\VoteAverageCondition::class, ['average' => 'average']],
        'weight' => [C\WeightCondition::class, ['minWeight' => 'size', 'maxWeight' => 'size']],
        'height' => [C\HeightCondition::class, ['minHeight' => 'size', 'maxHeight' => 'size']],
        'width' => [C\WidthCondition::class, ['minWidth' => 'size', 'maxWidth' => 'size']],
        'length' => [C\LengthCondition::class, ['minLength' => 'size', 'maxLength' => 'size']],
    ];

    /**
     * Parameter that tells several conditions of one type apart; the other types are possible once.
     */
    private const REPEATED_BY = ['property' => 'groupId', 'productAttribute' => 'field'];

    /**
     * Operators that compare parts of a text, whatever the type of the column is.
     */
    private const TEXT_OPERATORS = ['STARTS_WITH', 'ENDS_WITH', 'CONTAINS'];

    /**
     * @param array<string, string> $attributeColumns columns of s_articles_attributes in lower case => type of the free
     *                                                text field, e.g. "string", "integer" or "date"
     */
    public function __construct(private readonly array $attributeColumns = [])
    {
    }

    /**
     * Types and their parameters, for the form of the client. "repeatedBy": the type is possible several times, once
     * per value of this parameter.
     *
     * @return list<array{type: string, parameters: object, repeatedBy: string|null}>
     */
    public static function describe(): array
    {
        $types = [];
        foreach (self::TYPES as $type => [, $parameters]) {
            $types[] = ['type' => $type, 'parameters' => (object) $parameters, 'repeatedBy' => self::REPEATED_BY[$type] ?? null];
        }

        return $types;
    }

    /**
     * Stored conditions as conditions of the API; the rest as unsupported, by the stored key.
     *
     * @return array{conditions: list<array<string, mixed>>, unsupported: array<string, mixed>}
     */
    public function fromStored(?string $json): array
    {
        $result = ['conditions' => [], 'unsupported' => []];
        $stored = $json !== null && $json !== '' ? json_decode($json, true) : [];
        if (!\is_array($stored)) {
            return $result;
        }
        $classes = array_combine(array_map(static fn (array $definition): string => $definition[0], self::TYPES), array_keys(self::TYPES));
        $keys = [];
        foreach ($stored as $key => $arguments) {
            [$class, $suffix] = explode('|', (string) $key, 2) + [1 => ''];
            $type = $classes[ltrim($class, '\\')] ?? null;
            $checked = null;
            if ($type !== null && $arguments !== null) {
                $checked = $this->checkOne(['type' => $type] + self::arguments($type, \is_array($arguments) ? $arguments : [], $suffix), '');
            }
            if ($checked === null || $checked['errors'] !== [] || isset($keys[self::key($checked['condition'])])) {
                $result['unsupported'][(string) $key] = $arguments;
                continue;
            }
            $keys[self::key($checked['condition'])] = true;
            $result['conditions'][] = $checked['condition'];
        }

        return $result;
    }

    /**
     * Checks the conditions of a request.
     *
     * @return array{conditions: list<array<string, mixed>>, errors: list<array{field: string, code: string}>}
     */
    public function check(mixed $input, string $field = 'conditions'): array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            return ['conditions' => [], 'errors' => [['field' => $field, 'code' => 'type']]];
        }
        if (\count($input) > self::MAX_CONDITIONS) {
            return ['conditions' => [], 'errors' => [['field' => $field, 'code' => 'too_many']]];
        }
        $conditions = [];
        $errors = [];
        $keys = [];
        foreach ($input as $index => $condition) {
            $prefix = $field . '.' . $index . '.';
            $checked = $this->checkOne($condition, $prefix);
            if ($checked['errors'] !== []) {
                array_push($errors, ...$checked['errors']);
                continue;
            }
            $key = self::key($checked['condition']);
            if (isset($keys[$key])) {
                $errors[] = ['field' => $prefix . (self::REPEATED_BY[$checked['condition']['type']] ?? 'type'), 'code' => 'duplicate'];
                continue;
            }
            $keys[$key] = true;
            $conditions[] = $checked['condition'];
        }

        return ['conditions' => $conditions, 'errors' => $errors];
    }

    /**
     * Checked conditions (and kept unsupported ones) as stored JSON; null without any.
     *
     * @param list<array<string, mixed>> $conditions
     * @param array<string, mixed>       $unsupported
     * @param array<int, string>         $groupNames  names of the property groups; the Ext JS editor shows them
     */
    public function toStored(array $conditions, array $unsupported = [], array $groupNames = []): ?string
    {
        $stored = [];
        foreach ($conditions as $condition) {
            $arguments = $condition;
            unset($arguments['type']);
            if ($condition['type'] === 'property') {
                $arguments['groupName'] = $groupNames[(int) $condition['groupId']] ?? '';
            } elseif ($condition['type'] === 'productAttribute') {
                $arguments['type'] = $this->attributeColumns[(string) $condition['field']] ?? 'string';
                $arguments['value'] = self::mapValue($arguments['value'], fn (mixed $value): mixed => $this->isDateColumn((string) $condition['field']) && \is_string($value) ? self::storedDate($value) : $value);
            }
            $stored[self::key($condition)] = $arguments === [] ? 1 : $arguments;
        }
        $stored += $unsupported;

        return $stored === [] ? null : json_encode($stored, JSON_THROW_ON_ERROR);
    }

    /**
     * Condition objects for a search.
     *
     * @param list<array<string, mixed>> $conditions checked conditions
     *
     * @return list<ConditionInterface>
     */
    public static function create(array $conditions): array
    {
        $objects = [];
        foreach ($conditions as $condition) {
            $class = self::TYPES[(string) $condition['type']][0];
            $arguments = array_filter($condition, static fn (mixed $value): bool => $value !== null);
            unset($arguments['type']);
            if ($condition['type'] === 'property') {
                unset($arguments['groupId']);
            }
            // Named arguments; conditions without parameters have no constructor at all
            $object = (new ReflectionClass($class))->newInstanceArgs($arguments);
            \assert($object instanceof ConditionInterface);
            $objects[] = $object;
        }

        return $objects;
    }

    /**
     * Key in the stored JSON: the class, for property groups and free text fields with the group or field as suffix.
     *
     * @param array<string, mixed> $condition
     */
    private static function key(array $condition): string
    {
        $type = (string) $condition['type'];
        $class = self::TYPES[$type][0];

        return isset(self::REPEATED_BY[$type]) ? $class . '|' . $condition[self::REPEATED_BY[$type]] : $class;
    }

    /**
     * @return array{condition: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    private function checkOne(mixed $condition, string $prefix): array
    {
        if (!\is_array($condition) || !\is_string($condition['type'] ?? null) || !isset(self::TYPES[$condition['type']])) {
            return ['condition' => [], 'errors' => [['field' => $prefix . 'type', 'code' => 'option']]];
        }
        $type = $condition['type'];
        $definition = self::TYPES[$type][1];
        $result = ['type' => $type];
        $errors = [];
        foreach (array_keys($condition) as $name) {
            if ($name !== 'type' && !isset($definition[$name])) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'unknown'];
            }
        }
        foreach ($definition as $name => $kind) {
            $value = $condition[$name] ?? null;
            if ($kind === 'attributeValue') {
                $value = $this->attributeValue($condition, $value);
            }
            $code = $this->checkValue($kind, $value, $condition);
            if ($code !== null) {
                $errors[] = ['field' => $prefix . $name, 'code' => $code];
                continue;
            }
            $result[$name] = self::normalize($kind, $value);
        }
        if ($errors === []) {
            $errors = self::checkRange($definition, $result, $prefix);
        }

        return ['condition' => $result, 'errors' => $errors];
    }

    /**
     * Ranges need at least one bound; the search ignores a bound of 0.
     *
     * @param array<string, string> $definition
     * @param array<string, mixed>  $condition
     *
     * @return list<array{field: string, code: string}>
     */
    private static function checkRange(array $definition, array $condition, string $prefix): array
    {
        $names = array_keys(array_filter($definition, static fn (string $kind): bool => $kind === 'amount' || $kind === 'size'));
        if (\count($names) === 2) {
            [$from, $to] = [$condition[$names[0]], $condition[$names[1]]];
            if ($from === null && $to === null) {
                return [['field' => $prefix . $names[0], 'code' => 'required']];
            }
            if ($from !== null && $to !== null && $from > $to) {
                return [['field' => $prefix . $names[1], 'code' => 'range']];
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkValue(string $kind, mixed $value, array $condition): ?string
    {
        $required = $value === null ? 'required' : null;

        return match ($kind) {
            'amount', 'size' => $value === null || (\is_int($value) || \is_float($value)) && $value >= 0 && $value < 1e9 ? null : 'type',
            'ids' => ConditionValues::ids($value),
            'group' => $required ?? (\is_int($value) && $value > 0 ? null : 'type'),
            'days' => $required ?? (!\is_int($value) ? 'type' : ($value < 1 ? 'min' : ($value > 36500 ? 'max' : null))),
            'count' => $required ?? (!\is_int($value) ? 'type' : ($value < 1 ? 'min' : ($value > 1000000000 ? 'max' : null))),
            'average' => $required ?? (!\is_int($value) && !\is_float($value) ? 'type' : ($value < 1 ? 'min' : ($value > 5 ? 'max' : null))),
            'text' => ConditionValues::text($value),
            'direction' => $required ?? (\in_array($value, [C\ReleaseDateCondition::DIRECTION_PAST, C\ReleaseDateCondition::DIRECTION_FUTURE], true) ? null : 'option'),
            'field' => $value === null || $value === '' ? 'required' : (\is_string($value) && isset($this->attributeColumns[strtolower($value)]) ? null : 'option'),
            'attributeOperator' => $required ?? (\in_array($value, ConditionValues::ATTRIBUTE_OPERATORS, true) ? null : 'option'),
            'attributeValue' => $this->checkAttributeValue($condition, $value),
            default => 'type',
        };
    }

    /**
     * The search drops a condition without a value silently, so a value is always needed. An empty text is one only
     * for "is" and "is not", and only in a text field.
     *
     * @param array<string, mixed> $condition
     */
    private function checkAttributeValue(array $condition, mixed $value): ?string
    {
        $operator = $condition['operator'] ?? null;
        if ($value === null || $value === [] || ($value === '' && $operator !== '=' && $operator !== '!=')) {
            return 'required';
        }
        $type = $this->attributeColumns[strtolower(\is_string($condition['field'] ?? null) ? $condition['field'] : '')] ?? 'string';
        if ($value === '' && \in_array($type, ['integer', 'float', 'boolean', 'date', 'datetime'], true)) {
            return 'required';
        }
        $code = ConditionValues::attributeValue($operator, $value);
        if ($code !== null || \in_array($operator, self::TEXT_OPERATORS, true)) {
            return $code;
        }
        $values = array_filter(\is_array($value) ? $value : [$value], static fn (mixed $item): bool => $item !== null);
        foreach ($values as $item) {
            $valid = match ($type) {
                'integer', 'float' => is_numeric($item),
                'boolean' => $item === 0 || $item === 1,
                'date' => ConditionValues::isDate($item),
                'datetime' => \is_string($item) && preg_match('/^(\S+) ([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D', $item, $match) === 1 && ConditionValues::isDate($match[1]),
                default => true,
            };
            if (!$valid) {
                return 'type';
            }
        }
        if ($operator === 'BETWEEN' && \is_array($value) && isset($value['min'], $value['max']) && $value['min'] > $value['max']) {
            return 'range';
        }

        return null;
    }

    /**
     * Value of a free text field in the form of the API: empty bounds as null, numbers as numbers, yes and no as 1 and
     * 0, dates "YYYY-MM-DD" or "YYYY-MM-DD HH:MM:SS" (the Ext JS editor stores "YYYY-MM-DDTHH:MM:SS").
     *
     * @param array<string, mixed> $condition
     */
    private function attributeValue(array $condition, mixed $value): mixed
    {
        $operator = $condition['operator'] ?? null;
        if (\is_array($value) && !array_is_list($value)) {
            $value = array_map(static fn (mixed $bound): mixed => $bound === '' ? null : $bound, $value);
        }
        if (\in_array($operator, self::TEXT_OPERATORS, true)) {
            return $value;
        }
        $type = $this->attributeColumns[strtolower(\is_string($condition['field'] ?? null) ? $condition['field'] : '')] ?? 'string';
        $value = self::mapValue($value, static fn (mixed $item): mixed => match (true) {
            \is_string($item) && is_numeric($item) && \in_array($type, ['integer', 'float'], true) => $item + 0,
            $type === 'boolean' && \in_array($item, [true, '1'], true) => 1,
            $type === 'boolean' && \in_array($item, [false, '0'], true) => 0,
            \is_string($item) && $type === 'date' && preg_match('/^(\d{4}-\d{2}-\d{2})[T ]\d{2}:\d{2}/', $item, $match) === 1 => $match[1],
            \is_string($item) && $type === 'datetime' && preg_match('/^(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}:\d{2})(:\d{2})?)?/', $item, $match) === 1 => $match[1] . ' ' . ($match[2] ?? '00:00') . ($match[3] ?? ':00'),
            default => $item,
        });
        // A list from the Ext JS editor may be a single text
        if (($operator === 'IN' || $operator === 'NOT IN') && \is_array($value) && array_is_list($value)) {
            $value = array_values(array_unique(array_map(static fn (mixed $item): mixed => \is_string($item) ? trim($item) : $item, $value), SORT_REGULAR));
        }

        return $value;
    }

    /**
     * @param callable(mixed): mixed $map
     */
    private static function mapValue(mixed $value, callable $map): mixed
    {
        return \is_array($value) ? array_map($map, $value) : $map($value);
    }

    private function isDateColumn(string $field): bool
    {
        return \in_array($this->attributeColumns[$field] ?? null, ['date', 'datetime'], true);
    }

    /**
     * "2026-01-05" and "2026-01-05 08:00:00" as the date fields of the Ext JS editor read them.
     */
    private static function storedDate(string $value): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', \strlen($value) === 10 ? $value . ' 00:00:00' : $value);

        return $date !== false ? $date->format('Y-m-d\TH:i:s') : $value;
    }

    private static function normalize(string $kind, mixed $value): mixed
    {
        return match ($kind) {
            'amount' => (float) $value > 0 ? round((float) $value, 2) : null,
            'size' => (float) $value > 0 ? round((float) $value, 3) : null,
            'average' => round((float) $value, 1),
            'ids' => array_values(array_unique($value)),
            'text' => trim($value),
            'field' => strtolower($value),
            'attributeValue' => \is_array($value) && !array_is_list($value) ? ['min' => $value['min'] ?? null, 'max' => $value['max'] ?? null] : $value,
            default => $value,
        };
    }

    /**
     * Stored arguments without those only the Ext JS editor needs, with numbers it stored as text as numbers.
     *
     * @param array<mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private static function arguments(string $type, array $arguments, string $suffix): array
    {
        $integer = static fn (mixed $value): mixed => \is_string($value) && ctype_digit($value) ? (int) $value : (\is_float($value) && floor($value) === $value ? (int) $value : $value);
        $float = static fn (mixed $value): mixed => \is_string($value) && is_numeric($value) ? (float) $value : ($value === '' ? null : $value);
        if ($type === 'property') {
            unset($arguments['groupName']);
            $arguments['groupId'] ??= $suffix;
        } elseif ($type === 'productAttribute') {
            unset($arguments['type']);
        }
        $result = [];
        foreach (self::TYPES[$type][1] === [] ? [] : $arguments as $name => $value) {
            $result[(string) $name] = match (self::TYPES[$type][1][$name] ?? null) {
                'ids' => \is_array($value) ? array_values(array_map($integer, $value)) : $value,
                'group', 'days', 'count' => $integer($value),
                'amount', 'size', 'average' => $float($value),
                default => $value,
            };
        }

        return $result;
    }
}
