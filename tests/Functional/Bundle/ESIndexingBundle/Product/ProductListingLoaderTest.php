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

namespace Shopware\Tests\Functional\Bundle\ESIndexingBundle\Product;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ESIndexingBundle\Product\ProductListingLoader;
use Shopware\Bundle\ESIndexingBundle\Struct\ProductListing;
use Shopware\Bundle\SearchBundle\Facet\VariantFacet;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Every entry of a list has to be represented by the variant with the lowest id that fits. Runs without search server.
 */
class ProductListingLoaderTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testFirstVariantOfEveryEntry(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        // Every third variant is sold out, every other of them for good
        $connection->executeStatement('UPDATE s_articles_details SET instock = IF(id % 3 = 0, 0, 10), minpurchase = 1, laststock = IF(id % 6 = 0, 1, 0)');
        $productIds = array_map(\intval(...), $connection->fetchFirstColumn('SELECT DISTINCT articleID FROM s_articles_details WHERE active = 1 GROUP BY articleID HAVING COUNT(*) > 1'));
        $loader = $this->getContainer()->get(ProductListingLoader::class);
        $variantOptions = $loader->getVariantOptions($productIds);
        $groups = [];
        foreach ($variantOptions as $variants) {
            foreach ($variants as $options) {
                $groups += $options;
            }
        }
        $groups = array_keys($groups);
        sort($groups);
        static::assertGreaterThan(1, \count($groups));
        $expanded = $groups[0];
        $listings = $loader->load($variantOptions, new VariantFacet($groups, [$expanded]));

        // Same rule as in the statement above
        $states = [
            ProductListing::STATE_ACTIVE => static fn (int $id): bool => true,
            ProductListing::STATE_AVAILABLE => static fn (int $id): bool => $id % 6 !== 0,
            ProductListing::STATE_IN_STOCK => static fn (int $id): bool => $id % 3 !== 0,
        ];
        $checked = 0;
        foreach ($variantOptions as $productId => $variants) {
            $variants = array_intersect_key($variants, $listings);
            ksort($variants);
            foreach ($states as $state => $fits) {
                foreach ([[], [$expanded]] as $expandedGroups) {
                    foreach (\array_slice($groups, 1) as $filtered) {
                        $options = array_values(array_unique(array_filter(array_map(static fn (array $variant): ?int => $variant[$filtered] ?? null, $variants))));
                        foreach (array_filter([\array_slice($options, 0, 1), \array_slice($options, -2), $options]) as $filter) {
                            $expected = [];
                            foreach ($variants as $id => $variant) {
                                if ($fits($id) && \in_array($variant[$filtered] ?? null, $filter, true) && ($expandedGroups === [] || isset($variant[$expanded]))) {
                                    $expected[$expandedGroups === [] ? 0 : $variant[$expanded]] ??= $id;
                                }
                            }
                            $entry = ProductListing::entry($state, $expandedGroups, [$filtered]);
                            $earlier = array_map(static fn (int $option): string => $entry . ':' . $option, $filter);
                            $actual = array_keys(array_filter(
                                $variants,
                                static fn (array $variant, int $id): bool => \in_array($variant[$filtered] ?? null, $filter, true)
                                    && \in_array($entry, $listings[$id]->entries, true)
                                    && array_intersect($earlier, $listings[$id]->earlierEntries) === [],
                                ARRAY_FILTER_USE_BOTH
                            ));
                            static::assertSame(array_values($expected), $actual, \sprintf('Product %d, %s, options %s', $productId, $entry, implode(',', $filter)));
                            ++$checked;
                        }
                    }
                }
            }
        }
        static::assertGreaterThan(0, $checked);
    }

    public function testValuesOfAllVariants(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $productId = (int) $connection->fetchOne('SELECT articleID FROM s_articles_details WHERE active = 1 GROUP BY articleID HAVING COUNT(*) > 2 ORDER BY articleID LIMIT 1');
        $ids = array_map(\intval(...), $connection->fetchFirstColumn('SELECT id FROM s_articles_details WHERE active = 1 AND articleID = :id ORDER BY id', ['id' => $productId]));
        $connection->update('s_articles_details', ['instock' => 0, 'laststock' => 1, 'minpurchase' => 1, 'weight' => null], ['articleID' => $productId]);
        $connection->update('s_articles_details', ['instock' => 5, 'weight' => '2.5'], ['id' => $ids[1]]);
        $connection->delete('s_articles_attributes', ['articledetailsID' => $ids[2]]);

        $loader = $this->getContainer()->get(ProductListingLoader::class);
        $options = $loader->getVariantOptions([$productId]);
        $listings = $loader->load($options, null);

        static::assertArrayNotHasKey($ids[2], $listings, 'The database search does not find variants without attributes');
        static::assertTrue($listings[$ids[0]]->inStock);
        static::assertFalse($listings[$ids[0]]->variantAvailable);
        static::assertTrue($listings[$ids[1]]->variantAvailable);
        static::assertSame([2.5], $listings[$ids[0]]->weight);
        static::assertSame(array_values($options[$productId][$ids[1]]), $listings[$ids[0]]->availableOptions);
        static::assertSame([], $listings[$ids[0]]->entries, 'No variant filter');
    }
}
