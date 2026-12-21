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

use LogicException;

/**
 * Conditions between the fields of a form ("visibleWhen", "requiredWhen"): lists of {field, op, value} that must all
 * be true. The new backend evaluates the same rules; tests/Unit/AdminApi/FieldConditionTest.php has the shared cases.
 */
final class FieldCondition
{
    private const OPERATORS = ['eq', 'ne', 'in', 'notEmpty'];

    /**
     * Compares with type: 1 and true are different, so are "smtp" and "SMTP". Whole numbers are equal to decimal
     * numbers of the same value, because JSON does not tell them apart.
     *
     * @param array<string, mixed> $condition
     */
    public static function matches(array $condition, mixed $value): bool
    {
        $expected = $condition['value'] ?? null;

        return match ($condition['op'] ?? null) {
            'eq' => self::same($value, $expected),
            'ne' => !self::same($value, $expected),
            'in' => \is_array($expected) && array_filter($expected, static fn (mixed $item): bool => self::same($value, $item)) !== [],
            'notEmpty' => $value !== null && $value !== '' && $value !== [],
            default => throw new LogicException('Unknown operator of a field condition.'),
        };
    }

    /**
     * Visibility of every field; a field that depends on a hidden field is hidden too.
     *
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed>       $values new values, for the other fields the stored ones
     *
     * @return array<string, bool> by field name
     */
    public static function visibility(array $fields, array $values): array
    {
        $byName = self::byName($fields);
        $visible = [];
        foreach (array_keys($byName) as $name) {
            self::resolve((string) $name, $byName, $values, $visible, []);
        }

        return $visible;
    }

    /**
     * Names of the visible fields without a value that are required, always or by condition.
     *
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed>       $values
     *
     * @return list<string>
     */
    public static function missing(array $fields, array $values): array
    {
        $visible = self::visibility($fields, $values);
        $missing = [];
        foreach (self::byName($fields) as $name => $field) {
            $name = (string) $name;
            if (!$visible[$name] || self::matches(['op' => 'notEmpty'], $values[$name] ?? null)) {
                continue;
            }
            $required = ($field['required'] ?? false) === true;
            if (!$required && self::conditions($field, 'requiredWhen') !== []) {
                $required = self::all(self::conditions($field, 'requiredWhen'), $values, $visible);
            }
            if ($required) {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    /**
     * Mistakes in the description of a form are mistakes in the code: unknown fields and operators, values that
     * cannot be compared, conditions in a circle.
     *
     * @param list<array<string, mixed>> $fields
     * @param list<array<string, mixed>> $groups
     */
    public static function assertValid(array $fields, array $groups = []): void
    {
        $byName = self::byName($fields);
        $groupNames = array_column($groups, 'name');
        foreach ($byName as $name => $field) {
            if (isset($field['group']) && !\in_array($field['group'], $groupNames, true)) {
                throw new LogicException(sprintf('The field "%s" names an unknown group.', $name));
            }
            foreach (['visibleWhen', 'requiredWhen'] as $kind) {
                foreach (self::conditions($field, $kind) as $condition) {
                    $target = $condition['field'] ?? null;
                    if (!\is_string($target) || !isset($byName[$target])) {
                        throw new LogicException(sprintf('A condition of the field "%s" names an unknown field.', $name));
                    }
                    if (!\in_array($condition['op'] ?? null, self::OPERATORS, true)) {
                        throw new LogicException(sprintf('A condition of the field "%s" has an unknown operator.', $name));
                    }
                    $expected = $condition['value'] ?? null;
                    foreach ($condition['op'] === 'in' ? (\is_array($expected) ? $expected : [[]]) : [$expected] as $item) {
                        if ($item !== null && !\is_scalar($item)) {
                            throw new LogicException(sprintf('A condition of the field "%s" has a value that cannot be compared.', $name));
                        }
                    }
                }
            }
        }
        self::visibility($fields, []);
    }

    /**
     * @param array<string, array<string, mixed>> $byName
     * @param array<string, mixed>                $values
     * @param array<string, bool>                 $visible
     * @param list<string>                        $path
     */
    private static function resolve(string $name, array $byName, array $values, array &$visible, array $path): bool
    {
        if (isset($visible[$name])) {
            return $visible[$name];
        }
        if (\in_array($name, $path, true)) {
            throw new LogicException(sprintf('The conditions of the field "%s" form a circle.', $name));
        }
        $result = true;
        foreach (self::conditions($byName[$name] ?? [], 'visibleWhen') as $condition) {
            $target = (string) ($condition['field'] ?? '');
            if (!isset($byName[$target])) {
                throw new LogicException(sprintf('A condition of the field "%s" names an unknown field.', $name));
            }
            // Every field is resolved, so that a circle is found with every set of values
            $shown = self::resolve($target, $byName, $values, $visible, [...$path, $name]);
            $result = $result && $shown && self::matches($condition, $values[$target] ?? null);
        }

        return $visible[$name] = $result;
    }

    /**
     * @param list<array<string, mixed>> $conditions
     * @param array<string, mixed>       $values
     * @param array<string, bool>        $visible
     */
    private static function all(array $conditions, array $values, array $visible): bool
    {
        foreach ($conditions as $condition) {
            $target = (string) ($condition['field'] ?? '');
            if (!($visible[$target] ?? false) || !self::matches($condition, $values[$target] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $field
     *
     * @return list<array<string, mixed>>
     */
    private static function conditions(array $field, string $kind): array
    {
        return \is_array($field[$kind] ?? null) ? array_values(array_filter($field[$kind], \is_array(...))) : [];
    }

    /**
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, array<string, mixed>>
     */
    private static function byName(array $fields): array
    {
        $byName = [];
        foreach ($fields as $field) {
            $byName[(string) $field['name']] = $field;
        }

        return $byName;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if ((\is_int($a) || \is_float($a)) && (\is_int($b) || \is_float($b))) {
            return (float) $a === (float) $b;
        }

        return !\is_array($a) && $a === $b;
    }
}
