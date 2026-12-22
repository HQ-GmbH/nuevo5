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
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\FacetResult\MediaListFacetResult;
use Shopware\Bundle\SearchBundle\FacetResult\MediaListItem;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListFacetResult;
use Shopware\Bundle\SearchBundle\FacetResultInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Property\Group;
use Shopware\Bundle\StoreFrontBundle\Struct\Property\Option;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware_Components_Snippet_Manager;

/**
 * Entries of the filter for properties with a slider, for the search in the database and for Elasticsearch.
 */
final class PropertySliderFacets
{
    public function __construct(
        private readonly PropertySliders $sliders,
        private readonly Shopware_Components_Snippet_Manager $snippets,
    ) {
    }

    /**
     * The slider and, next to it, a list of the values without a number: they stay selectable. A property without two
     * different numbers in this listing is missing in the answer, so it is shown as a list.
     *
     * @param list<Group> $groups    properties with their values in this listing; one property may occur several times
     * @param string      $fieldName parameter for selected values
     *
     * @return array<int, list<FacetResultInterface>> by the id of the property
     */
    public function create(array $groups, Criteria $criteria, ShopContextInterface $context, string $fieldName): array
    {
        $properties = [];
        $options = [];
        foreach ($groups as $group) {
            $id = (int) $group->getId();
            $properties[$id] ??= $group;
            foreach ($group->getOptions() as $option) {
                $options[$id][(int) $option->getId()] = $option;
            }
        }
        $settings = $this->sliders->settings(array_keys($properties), $context);
        if ($settings === []) {
            return [];
        }

        $ranges = [];
        $selected = [];
        foreach ($criteria->getConditions() as $condition) {
            if ($condition instanceof PropertyRangeCondition) {
                $ranges[$condition->getRange()->groupId] = $condition->getRange();
                $selected[] = $condition->getSelectedValueIds();
            } elseif ($condition instanceof PropertyCondition) {
                $selected[] = $condition->getValueIds();
            }
        }
        $selected = array_fill_keys(array_merge(...$selected), true);

        $results = [];
        foreach ($settings as $id => $setting) {
            $facets = $this->facets($setting, $properties[$id], $options[$id] ?? [], $ranges[$id] ?? null, $selected, $fieldName);
            if ($facets !== []) {
                $results[$id] = $facets;
            }
        }

        return $results;
    }

    /**
     * @param array<int, Option> $options
     * @param array<int, true>   $selected
     *
     * @return list<FacetResultInterface> empty: show the property as a list
     */
    private function facets(PropertySliderSettings $settings, Group $property, array $options, ?PropertyRange $range, array $selected, string $fieldName): array
    {
        $numbers = $this->sliders->numbers($settings->groupId, $settings->unit);
        $values = [];
        $found = [];
        $others = [];
        foreach ($options as $id => $option) {
            $number = $numbers[$id]['number'] ?? null;
            $item = new MediaListItem($id, $option->getName(), isset($selected[$id]), $option->getMedia(), $option->getAttributes());
            if ($number !== null) {
                $values[] = $item;
                $found[] = $number;
            }
            // A number selected by an old link can be removed again only in the list
            if ($number === null || $item->isActive()) {
                $others[] = $item;
            }
        }
        if ($found === [] || (min($found) === max($found) && $range === null)) {
            return [];
        }

        $ends = $settings->range(min($found), max($found));
        if ($ends['max'] <= $ends['min']) {
            $ends['max'] = $ends['min'] + $ends['step'];
        }
        $facets = [new PropertyRangeFacetResult(
            $settings,
            $property->getName(),
            $values,
            $ends,
            $range !== null ? ['min' => $range->min, 'max' => $range->max] : null,
            $property->getAttributes()
        )];
        if ($others !== []) {
            $facets[] = $this->valueList($property, $others, $fieldName);
        }

        return $facets;
    }

    /**
     * @param non-empty-list<MediaListItem> $items
     */
    private function valueList(Group $property, array $items, string $fieldName): FacetResultInterface
    {
        $active = false;
        $media = false;
        foreach ($items as $item) {
            $active = $active || $item->isActive();
            $media = $media || $item->getMedia() !== null;
        }
        // Not sprintf(): the shop owner can edit the text, and another "%" in it would be an error
        $label = str_replace(
            '%s',
            $property->getName(),
            (string) $this->snippets->getNamespace('frontend/listing/facet_labels')->get('property_slider_others', '%s: weitere Werte')
        );
        $arguments = ['property', $active, $label, $items, $fieldName, $property->getAttributes()];

        return $media ? new MediaListFacetResult(...$arguments) : new ValueListFacetResult(...$arguments);
    }
}
