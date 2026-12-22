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

namespace Nuevo5\AdminApi\Shipping;

use Nuevo5\AdminApi\Form\BodyFields;

/**
 * Table of shipping costs. The shop takes the row with the highest "from" that is not above the value of the basket, so
 * a table without gaps starts at zero and each row ends where the next one starts.
 *
 * @phpstan-type Row array{from: float, to: float|null, value: float, factor: float}
 */
final class CostScale
{
    public const WEIGHT = 0;
    public const PRICE = 1;
    public const QUANTITY = 2;
    public const CUSTOM = 3;

    /**
     * Digits the shop rounds the value of the basket to ({@see \Shopware\Bundle\OrderBundle\Service\ShippingCostService})
     */
    private const DECIMALS = [self::WEIGHT => 3, self::PRICE => 2, self::QUANTITY => 0, self::CUSTOM => 2];

    private const MAX_ROWS = 500;

    private const MAX_FROM = 9999999.0;

    private const MAX_AMOUNT = 999999.0;

    /**
     * Rows as they are stored with the end of each row, which the table does not contain.
     *
     * @param list<array{from: float, value: float, factor: float, ...}> $rows
     *
     * @return list<Row>
     */
    public static function withEnds(array $rows, int $calculation): array
    {
        $result = [];
        foreach ($rows as $index => $row) {
            $next = $rows[$index + 1]['from'] ?? null;
            $result[] = ['from' => $row['from'], 'to' => $next !== null ? self::before($next, $calculation) : null, 'value' => $row['value'], 'factor' => $row['factor']];
        }

        return $result;
    }

    /**
     * Error codes besides those of {@see BodyFields}: "starts_late" (values below the first row have no price), "order"
     * (not above the row before, so rows overlap), "gap" and "overlap" ("to" does not fit the next row) and "open_end"
     * (the last row must not end).
     *
     * @param mixed $raw the field as it was sent
     *
     * @return list<Row>
     */
    public static function check(BodyFields $fields, string $field, mixed $raw, int $calculation): array
    {
        $rows = $fields->rows($field, ['from', 'to', 'value', 'factor'], self::MAX_ROWS);
        if ($rows === []) {
            if ($fields->errors() === []) {
                $fields->error($field, 'required');
            }

            return [];
        }
        $decimals = self::DECIMALS[$calculation] ?? 2;
        $result = [];
        foreach ($rows as $index => $row) {
            $end = \is_array($raw) && \is_array($raw[$index] ?? null) ? $raw[$index]['to'] ?? null : null;
            $result[] = [
                'from' => $row->decimal('from', 0.0, self::MAX_FROM, $decimals),
                'to' => $end !== null ? $row->decimal('to', 0.0, self::MAX_FROM, $decimals) : null,
                'value' => $row->decimal('value', -self::MAX_AMOUNT, self::MAX_AMOUNT),
                'factor' => $row->decimal('factor', -self::MAX_AMOUNT, self::MAX_AMOUNT),
            ];
        }
        foreach ($rows as $index => $row) {
            if ($row->errors() !== []) {
                foreach ($row->errors() as $error) {
                    $fields->error($error['field'], $error['code']);
                }
                continue;
            }
            $current = $result[$index];
            $next = $result[$index + 1] ?? null;
            if ($index === 0 && $current['from'] > ($calculation === self::QUANTITY ? 1.0 : 0.0)) {
                $fields->error($field . '.0.from', 'starts_late');
            }
            if ($index > 0 && $current['from'] <= $result[$index - 1]['from']) {
                $fields->error($field . '.' . $index . '.from', 'order');
                continue;
            }
            if ($current['to'] === null) {
                continue;
            }
            if ($next === null) {
                $fields->error($field . '.' . $index . '.to', 'open_end');
            } elseif (abs($current['to'] - self::before($next['from'], $calculation)) > 1e-6) {
                $fields->error($field . '.' . $index . '.to', $current['to'] < $next['from'] ? 'gap' : 'overlap');
            }
        }

        return self::withEnds($result, $calculation);
    }

    /**
     * Last value below $from.
     */
    private static function before(float $from, int $calculation): float
    {
        $decimals = self::DECIMALS[$calculation] ?? 2;

        return round($from - 10 ** -$decimals, $decimals);
    }
}
