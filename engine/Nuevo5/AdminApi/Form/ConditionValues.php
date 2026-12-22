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

/**
 * Checks of single values that the conditions of customer streams and of product streams have in common.
 */
final class ConditionValues
{
    public const MAX_VALUES = 500;
    public const MAX_TEXT = 255;
    public const COMPARE = ['=', '!=', '<', '<=', '>', '>='];
    public const ATTRIBUTE_OPERATORS = ['=', '!=', '<', '<=', '>', '>=', 'IN', 'NOT IN', 'BETWEEN', 'STARTS_WITH', 'ENDS_WITH', 'CONTAINS'];

    /**
     * Not empty and not too long.
     *
     * @phpstan-assert-if-true non-empty-list<mixed> $value
     */
    public static function isList(mixed $value): bool
    {
        return \is_array($value) && $value !== [] && array_is_list($value) && \count($value) <= self::MAX_VALUES;
    }

    /**
     * Error code of a list of record ids, null if it is valid.
     */
    public static function ids(mixed $value): ?string
    {
        if ($value === null || $value === []) {
            return 'required';
        }

        return self::isList($value) && array_filter($value, static fn (mixed $id): bool => !\is_int($id) || $id < 1) === [] ? null : 'type';
    }

    /**
     * Error code of a text, null if it is valid.
     */
    public static function text(mixed $value): ?string
    {
        if (\is_string($value) && trim($value) !== '') {
            return mb_strlen($value) <= self::MAX_TEXT ? null : 'length';
        }

        return $value === null || $value === '' ? 'required' : 'type';
    }

    /**
     * {min, max} with at least one bound, as the BETWEEN operator of the search needs it.
     *
     * @param callable(mixed): bool $valid
     */
    public static function range(mixed $value, callable $valid): ?string
    {
        if (!\is_array($value) || array_is_list($value) || array_diff(array_keys($value), ['min', 'max']) !== []) {
            return 'type';
        }
        $bounds = array_filter($value, static fn (mixed $bound): bool => $bound !== null);
        if ($bounds === []) {
            return 'required';
        }
        foreach ($bounds as $bound) {
            if (!$valid($bound)) {
                return 'type';
            }
        }

        return null;
    }

    /**
     * Value a free text field is compared with: a list for IN and NOT IN, {min, max} for BETWEEN, else text or a number.
     */
    public static function attributeValue(mixed $operator, mixed $value): ?string
    {
        return match ($operator) {
            'IN', 'NOT IN' => self::isList($value) && array_filter($value, static fn (mixed $item): bool => !self::isScalar($item)) === [] ? null : 'type',
            'BETWEEN' => self::range($value, self::isScalar(...)),
            '=', '!=' => $value === null || self::isScalar($value) ? null : 'type',
            default => self::isScalar($value) ? null : ($value === null ? 'required' : 'type'),
        };
    }

    public static function isDate(mixed $value): bool
    {
        $date = \is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1 ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private static function isScalar(mixed $value): bool
    {
        return (\is_string($value) && mb_strlen($value) <= self::MAX_TEXT) || \is_int($value) || \is_float($value);
    }
}
