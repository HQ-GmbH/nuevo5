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

namespace Nuevo5\Math;

/**
 * Commercial rounding (half away from zero) with the same results on PHP 8.3, 8.4 and 8.5.
 *
 * Up to PHP 8.3, round() and number_format() first rounded the value to 15 significant digits ("pre-rounding")
 * and then to the requested precision. A computed amount such as 19.95 / 120 * 100, stored as the double
 * 16.624999999999996, therefore became 16.63. Since PHP 8.4 both functions round the exact binary value, which
 * gives 16.62. Prices, taxes and totals of carts, orders and documents would differ by one cent depending on
 * the PHP version.
 *
 * On PHP 8.3 this class calls round() unchanged. From PHP 8.4 it repeats the former pre-rounding before it rounds,
 * which restores the results of PHP 8.3 for amounts. Edge cases where PHP 8.3 itself rounded wrongly
 * (e.g. 0.49999999999999994 to 1) follow PHP 8.4.
 */
final class Rounding
{
    /**
     * Drop-in replacement for round($value, $precision) with the results of PHP 8.3.
     *
     * null counts as 0, like round() did for null (with a deprecation since PHP 8.1).
     */
    public static function round(int|float|null $value, int $precision = 0): float
    {
        $value = (float) ($value ?? 0);

        if (\PHP_VERSION_ID < 80400 || $value === 0.0 || !is_finite($value)) {
            return round($value, $precision);
        }

        // Pre-rounding as in PHP up to 8.3 (_php_math_round): round to 15 significant digits first, but only if the
        // requested precision is below that and not more than 15 digits below it.
        $precisionPlaces = 14 - (int) floor(log10(abs($value)));
        if ($precisionPlaces > $precision && $precisionPlaces - 15 < $precision) {
            $value = round($value, $precisionPlaces);
        }

        return round($value, $precision);
    }

    /**
     * Drop-in replacement for number_format() with the rounding of PHP 8.3.
     */
    public static function numberFormat(
        int|float|null $value,
        int $decimals = 0,
        ?string $decimalSeparator = '.',
        ?string $thousandsSeparator = ','
    ): string {
        return number_format(self::round($value, $decimals), $decimals, $decimalSeparator, $thousandsSeparator);
    }
}
