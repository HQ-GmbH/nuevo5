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

namespace Shopware\Bundle\ESIndexingBundle\Struct;

use JsonSerializable;

/**
 * Field "listing" of an indexed variant: what the listings need to know about it and the other variants of its product.
 */
class ProductListing implements JsonSerializable
{
    public const STATE_ACTIVE = 'a';
    public const STATE_AVAILABLE = 'v';
    public const STATE_IN_STOCK = 's';

    public const DIMENSIONS = ['weight', 'width', 'height', 'length'];

    /**
     * @var list<string> listings this variant stands in for its product or for its options, see entry()
     */
    public array $entries = [];

    /**
     * @var list<string> entries with the filtered options of a variant that comes before this one
     */
    public array $earlierEntries = [];

    /**
     * @var array<string, string> product and expanded options, by the expanded groups, see groupKey()
     */
    public array $keys = [];

    public bool $variantAvailable = false;

    /**
     * Name in the order of the database, see ProductSortingLoader::getSortKeys()
     */
    public ?string $nameSort = null;

    /**
     * Seconds of the last change, only for sorting
     */
    public ?int $changeTime = null;

    public ?int $propertySetId = null;

    /**
     * True if one of the active variants is in stock. Also tells documents with this field from those of an older index.
     */
    public bool $inStock = false;

    /**
     * @var list<int> options of all active variants
     */
    public array $options = [];

    /**
     * @var list<int> options of all available variants
     */
    public array $availableOptions = [];

    /**
     * @var list<string> customer groups with a pseudo price, for expanded entries followed by the groups, see pseudoPrice()
     */
    public array $pseudoPrices = [];

    /**
     * @var list<float> of all active variants
     */
    public array $weight = [];

    /**
     * @var list<float>
     */
    public array $width = [];

    /**
     * @var list<float>
     */
    public array $height = [];

    /**
     * @var list<float>
     */
    public array $length = [];

    /**
     * @param list<int> $expandedGroups sorted
     * @param list<int> $filteredGroups sorted, without the expanded ones
     */
    public static function entry(string $state, array $expandedGroups, array $filteredGroups): string
    {
        return $state . ':' . implode('-', $expandedGroups) . ':' . implode('-', $filteredGroups);
    }

    /**
     * @param list<int> $expandedGroups sorted
     */
    public static function groupKey(array $expandedGroups): string
    {
        return 'g' . implode('-', $expandedGroups);
    }

    /**
     * @param list<int> $expandedGroups sorted
     */
    public static function pseudoPrice(string $customerGroup, array $expandedGroups): string
    {
        return $customerGroup . ':' . implode('-', $expandedGroups);
    }

    /**
     * @param list<int> $groups sorted
     *
     * @return list<list<int>> every selection of the groups in the same order, the empty one first
     */
    public static function combinations(array $groups): array
    {
        $combinations = [[]];
        foreach ($groups as $group) {
            foreach ($combinations as $combination) {
                $combinations[] = [...$combination, $group];
            }
        }

        return $combinations;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $data = get_object_vars($this);
        $data['keys'] = (object) $this->keys;

        return $data;
    }
}
