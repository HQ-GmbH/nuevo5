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
 * Prices of the main variant (step C3c3, docs/BACKEND-ARCHITEKTUR.md): the price model of Shopware 5 with one table
 * of graduated prices per customer group (s_articles_prices, "from" and "to"), crossed-out price (pseudo price),
 * discount in percent and the price "before" (regulation price).
 *
 * A client sends the rows of all customer groups with "from" only; "to" follows from the next row of the same group
 * ("beliebig" for the last one), as the price grid of the Ext JS module computes it. Amounts are given as the customer
 * group enters them: gross if the group has "tax input" (s_core_customergroups.taxinput), otherwise net. The REST
 * resource converts gross amounts to net when saving (Variant::mergePriceData), the same way as the Ext JS backend.
 *
 * merge() keeps the stored price rows (same customer group and "from") instead of replacing them, so that the price
 * history (R7, PriceHistorySubscriber) sees changes of a price step and not a removal followed by a new price. An
 * amount equal to the stored one rounded to two decimals (in the input mode of the group) keeps the stored value:
 * the forms show two decimals, and converting gross to net again would change the net price by rounding only.
 */
final class ArticlePriceInput
{
    /**
     * Rows per customer group; the Ext JS module had no limit, shops use a handful.
     */
    public const MAX_ROWS = 100;

    public const MAX_AMOUNT = 1000000000.0;

    public const MAX_QUANTITY = 1000000000;

    private const FIELDS = ['customerGroupKey', 'from', 'to', 'price', 'pseudoPrice', 'percent', 'regulationPrice'];

