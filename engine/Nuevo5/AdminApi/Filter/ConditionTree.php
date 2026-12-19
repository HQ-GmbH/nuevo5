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

namespace Nuevo5\AdminApi\Filter;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use InvalidArgumentException;

/**
 * Filter builder (step C3c12, docs/BACKEND-ARCHITEKTUR.md): checks conditions sent by a client against a fixed list
 * of fields ({@see FilterField}) and turns them into a parameterised condition of a DBAL query. It replaces the query
 * language of the Ext JS article overview (ARTICLE.ACTIVE ISTRUE …): no free expressions, field names and operators
 * only from the lists of the server, every value bound as a parameter.
 *
 * Format (JSON): {"match": "all"|"any", "conditions": [condition or group, …]} with a condition
 * {"field": "inStock", "operator": "lte", "value": 0} and, for fields with a parameter, "parameter" (e.g. the
 * customer group of a price). Groups contain groups up to MAX_DEPTH levels (the root counts as the first).
 *
 * Error codes (field "<prefix>.<index>…"): "type", "unknown" (field or key), "option" (operator, parameter, value not
 * allowed), "required" (value missing or empty), "length" (too many conditions or values, text too long), "depth",
 * "min"/"max" (number out of range), "format" (date).
 *
 * Kept independent of articles so that the rule engine (docs/ROADMAP.md) can use it with its own fields.
 */
final class ConditionTree
{
    public const MAX_CONDITIONS = 40;

    public const MAX_DEPTH = 3;

    public const MAX_VALUES = 100;

    public const MAX_TEXT = 255;

    private const MAX_NUMBER = 1000000000000.0;

    /**
     * @var array<string, FilterField>
     */
    private readonly array $fields;

    /**
     * @param list<FilterField> $fields
     */
    public function __construct(array $fields)
    {
        $byName = [];
        foreach ($fields as $field) {
            if (isset($byName[$field->name])) {
                throw new InvalidArgumentException(sprintf('Filter field "%s" is defined twice.', $field->name));
            }
            $byName[$field->name] = $field;
        }
        $this->fields = $byName;
    }

