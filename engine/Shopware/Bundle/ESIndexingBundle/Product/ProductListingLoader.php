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

namespace Shopware\Bundle\ESIndexingBundle\Product;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Bundle\ESIndexingBundle\Struct\ProductListing;
use Shopware\Bundle\SearchBundle\Facet\VariantFacet;

/**
 * Which variants of a product a listing shows, worked out like the grouping of the database search: of all variants
 * that fit the filters and have the same options in the expanded groups, the one with the lowest id represents them.
 *
 * All variants of a product take part, not only those of the current batch.
 */
class ProductListingLoader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<int> $productIds
     *
     * @return array<int, array<int, array<int, int>>> option of all active variants by product, variant and group
     */
    public function getVariantOptions(array $productIds): array
    {
        $rows = $this->connection->executeQuery(
            'SELECT variant.articleID AS productId, variant.id AS variantId, configuratorOption.group_id AS groupId, configuratorOption.id AS optionId
               FROM s_articles_details variant
               LEFT JOIN s_article_configurator_option_relations relation ON relation.article_id = variant.id
               LEFT JOIN s_article_configurator_options configuratorOption ON configuratorOption.id = relation.option_id
              WHERE variant.articleID IN (:ids) AND variant.active = 1',
            ['ids' => $productIds],
            ['ids' => ArrayParameterType::INTEGER]
        )->fetchAllAssociative();

        $variants = [];
        foreach ($rows as $row) {
            $variants[(int) $row['productId']][(int) $row['variantId']] ??= [];
            if ($row['groupId'] !== null) {
                $variants[(int) $row['productId']][(int) $row['variantId']][(int) $row['groupId']] = (int) $row['optionId'];
            }
        }

        return $variants;
    }

    /**
     * @param array<int, array<int, array<int, int>>> $variantOptions see getVariantOptions()
     *
     * @return array<int, ProductListing> by variant; without the variants the database search never finds
     */
    public function load(array $variantOptions, ?VariantFacet $facet): array
    {
        $products = [];
        foreach ($this->fetchVariants(array_keys($variantOptions)) as $row) {
            $id = (int) $row['id'];
            $products[(int) $row['articleID']][$id] = [
                'row' => $row,
                'options' => $variantOptions[(int) $row['articleID']][$id] ?? [],
                'states' => array_keys(array_filter([
                    ProductListing::STATE_ACTIVE => true,
                    ProductListing::STATE_AVAILABLE => (bool) $row['available'],
                    ProductListing::STATE_IN_STOCK => (bool) $row['inStock'],
                ])),
                'searchable' => (bool) $row['searchable'],
            ];
        }

        $result = [];
        foreach ($products as $variants) {
            $common = $this->createCommonValues($variants);
            $listings = [];
            foreach ($variants as $id => $variant) {
                if ($variant['searchable']) {
                    $listing = clone $common;
                    $listing->variantAvailable = \in_array(ProductListing::STATE_AVAILABLE, $variant['states'], true);
                    $listings[$id] = $listing;
                }
            }
            if ($facet !== null) {
                $this->addEntries($listings, $variants, $facet);
            }
            $result += $listings;
        }

        return $result;
    }

    /**
     * @param array<int, array{row: array<string, mixed>, options: array<int, int>, states: list<string>, searchable: bool}> $variants
     */
    private function createCommonValues(array $variants): ProductListing
    {
        $listing = new ProductListing();
        $propertySetId = (int) ($variants[array_key_first($variants) ?? 0]['row']['propertySetId'] ?? 0);
        $listing->propertySetId = $propertySetId > 0 ? $propertySetId : null;
        foreach ($variants as $variant) {
            $options = array_values($variant['options']);
            array_push($listing->options, ...$options);
            if (\in_array(ProductListing::STATE_AVAILABLE, $variant['states'], true)) {
                array_push($listing->availableOptions, ...$options);
            }
            $listing->inStock = $listing->inStock || \in_array(ProductListing::STATE_IN_STOCK, $variant['states'], true);
            foreach (ProductListing::DIMENSIONS as $dimension) {
                if ($variant['row'][$dimension] !== null) {
                    $listing->$dimension[] = (float) $variant['row'][$dimension];
                }
            }
        }
        foreach (['options', 'availableOptions', ...ProductListing::DIMENSIONS] as $property) {
            $listing->$property = array_values(array_unique($listing->$property));
        }

        return $listing;
    }

    /**
     * @param array<int, ProductListing>                                                                                     $listings
     * @param array<int, array{row: array<string, mixed>, options: array<int, int>, states: list<string>, searchable: bool}> $variants sorted by id
     */
    private function addEntries(array $listings, array $variants, VariantFacet $facet): void
    {
        $expandable = array_map(\intval(...), $facet->getExpandGroupIds());
        $filterable = array_diff(array_map(\intval(...), $facet->getGroupIds()), $expandable);
        // first variant of every combination of options: [state and groups][expanded options][filtered options]
        $first = [];
        foreach (array_intersect_key($variants, $listings) as $id => $variant) {
            $groups = array_keys($variant['options']);
            sort($groups, SORT_NUMERIC);
            // Filters of several groups would need too many combinations: VariantSelector chooses their first variants
            $filterSets = [[], ...array_map(static fn (int $group): array => [$group], array_values(array_intersect($groups, $filterable)))];
            foreach (ProductListing::combinations(array_values(array_intersect($groups, $expandable))) as $expanded) {
                $expandedOptions = $this->optionKey($variant['options'], $expanded);
                $listings[$id]->keys[ProductListing::groupKey($expanded)] = $variant['row']['articleID'] . ':' . $expandedOptions;
                foreach ($filterSets as $filtered) {
                    $filteredOptions = $this->optionKey($variant['options'], $filtered);
                    foreach ($variant['states'] as $state) {
                        $entry = ProductListing::entry($state, $expanded, $filtered);
                        $earlier = $first[$entry][$expandedOptions] ?? [];
                        if (isset($earlier[$filteredOptions])) {
                            continue;
                        }
                        $listings[$id]->entries[] = $entry;
                        foreach ($earlier as $token) {
                            $listings[$id]->earlierEntries[] = $token;
                        }
                        $first[$entry][$expandedOptions][$filteredOptions] = $entry . ':' . $filteredOptions;
                    }
                }
            }
        }
    }

    /**
     * @param array<int, int> $options by group
     * @param list<int>       $groups
     */
    private function optionKey(array $options, array $groups): string
    {
        return implode('-', array_map(static fn (int $group): int => $options[$group], $groups));
    }

    /**
     * @param list<int> $productIds
     *
     * @return list<array<string, mixed>>
     */
    private function fetchVariants(array $productIds): array
    {
        return $this->connection->executeQuery(
            'SELECT variant.id, variant.articleID, variant.weight, variant.width, variant.height, variant.length,
                    product.filtergroupID AS propertySetId,
                    variant.instock >= variant.minpurchase AS inStock,
                    variant.laststock * variant.instock >= variant.laststock * variant.minpurchase AS available,
                    EXISTS (SELECT 1 FROM s_articles_attributes attribute WHERE attribute.articledetailsID = variant.id) AS searchable
               FROM s_articles_details variant
               INNER JOIN s_articles product ON product.id = variant.articleID
              WHERE variant.articleID IN (:ids) AND variant.active = 1
              ORDER BY variant.id',
            ['ids' => $productIds],
            ['ids' => ArrayParameterType::INTEGER]
        )->fetchAllAssociative();
    }
}