    /**
     * Checks the price rows sent by a client.
     *
     * Error codes (field "prices.<index>.<name>" or "prices.<group key>"): "type", "unknown", "option" (unknown
     * customer group), "first" (the first row of a group must start at quantity 1), "order" (quantities must rise
     * within a group), "min", "max", "required" (a customer group that needs prices has none), "length" (too many rows).
     *
     * @param array<string, bool> $groups         customer group key => tax input (gross)
     * @param list<string>        $requiredGroups customer groups that must have prices (fallback groups of the shops)
     *
     * @return array{rows: array<string, list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>>, errors: list<array{field: string, code: string}>}
     */
    public static function check(mixed $input, array $groups, array $requiredGroups): array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            return ['rows' => [], 'errors' => [['field' => 'prices', 'code' => 'type']]];
        }

        $rows = [];
        $errors = [];
        foreach ($input as $index => $row) {
            $field = 'prices.' . $index;
            if (!\is_array($row) || ($row !== [] && array_is_list($row))) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            foreach (array_keys($row) as $name) {
                if (!\in_array($name, self::FIELDS, true)) {
                    $errors[] = ['field' => $field . '.' . $name, 'code' => 'unknown'];
                }
            }
            $group = $row['customerGroupKey'] ?? null;
            if (!\is_string($group) || !\array_key_exists($group, $groups)) {
                $errors[] = ['field' => $field . '.customerGroupKey', 'code' => 'option'];
                continue;
            }

            $from = $row['from'] ?? null;
            if (!\is_int($from)) {
                $errors[] = ['field' => $field . '.from', 'code' => 'type'];
                continue;
            }
            $previous = isset($rows[$group]) ? $rows[$group][array_key_last($rows[$group])] : null;
            if ($previous === null && $from !== 1) {
                // As in the shop: the price from quantity 1 is the base of every table
                $errors[] = ['field' => $field . '.from', 'code' => 'first'];
            } elseif ($previous !== null && $from <= $previous['from']) {
                $errors[] = ['field' => $field . '.from', 'code' => 'order'];
            } elseif ($from > self::MAX_QUANTITY) {
                $errors[] = ['field' => $field . '.from', 'code' => 'max'];
            }

            $price = self::amount($row, 'price', $field, $errors, false);
            if ($price !== null && $price <= 0) {
                $errors[] = ['field' => $field . '.price', 'code' => 'min'];
            }
            $percent = self::amount($row, 'percent', $field, $errors, true);
            if ($percent !== null && $percent > 100) {
                $errors[] = ['field' => $field . '.percent', 'code' => 'max'];
            }

            $rows[$group] ??= [];
            $rows[$group][] = [
                'from' => $from,
                'price' => $price ?? 0.0,
                'pseudoPrice' => self::amount($row, 'pseudoPrice', $field, $errors, true),
                'percent' => $percent,
                'regulationPrice' => self::amount($row, 'regulationPrice', $field, $errors, true),
            ];
        }

        foreach ($rows as $group => $groupRows) {
            if (\count($groupRows) > self::MAX_ROWS) {
                $errors[] = ['field' => 'prices.' . $group, 'code' => 'length'];
            }
        }
        foreach ($requiredGroups as $group) {
            if (\array_key_exists($group, $groups) && !isset($rows[$group])) {
                $errors[] = ['field' => 'prices.' . $group, 'code' => 'required'];
            }
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * Price data for the REST resource (mainDetail.prices with "__options_prices" replace false) and the ids of the
     * stored rows to remove. Rows are matched by customer group and "from".
     *
     * @param array<string, list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>>                                 $rows
     * @param list<array{id: int, customerGroupKey: string, from: int, to: string, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}> $stored   net amounts as stored
     * @param array<string, bool>                                                                                                                                            $taxInput customer group key => tax input
     *
     * @return array{prices: list<array<string, mixed>>, remove: list<int>}
     */
    public static function merge(array $rows, array $stored, array $taxInput, float $taxRate): array
    {
        $byKey = [];
        foreach ($stored as $row) {
            $byKey[$row['customerGroupKey'] . '|' . $row['from']] = $row;
        }

        $prices = [];
        $kept = [];
        foreach ($rows as $group => $groupRows) {
            $gross = $taxInput[$group] ?? false;
            foreach ($groupRows as $index => $row) {
                $next = $groupRows[$index + 1] ?? null;
                // 0 is stored as "beliebig" by the resource (Variant::mergePriceData)
                $to = $next !== null ? $next['from'] - 1 : 0;
                $current = $byKey[$group . '|' . $row['from']] ?? null;

                if ($current === null) {
                    $data = ['customerGroupKey' => $group, 'from' => $row['from'], 'to' => $to, 'price' => $row['price']];
                    foreach (['pseudoPrice', 'percent', 'regulationPrice'] as $name) {
                        if ($row[$name] !== null) {
                            $data[$name] = $row[$name];
                        }
                    }
                    $prices[] = $data;
                    continue;
                }

                $kept[$current['id']] = true;
                // The resource sets the customer group "EK" for rows without key, so the key is always sent
                $data = ['id' => $current['id'], 'customerGroupKey' => $group, 'from' => $row['from']];
                if ((string) $current['to'] !== ($to === 0 ? 'beliebig' : (string) $to)) {
                    $data['to'] = $to;
                }
                foreach (['price', 'pseudoPrice', 'regulationPrice'] as $name) {
                    $storedValue = $current[$name];
                    $shown = $storedValue === null ? null : ($gross ? $storedValue * (100 + $taxRate) / 100 : $storedValue);
                    if (!self::sameAmount($row[$name], $shown)) {
                        // "no amount" is stored as 0, as the Ext JS backend does
                        $data[$name] = $row[$name] ?? 0.0;
                    }
                }
                if (!self::sameAmount($row['percent'], $current['percent'])) {
                    $data['percent'] = $row['percent'] ?? 0.0;
                }
                $prices[] = $data;
            }
        }

        $remove = [];
        foreach ($stored as $row) {
            if (!isset($kept[$row['id']])) {
                $remove[] = $row['id'];
            }
        }

        return ['prices' => $prices, 'remove' => $remove];
    }

    /**
     * Hints for graduated prices that are not lower than the step before (decided 19.12.2026: a warning, saving
     * stays possible; the Ext JS price grid refused them). Code "not_lower" with the customer group, the quantity of
     * the step and the quantity of the step before.
     *
     * @param iterable<array{customerGroupKey: string, from: int, price: float}> $rows
     *
     * @return list<array{customerGroupKey: string, from: int, previousFrom: int, code: string}>
     */
    public static function warnings(iterable $rows): array
    {
        $byGroup = [];
        foreach ($rows as $row) {
            $byGroup[$row['customerGroupKey']][] = $row;
        }
        $warnings = [];
        foreach ($byGroup as $group => $groupRows) {
            usort($groupRows, static fn (array $a, array $b): int => $a['from'] <=> $b['from']);
            $previous = null;
            foreach ($groupRows as $row) {
                if ($previous !== null && $row['price'] >= $previous['price'] - 0.0000001) {
                    $warnings[] = ['customerGroupKey' => (string) $group, 'from' => $row['from'], 'previousFrom' => $previous['from'], 'code' => 'not_lower'];
                }
                $previous = $row;
            }
        }

        return $warnings;
    }

    /**
     * Amount as the customer group enters it: gross if the group has tax input, otherwise net.
     */
    public static function shown(float $net, bool $gross, float $taxRate): float
    {
        return $gross ? $net * (100 + $taxRate) / 100 : $net;
    }

    /**
     * True if the sent amount is the stored one as the forms show it (two decimals); null and 0 both mean "none" for
     * the optional amounts.
     */
    private static function sameAmount(?float $sent, ?float $stored): bool
    {
        if ($sent === null || $stored === null) {
            return abs($sent ?? 0.0) < 0.0000001 && abs($stored ?? 0.0) < 0.0000001;
        }

        return abs($sent - round($stored, 2)) < 0.0000001;
    }

    /**
     * @param array<string, mixed>                     $row
     * @param list<array{field: string, code: string}> $errors
     */
    private static function amount(array $row, string $name, string $field, array &$errors, bool $optional): ?float
    {
        $value = $row[$name] ?? null;
        if ($value === null) {
            if (!$optional) {
                $errors[] = ['field' => $field . '.' . $name, 'code' => 'required'];
            }

            return null;
        }
        if ((!\is_int($value) && !\is_float($value)) || !is_finite((float) $value)) {
            $errors[] = ['field' => $field . '.' . $name, 'code' => 'type'];

            return null;
        }
        $value = (float) $value;
        if ($value < 0) {
            $errors[] = ['field' => $field . '.' . $name, 'code' => 'min'];

            return null;
        }
        if ($value > self::MAX_AMOUNT) {
            $errors[] = ['field' => $field . '.' . $name, 'code' => 'max'];

            return null;
        }

        return $value;
    }
}
