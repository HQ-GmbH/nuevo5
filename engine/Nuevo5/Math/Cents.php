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
 * Amounts as they are paid. The shop has two decimal places for every currency: in s_core_currencies there is no other
 * number, and cart, documents and payments round to two places.
 */
final class Cents
{
    public static function round(float $amount): float
    {
        // never -0.0
        return Rounding::round($amount, 2) + 0.0;
    }

    /**
     * Net amount of a gross amount, as the documents calculate it.
     */
    public static function net(float $gross, float $taxRate): float
    {
        return self::round($gross / (100 + $taxRate) * 100);
    }

    /**
     * True if both are the same amount. Forms send numbers also as text, and show stored amounts with more than two
     * decimal places rounded.
     */
    public static function same(mixed $stored, mixed $given): bool
    {
        if (!is_numeric($stored) || !is_numeric($given)) {
            return $stored === $given;
        }

        return self::round((float) $stored) === self::round((float) $given);
    }
}
