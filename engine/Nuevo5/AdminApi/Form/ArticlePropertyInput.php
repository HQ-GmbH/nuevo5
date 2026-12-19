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
 * Properties of an article (step C3c7, docs/BACKEND-ARCHITEKTUR.md): checks the request body and sorts values as the
 * shop does.
 *
 * Terms as in the core: a property group ("Eigenschaftengruppe", s_filter, called "set" in the storefront bundle)
 * has properties ("Eigenschaften", s_filter_options) through s_filter_relations; each property has values
 * (s_filter_values). An article has one group (s_articles.filtergroupID) and values (s_filter_articles).
 */
final class ArticlePropertyInput
{
    /**
     * Sort modes of a property group (s_filter.sortmode), as Shopware\Bundle\StoreFrontBundle\Struct\Property\Set.
     */
    public const SORT_ALPHANUMERIC = 0;

    public const SORT_NUMERIC = 1;

    public const SORT_POSITION = 3;

    /**
     * Length of s_filter_values.value.
     */
    public const VALUE_LENGTH = 255;

    /**
     * Values in one request, as a limit against oversized bodies.
     */
    public const MAX_VALUES = 1000;

    /**
     * Checks the body of PUT /articles/{id}/properties: "groupId" (id or null) and "values", a list of
     * {optionId, id} for existing values or {optionId, value} for a new value (created on saving, or the existing
     * value of the property with the same text, as the Ext JS module and the article resource do).
     *
     * @param array<string, mixed> $body
     *
     * @return array{groupId: int|null, values: list<array{optionId: int, id: int|null, value: string|null}>, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body): array
    {
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['groupId', 'values'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }

        $groupId = null;
        if (!\array_key_exists('groupId', $body)) {
            $errors[] = ['field' => 'groupId', 'code' => 'required'];
        } elseif ($body['groupId'] !== null) {
            $groupId = self::id($body['groupId']);
            if ($groupId === null) {
                $errors[] = ['field' => 'groupId', 'code' => 'type'];
            }
        }

        $values = [];
        $input = $body['values'] ?? [];
        if (!\is_array($input) || !array_is_list($input)) {
            $errors[] = ['field' => 'values', 'code' => 'type'];
            $input = [];
        } elseif (\count($input) > self::MAX_VALUES) {
            $errors[] = ['field' => 'values', 'code' => 'too_many'];
            $input = [];
        }
        if ($groupId === null && $input !== [] && !\in_array('groupId', array_column($errors, 'field'), true)) {
            // Without a group the article has no values, as in the Ext JS module
            $errors[] = ['field' => 'values', 'code' => 'no_group'];
        }

        $seen = [];
        foreach ($input as $index => $row) {
            $field = 'values.' . $index;
            if (!\is_array($row)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            $optionId = self::id($row['optionId'] ?? null);
            if ($optionId === null) {
                $errors[] = ['field' => $field . '.optionId', 'code' => 'required'];
                continue;
            }
            $id = null;
            $value = null;
            if (\array_key_exists('id', $row) && $row['id'] !== null) {
                $id = self::id($row['id']);
                if ($id === null) {
                    $errors[] = ['field' => $field . '.id', 'code' => 'type'];
                    continue;
                }
                $key = 'id:' . $id;
            } else {
                $value = \is_string($row['value'] ?? null) ? trim($row['value']) : null;
                if ($value === null || $value === '') {
                    $errors[] = ['field' => $field . '.value', 'code' => 'required'];
                    continue;
                }
                if (mb_strlen($value) > self::VALUE_LENGTH) {
                    $errors[] = ['field' => $field . '.value', 'code' => 'too_long'];
                    continue;
                }
                $key = 'value:' . $optionId . ':' . mb_strtolower($value);
            }
            // The same value twice is assigned once
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $values[] = ['optionId' => $optionId, 'id' => $id, 'value' => $value];
        }

        return ['groupId' => $groupId, 'values' => $values, 'errors' => $errors];
    }

    /**
     * Sorts the values of one property as the shop shows them (PropertyHydrator::sortOptions): by position, as
     * numbers (comma as decimal separator) or alphanumerically (natural order, case-insensitive). Ties by id.
     *
     * @template T of array{id: int, value: string, position: int}
     *
     * @param list<T> $values
     *
     * @return list<T>
     */
    public static function sort(array $values, int $sortMode): array
    {
        usort($values, static function (array $a, array $b) use ($sortMode): int {
            $result = match ($sortMode) {
                self::SORT_POSITION => $a['position'] <=> $b['position'],
                self::SORT_NUMERIC => (float) str_replace(',', '.', $a['value']) <=> (float) str_replace(',', '.', $b['value']),
                default => strnatcasecmp($a['value'], $b['value']),
            };

            return $result !== 0 ? $result : $a['id'] <=> $b['id'];
        });

        return $values;
    }

    /**
     * Positive whole number from JSON (number or digits), else null.
     */
    public static function id(mixed $value): ?int
    {
        if (\is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (\is_string($value) && preg_match('/^[1-9]\d{0,9}$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
