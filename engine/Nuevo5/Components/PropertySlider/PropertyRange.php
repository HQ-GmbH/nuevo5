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

/**
 * Range a visitor chose with the slider of a property. The parameters of the address are "propertyMin12" and
 * "propertyMax12" with the id of the property; either may be missing.
 */
final class PropertyRange
{
    public const MIN_PARAMETER = 'propertyMin';
    public const MAX_PARAMETER = 'propertyMax';

    private const PATTERN = '/^property(Min|Max)([1-9]\d{0,9})$/D';

    public function __construct(
        public readonly int $groupId,
        public readonly ?float $min,
        public readonly ?float $max,
    ) {
    }

    /**
     * Ranges in the parameters of a request; what is no number is left out.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return array<int, self> by the id of the property
     */
    public static function fromParameters(array $parameters): array
    {
        $limits = [];
        foreach ($parameters as $name => $value) {
            if (preg_match(self::PATTERN, (string) $name, $parts) !== 1 || !\is_scalar($value)) {
                continue;
            }
            $number = str_replace(',', '.', trim((string) $value));
            if (preg_match('/^[+-]?\d{1,12}(?:\.\d{1,10})?$/D', $number) === 1) {
                $limits[(int) $parts[2]][$parts[1]] = (float) $number;
            }
        }
        $ranges = [];
        foreach ($limits as $groupId => $limit) {
            $min = $limit['Min'] ?? null;
            $max = $limit['Max'] ?? null;
            $ranges[$groupId] = $min !== null && $max !== null && $min > $max ? new self($groupId, $max, $min) : new self($groupId, $min, $max);
        }

        return $ranges;
    }

    /**
     * True for the name of a parameter of a slider.
     */
    public static function isParameter(string $name): bool
    {
        return preg_match(self::PATTERN, $name) === 1;
    }

    public function contains(float $number): bool
    {
        return ($this->min === null || $number >= $this->min) && ($this->max === null || $number <= $this->max);
    }
}
