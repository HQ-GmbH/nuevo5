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

use Shopware\Bundle\SearchBundle\Condition\PropertyCondition;

/**
 * Range of a property with a slider, already translated into the values within it. As a property condition it needs no
 * handler of its own: the search in the database, Elasticsearch and searches of plugins find the same articles.
 */
final class PropertyRangeCondition extends PropertyCondition
{
    private const NAME = 'property_range_';

    /**
     * @var list<int>
     */
    private array $selectedValueIds;

    /**
     * @param array<int> $matchingValueIds values with a number within the range
     * @param array<int> $selectedValueIds values the visitor chose in addition
     */
    public function __construct(private readonly PropertyRange $range, array $matchingValueIds, array $selectedValueIds = [])
    {
        $valueIds = array_values(array_unique(array_map(intval(...), [...$matchingValueIds, ...$selectedValueIds])));
        // No value has the id 0: without a value in the range no article is found, instead of all
        parent::__construct($valueIds !== [] ? $valueIds : [0]);
        $this->selectedValueIds = array_values(array_map(intval(...), $selectedValueIds));
    }

    /**
     * Not the ids of all values: the name is also an alias in SQL.
     */
    public function getName()
    {
        return self::nameOf($this->range->groupId);
    }

    public static function nameOf(int $groupId): string
    {
        return self::NAME . $groupId;
    }

    public function getRange(): PropertyRange
    {
        return $this->range;
    }

    /**
     * @return list<int>
     */
    public function getSelectedValueIds(): array
    {
        return $this->selectedValueIds;
    }
}
