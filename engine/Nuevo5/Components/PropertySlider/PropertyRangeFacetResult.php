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

use ReturnTypeWillChange;
use Shopware\Bundle\SearchBundle\FacetResult\RangeFacetResult;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListItem;
use Shopware\Bundle\StoreFrontBundle\Struct\Attribute;

/**
 * Slider of a property. Like the value lists it stands next to in the group of properties it knows its values, because
 * code of the core and of plugins reads them from every entry of the group.
 */
final class PropertyRangeFacetResult extends RangeFacetResult
{
    public const TEMPLATE = 'frontend/listing/filter/facet-property-range.tpl';

    /**
     * Size of one step
     */
    protected float $step;

    /**
     * @param ValueListItem[]                              $values     values with a number
     * @param array{min: float, max: float, step: float}   $range      ends of the slider
     * @param array{min: float|null, max: float|null}|null $active     chosen range, null if there is none
     * @param Attribute[]                                  $attributes
     */
    public function __construct(
        PropertySliderSettings $settings,
        string $label,
        private readonly array $values,
        array $range,
        ?array $active,
        array $attributes = [],
    ) {
        parent::__construct(
            'propertyRange' . $settings->groupId,
            $active !== null,
            $label,
            $range['min'],
            $range['max'],
            min(max($active['min'] ?? $range['min'], $range['min']), $range['max']),
            max(min($active['max'] ?? $range['max'], $range['max']), $range['min']),
            PropertyRange::MIN_PARAMETER . $settings->groupId,
            PropertyRange::MAX_PARAMETER . $settings->groupId,
            $attributes,
            $settings->unitText,
            $settings->digits,
            self::TEMPLATE
        );
        $this->step = $range['step'];
    }

    public function getStep(): float
    {
        return $this->step;
    }

    /**
     * @return ValueListItem[]
     */
    public function getValues(): array
    {
        return $this->values;
    }

    /**
     * Without the values, which the script of the filter does not need for a slider.
     *
     * @return array<string, mixed>
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize()
    {
        $data = get_object_vars($this);
        unset($data['values']);

        return $data;
    }
}