    public function field(string $name): ?FilterField
    {
        return $this->fields[$name] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function describe(): array
    {
        return array_values(array_map(static fn (FilterField $field): array => $field->describe(), $this->fields));
    }

    /**
     * Checks a tree sent by a client. Without errors "group" is the checked tree (an empty group filters nothing).
     *
     * @return array{group: ConditionGroup|null, errors: list<array{field: string, code: string}>}
     */
    public function parse(mixed $input, string $prefix = 'conditions'): array
    {
        $errors = [];
        $group = $this->parseGroup($input, $prefix, 1, $errors);
        if ($group !== null && $group->count() > self::MAX_CONDITIONS) {
            $errors[] = ['field' => $prefix, 'code' => 'length'];
        }

        return ['group' => $errors === [] ? $group : null, 'errors' => $errors];
    }

    /**
     * Adds the conditions of the group to the query (AND with the conditions it already has).
     */
    public function apply(QueryBuilder $builder, ConditionGroup $group): void
    {
        $condition = $this->compile($builder, $group);
        if ($condition !== null) {
            $builder->andWhere($condition);
        }
    }

    /**
     * SQL of the group with named parameters bound to $builder, or null for an empty group.
     */
    public function compile(QueryBuilder $builder, ConditionGroup $group): ?string
    {
        $parts = [];
        foreach ($group->conditions as $condition) {
            $part = $condition instanceof ConditionGroup ? $this->compile($builder, $condition) : $this->compileCondition($builder, $condition);
            if ($part !== null) {
                $parts[] = $part;
            }
        }
        if ($parts === []) {
            return null;
        }

        return '(' . implode($group->match === ConditionGroup::ANY ? ' OR ' : ' AND ', $parts) . ')';
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    private function parseGroup(mixed $input, string $path, int $depth, array &$errors): ?ConditionGroup
    {
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            $errors[] = ['field' => $path, 'code' => 'type'];

            return null;
        }
        foreach (array_keys($input) as $key) {
            if ($key !== 'match' && $key !== 'conditions') {
                $errors[] = ['field' => $path . '.' . $key, 'code' => 'unknown'];
            }
        }
        $match = $input['match'] ?? ConditionGroup::ALL;
        if ($match !== ConditionGroup::ALL && $match !== ConditionGroup::ANY) {
            $errors[] = ['field' => $path . '.match', 'code' => 'option'];
            $match = ConditionGroup::ALL;
        }
        $items = $input['conditions'] ?? [];
        if (!\is_array($items) || !array_is_list($items)) {
            $errors[] = ['field' => $path . '.conditions', 'code' => 'type'];

            return null;
        }
        if (\count($items) > self::MAX_CONDITIONS) {
            $errors[] = ['field' => $path . '.conditions', 'code' => 'length'];

            return null;
        }

        $conditions = [];
        foreach ($items as $index => $item) {
            $itemPath = $path . '.conditions.' . $index;
            if (\is_array($item) && \array_key_exists('conditions', $item)) {
                if ($depth >= self::MAX_DEPTH) {
                    $errors[] = ['field' => $itemPath, 'code' => 'depth'];
                    continue;
                }
                $condition = $this->parseGroup($item, $itemPath, $depth + 1, $errors);
            } else {
                $condition = $this->parseCondition($item, $itemPath, $errors);
            }
            if ($condition !== null) {
                $conditions[] = $condition;
            }
        }

        return new ConditionGroup((string) $match, $conditions);
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    private function parseCondition(mixed $input, string $path, array &$errors): ?Condition
    {
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            $errors[] = ['field' => $path, 'code' => 'type'];

            return null;
        }
        foreach (array_keys($input) as $key) {
            if (!\in_array($key, ['field', 'operator', 'value', 'parameter'], true)) {
                $errors[] = ['field' => $path . '.' . $key, 'code' => 'unknown'];
            }
        }
        $name = $input['field'] ?? null;
        $field = \is_string($name) ? ($this->fields[$name] ?? null) : null;
        if ($field === null) {
            $errors[] = ['field' => $path . '.field', 'code' => 'unknown'];

            return null;
        }
        $operator = $input['operator'] ?? null;
        if (!\is_string($operator) || !\in_array($operator, $field->operators(), true)) {
            $errors[] = ['field' => $path . '.operator', 'code' => 'option'];

            return null;
        }

        $parameter = $input['parameter'] ?? null;
        if ($field->parameter === null) {
            if ($parameter !== null) {
                $errors[] = ['field' => $path . '.parameter', 'code' => 'unknown'];

                return null;
            }
        } elseif (!\is_string($parameter) || !\in_array($parameter, array_column($field->parameterOptions ?? [], 'value'), true)) {
            $errors[] = ['field' => $path . '.parameter', 'code' => 'option'];

            return null;
        }

        $count = \count($errors);
        $value = $this->value($field, $operator, $input['value'] ?? null, $path . '.value', $errors);
        if (\count($errors) > $count) {
            return null;
        }

        return new Condition($field, $operator, $value, $parameter);
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     *
     * @return bool|int|float|string|list<int|string>|null
     */
    private function value(FilterField $field, string $operator, mixed $value, string $path, array &$errors): bool|int|float|string|array|null
    {
        if ($operator === 'empty' || $operator === 'notEmpty') {
            if ($value !== null) {
                $errors[] = ['field' => $path, 'code' => 'type'];
            }

            return null;
        }
        if ($value === null) {
            $errors[] = ['field' => $path, 'code' => 'required'];

            return null;
        }

        switch ($field->type) {
            case FilterField::TYPE_BOOLEAN:
                if (!\is_bool($value)) {
                    $errors[] = ['field' => $path, 'code' => 'type'];
                }

                return $value === true;
            case FilterField::TYPE_INTEGER:
                if (!\is_int($value)) {
                    $errors[] = ['field' => $path, 'code' => 'type'];

                    return null;
                }
                if (abs($value) > self::MAX_NUMBER) {
                    $errors[] = ['field' => $path, 'code' => $value < 0 ? 'min' : 'max'];
                }

                return $value;
            case FilterField::TYPE_NUMBER:
                if ((!\is_int($value) && !\is_float($value)) || !is_finite((float) $value)) {
                    $errors[] = ['field' => $path, 'code' => 'type'];

                    return null;
                }
                if (abs((float) $value) > self::MAX_NUMBER) {
                    $errors[] = ['field' => $path, 'code' => $value < 0 ? 'min' : 'max'];
                }

                return $value;
            case FilterField::TYPE_DATE:
                if (!\is_string($value)) {
                    $errors[] = ['field' => $path, 'code' => 'type'];

                    return null;
                }
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if ($date === false || $date->format('Y-m-d') !== $value) {
                    $errors[] = ['field' => $path, 'code' => 'format'];
                }

                return $value;
            case FilterField::TYPE_OPTION:
                return $this->optionValues($field, $value, $path, $errors);
        }

        if (!\is_string($value)) {
            $errors[] = ['field' => $path, 'code' => 'type'];

            return null;
        }
        if (mb_strlen($value) > self::MAX_TEXT) {
            $errors[] = ['field' => $path, 'code' => 'length'];
        } elseif ($value === '') {
            // "is empty" has its own operator
            $errors[] = ['field' => $path, 'code' => 'required'];
        }

        return $value;
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<int|string>
     */
    private function optionValues(FilterField $field, mixed $value, string $path, array &$errors): array
    {
        if (!\is_array($value) || !array_is_list($value) || $value === []) {
            $errors[] = ['field' => $path, 'code' => \is_array($value) && $value === [] ? 'required' : 'type'];

            return [];
        }
        if (\count($value) > self::MAX_VALUES) {
            $errors[] = ['field' => $path, 'code' => 'length'];

            return [];
        }
        $allowed = $field->options !== null ? array_column($field->options, 'value') : null;
        $values = [];
        foreach ($value as $index => $item) {
            if ($field->optionType === FilterField::OPTION_ID ? !\is_int($item) || $item < 1 : !\is_string($item) || $item === '' || mb_strlen($item) > self::MAX_TEXT) {
                $errors[] = ['field' => $path . '.' . $index, 'code' => 'type'];
                continue;
            }
            if (!\is_int($item) && !\is_string($item)) {
                continue;
            }
            if ($allowed !== null && !\in_array($item, $allowed, true)) {
                $errors[] = ['field' => $path . '.' . $index, 'code' => 'option'];
                continue;
            }
            $values[] = $item;
        }

        return array_values(array_unique($values, SORT_REGULAR));
    }

    private function compileCondition(QueryBuilder $builder, Condition $condition): string
    {
        $field = $condition->field;
        $expression = $field->expression;
        $exists = $field->exists;
        if ($field->parameter !== null) {
            $parameter = $builder->createNamedParameter((string) $condition->parameter);
            $expression = str_replace('{parameter}', $parameter, $expression);
            $exists = $exists !== null ? str_replace('{parameter}', $parameter, $exists) : null;
        }

        // Every operator is a positive comparison, possibly negated: a negated condition also matches rows without
        // a value (NULL) and, for linked rows, records without any matching row.
        [$comparison, $negated] = $this->comparison($builder, $field, $expression, $condition->operator, $condition->value);
        if ($exists !== null) {
            return ($negated ? 'NOT EXISTS' : 'EXISTS') . ' (SELECT 1 ' . $exists . ' AND ' . $comparison . ')';
        }

        return $negated ? '((' . $comparison . ') IS NOT TRUE)' : '(' . $comparison . ')';
    }

    /**
     * @param bool|int|float|string|list<int|string>|null $value
     *
     * @return array{0: string, 1: bool} comparison and whether it is negated
     */
    private function comparison(QueryBuilder $builder, FilterField $field, string $expression, string $operator, bool|int|float|string|array|null $value): array
    {
        if ($field->type === FilterField::TYPE_BOOLEAN) {
            return ['COALESCE(' . $expression . ', 0) = 1', $value !== true];
        }
        if ($operator === 'empty' || $operator === 'notEmpty') {
            $present = match ($field->type) {
                FilterField::TYPE_TEXT => $expression . ' IS NOT NULL AND ' . $expression . " <> ''",
                FilterField::TYPE_OPTION => $field->optionType === FilterField::OPTION_ID ? 'COALESCE(' . $expression . ', 0) > 0' : 'COALESCE(' . $expression . ", '') <> ''",
                default => $expression . ' IS NOT NULL',
            };

            return [$present, $operator === 'empty'];
        }
        if (\is_array($value)) {
            $type = $field->optionType === FilterField::OPTION_ID ? ArrayParameterType::INTEGER : ArrayParameterType::STRING;

            return [$expression . ' IN (' . $builder->createNamedParameter($value, $type) . ')', $operator === 'notIn'];
        }

        $like = static fn (string $pattern): string => $expression . ' LIKE ' . $builder->createNamedParameter($pattern);
        $text = (string) $value;

        return match ($operator) {
            'contains' => [$like('%' . self::escapeLike($text) . '%'), false],
            'notContains' => [$like('%' . self::escapeLike($text) . '%'), true],
            'startsWith' => [$like(self::escapeLike($text) . '%'), false],
            'endsWith' => [$like('%' . self::escapeLike($text)), false],
            'eq', 'ne' => [$expression . ' = ' . $this->parameter($builder, $value), $operator === 'ne'],
            'lt' => [$expression . ' < ' . $this->parameter($builder, $value), false],
            'lte' => [$expression . ' <= ' . $this->parameter($builder, $value), false],
            'gt' => [$expression . ' > ' . $this->parameter($builder, $value), false],
            'gte' => [$expression . ' >= ' . $this->parameter($builder, $value), false],
            default => throw new InvalidArgumentException(sprintf('Unknown operator "%s".', $operator)),
        };
    }

    private function parameter(QueryBuilder $builder, bool|int|float|string|null $value): string
    {
        if (\is_int($value)) {
            return $builder->createNamedParameter($value, ParameterType::INTEGER);
        }
        if (\is_float($value)) {
            // Bound as text: MySQL compares it as a decimal number
            return $builder->createNamedParameter(rtrim(rtrim(sprintf('%.6F', $value), '0'), '.'));
        }

        return $builder->createNamedParameter((string) $value);
    }

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
