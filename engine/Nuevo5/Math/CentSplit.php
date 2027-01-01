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
 * Divides an amount into whole cents whose sum is the amount again.
 *
 * Rounding every part on its own loses or adds cents (5.01 in two halves: 2.51 + 2.51 = 5.02). Here every part is
 * rounded down first; the cents left over go to the parts that lost most, with equal losses to the first ones.
 */
final class CentSplit
{
    /**
     * @param list<float> $weights
     *
     * @return list<float> one part per weight, in the same order
     */
    public static function divide(float $amount, array $weights): array
    {
        if ($weights === []) {
            return [];
        }
        $total = (int) Rounding::round($amount * 100);
        $sum = array_sum($weights);
        if (abs($sum) < 1e-9) {
            // nothing to go by: the first part gets everything
            return [$total / 100, ...array_fill(0, \count($weights) - 1, 0.0)];
        }

        $cents = [];
        $losses = [];
        foreach ($weights as $index => $weight) {
            // on the size of the amount, so that a discount is divided as a surcharge of the same size
            $exact = abs($total) * $weight / $sum;
            $cents[$index] = (int) floor($exact + 1e-6);
            $losses[$index] = Rounding::round($exact - $cents[$index], 6);
        }
        arsort($losses);
        $left = abs($total) - array_sum($cents);
        foreach (array_keys($losses) as $index) {
            if ($left <= 0) {
                break;
            }
            ++$cents[$index];
            --$left;
        }

        return array_map(static fn (int $value): float => ($total < 0 ? -$value : $value) / 100, array_values($cents));
    }
}
