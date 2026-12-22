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

namespace Nuevo5\Components\PropertySlider;

use Nuevo5\Math\Rounding;

/**
 * Settings of the slider of one property (s_filter_options).
 */
final class PropertySliderSettings
{
    public const MAX_DIGITS = 4;

    /**
     * Steps of a slider whose step size nobody chose
     */
    private const AUTOMATIC_STEPS = 100;

    /**
     * @param string     $unit     unit in the default language, the one of the texts of the values
     * @param string     $unitText unit for the visitor
     * @param float|null $step     null: chosen from the range
     */
    public function __construct(
        public readonly int $groupId,
        public readonly string $unit,
        public readonly string $unitText,
        public readonly int $digits,
        public readonly ?float $step,
    ) {
    }

    /**
     * Range of the slider in whole steps, so that it contains every number and all its positions are round numbers.
     *
     * @return array{min: float, max: float, step: float}
     */
    public function range(float $min, float $max): array
    {
        $step = $this->step ?? $this->automaticStep($max - $min);

        // Rounded first: 0.3 / 0.1 is 2.9999999999999996. Adding 0.0 turns -0.0 into 0.0.
        return [
            'min' => Rounding::round(floor(Rounding::round($min / $step, 6)) * $step, $this->digits) + 0.0,
            'max' => Rounding::round(ceil(Rounding::round($max / $step, 6)) * $step, $this->digits) + 0.0,
            'step' => $step,
        ];
    }

    /**
     * 1, 2 or 5 times a power of ten, not finer than the decimals.
     */
    private function automaticStep(float $width): float
    {
        $needed = $width / self::AUTOMATIC_STEPS * (1 - 1e-9);
        for ($power = 10 ** -$this->digits; ; $power *= 10) {
            foreach ([1, 2, 5] as $factor) {
                if ($power * $factor >= $needed) {
                    return Rounding::round($power * $factor, $this->digits);
                }
            }
        }
    }
}
