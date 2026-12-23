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
use Shopware\Bundle\SearchBundleDBAL\ListingPriceHelper;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware_Components_Config;

/**
 * Cheapest prices for sorting and filtering, by the rules of the database search: ListingPriceTable for products and
 * VariantHelper for lists with a variant filter. Every price is calculated by ListingPriceHelper in the database,
 * with tax, discounts, currency and rounding.
 *
 * @phpstan-type PriceRow array{variant: int, product: int, cheapest: bool, single: bool, available: bool, id: int, order: float, pseudoPrice: float, prices: array<string, float>}
 */
class ProductListingPriceLoader
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ListingPriceHelper $listingPriceHelper,
        private readonly Shopware_Components_Config $config
    ) {
    }

    /**
     * @param array<int, array<int, array<int, int>>> $variants see ProductListingLoader::getVariantOptions()
     * @param list<ShopContextInterface>              $contexts every combination of customer group and currency
     *
     * @return array<int, array{product: array<string, float>, entries: array<string, array<string, float>>, pseudoPrices: list<string>}>
     *                                                                                                                                    by variant; prices by "customer group_currency", in "entries" also by groups
     */
    public function load(array $variants, array $contexts, ?VariantFacet $facet): array
    {
        $contextsByGroup = [];
        foreach ($contexts as $context) {
            $contextsByGroup[$context->getCurrentCustomerGroup()->getKey()][] = $context;
        }

        $result = [];
        foreach ($contextsByGroup as $customerGroup => $groupContexts) {
            $rows = [];
            foreach ($this->fetchPrices(array_keys($variants), $groupContexts) as $row) {
                $rows[$row['product']][] = $row;
            }
            foreach ($variants as $productId => $productVariants) {
                if (isset($rows[$productId])) {
                    $this->addPrices($result, $rows[$productId], $productVariants, (string) $customerGroup, $facet);
                }
            }
        }

        return $result;
    }

    /**
     * @param array<int, array{product: array<string, float>, entries: array<string, array<string, float>>, pseudoPrices: list<string>}> $result
     * @param list<PriceRow>                                                                                                             $rows
     * @param array<int, array<int, int>>                                                                                                $variants option by variant and group
     */
    private function addPrices(array &$result, array $rows, array $variants, string $customerGroup, ?VariantFacet $facet): void
    {
        $productPrices = $this->cheapest(array_filter($rows, fn (array $row): bool => $row['cheapest'] && ($row['available'] || !$this->config->get('hideNoInStock'))));
        // Without expanded groups one variant with a pseudo price is enough
        $pseudoPrice = array_filter($rows, static fn (array $row): bool => $row['pseudoPrice'] > 0) !== [];
        $entries = [];
        $rowsByExpanded = [];
        foreach ($variants as $variantId => $options) {
            $result[$variantId] ??= ['product' => [], 'entries' => [], 'pseudoPrices' => []];
            $result[$variantId]['product'] += $productPrices;
            if ($pseudoPrice) {
                $result[$variantId]['pseudoPrices'][] = ProductListing::pseudoPrice($customerGroup, []);
            }
            if ($facet === null) {
                continue;
            }

            $expandGroupIds = array_map(\intval(...), $facet->getExpandGroupIds());
            $groups = array_values(array_intersect(array_keys($options), [...array_map(\intval(...), $facet->getGroupIds()), ...$expandGroupIds]));
            sort($groups, SORT_NUMERIC);
            $pseudoPrices = [];
            foreach (\array_slice(ProductListing::combinations($groups), 1) as $filtered) {
                // The price belongs to the entry of the list: only expanded groups split it up
                $expanded = array_values(array_intersect($filtered, $expandGroupIds));
                $key = self::entryKey($expanded, $options);
                if (!isset($entries[$key])) {
                    // Grouped once for all variants: products can have thousands of them
                    $rowsByExpanded[implode('-', $expanded)] ??= $this->groupRows($rows, $variants, $expanded);
                    $entries[$key] = $this->createEntry($rowsByExpanded[implode('-', $expanded)][$key] ?? []);
                }
                foreach ($entries[$key]['prices'] as $context => $price) {
                    $result[$variantId]['entries'][$context][ProductListing::groupKey($filtered)] = $price;
                }
                if ($expanded !== [] && $entries[$key]['pseudoPrice']) {
                    $pseudoPrices[] = ProductListing::pseudoPrice($customerGroup, $expanded);
                }
            }
            array_push($result[$variantId]['pseudoPrices'], ...array_values(array_unique($pseudoPrices)));
        }
    }

    /**
     * @param list<int>       $expanded
     * @param array<int, int> $options  option by group
     */
    private static function entryKey(array $expanded, array $options): string
    {
        return implode('-', array_map(static fn (int $group): string => $group . ':' . $options[$group], $expanded));
    }

    /**
     * @param list<PriceRow>              $rows
     * @param array<int, array<int, int>> $variants
     * @param list<int>                   $expanded
     *
     * @return array<string, list<PriceRow>> by entry
     */
    private function groupRows(array $rows, array $variants, array $expanded): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $options = $variants[$row['variant']] ?? [];
            if (array_diff($expanded, array_keys($options)) === []) {
                $grouped[self::entryKey($expanded, $options)][] = $row;
            }
        }

        return $grouped;
    }

    /**
     * @param list<PriceRow> $rows of the entry
     *
     * @return array{prices: array<string, float>, pseudoPrice: bool}
     */
    private function createEntry(array $rows): array
    {
        $available = array_filter($rows, static fn (array $row): bool => $row['cheapest'] && $row['available']);
        if ($available !== []) {
            return ['prices' => $this->cheapest($available), 'pseudoPrice' => $this->hasPseudoPrice($available, true)];
        }

        // Nothing available: VariantHelper::createOnSaleListingPriceTable() takes the highest price
        $rows = array_filter($rows, static fn (array $row): bool => $row['single']);

        return ['prices' => $this->cheapest($rows, true), 'pseudoPrice' => $this->hasPseudoPrice($rows, false)];
    }

    /**
     * True if the price the shop shows for the entry has a pseudo price: the cheapest one, or the one of the first
     * variant. The same order as in VariantHelper.
     *
     * @param array<PriceRow> $rows
     */
    private function hasPseudoPrice(array $rows, bool $cheapest): bool
    {
        usort($rows, static fn (array $a, array $b): int => [$cheapest ? $a['order'] : 0, $a['variant'], $a['id']] <=> [$cheapest ? $b['order'] : 0, $b['variant'], $b['id']]);

        return ($rows[0]['pseudoPrice'] ?? 0) > 0;
    }

    /**
     * @param array<PriceRow> $rows
     *
     * @return array<string, float>
     */
    private function cheapest(array $rows, bool $highest = false): array
    {
        $prices = [];
        foreach ($rows as $row) {
            foreach ($row['prices'] as $context => $price) {
                if (!isset($prices[$context]) || ($highest ? $price > $prices[$context] : $price < $prices[$context])) {
                    $prices[$context] = $price;
                }
            }
        }

        return $prices;
    }

    /**
     * @param list<int>                  $productIds
     * @param list<ShopContextInterface> $contexts   of one customer group
     *
     * @return list<PriceRow>
     */
    private function fetchPrices(array $productIds, array $contexts): array
    {
        if (!$this->config->get('useLastGraduationForCheapestPrice')) {
            return $this->fetchPriceRows($productIds, $contexts, true, true);
        }

        // The highest discount of a price group, and the one of a single piece for entries without stock
        return [
            ...$this->fetchPriceRows($productIds, $contexts, true, false),
            ...$this->fetchPriceRows($productIds, $contexts, false, true),
        ];
    }

    /**
     * @param list<int>                  $productIds
     * @param list<ShopContextInterface> $contexts   of one customer group
     * @param bool                       $cheapest   rows count for entries with available variants
     * @param bool                       $single     rows count for entries without
     *
     * @return list<PriceRow>
     */
    private function fetchPriceRows(array $productIds, array $contexts, bool $cheapest, bool $single): array
    {
        $context = $contexts[0];
        $priceTable = $this->listingPriceHelper->getPriceTable($context);
        $priceTable->andWhere('defaultPrice.articleID IN (:products)');

        $query = $this->connection->createQueryBuilder()
            ->select(
                'availableVariant.id AS variantId',
                'availableVariant.articleID AS productId',
                'availableVariant.laststock * availableVariant.instock >= availableVariant.laststock * availableVariant.minpurchase AS available',
                'prices.`from` = 1 AS single',
                'prices.id AS priceId',
                'prices.price' . ($this->config->get('calculateCheapestPriceWithMinPurchase') ? ' * availableVariant.minpurchase' : '') . ' AS priceOrder',
                'prices.pseudoprice AS pseudoPrice',
            )
            ->from('s_articles', 'product')
            ->innerJoin('product', 's_core_tax', 'tax', 'tax.id = product.taxID')
            ->innerJoin('product', '(' . $priceTable->getSQL() . ')', 'prices', 'prices.articleID = product.id')
            ->innerJoin('product', 's_articles_details', 'availableVariant', 'availableVariant.id = prices.articledetailsID AND availableVariant.articleID = product.id AND availableVariant.active = 1')
            ->andWhere('product.id IN (:products)')
            ->setParameter('products', $productIds, ArrayParameterType::INTEGER)
            ->setParameter('fallbackCustomerGroup', $context->getFallbackCustomerGroup()->getKey())
            ->setParameter('priceGroupCustomerGroup', $context->getCurrentCustomerGroup()->getId());
        if ($context->getCurrentCustomerGroup()->getId() !== $context->getFallbackCustomerGroup()->getId()) {
            $query->setParameter('currentCustomerGroup', $context->getCurrentCustomerGroup()->getKey());
        }
        $cheapest ? $this->listingPriceHelper->joinPriceGroup($query) : $this->listingPriceHelper->joinSinglePiecePriceGroup($query);
        $query->addSelect($this->config->get('useLastGraduationForCheapestPrice')
            ? "IF(priceGroup.id IS NOT NULL, prices.`from` = 1, prices.`to` = 'beliebig') AS cheapest"
            : 'prices.`from` = 1 AS cheapest');
        $keys = [];
        foreach ($contexts as $index => $currencyContext) {
            $keys['price' . $index] = $currencyContext->getCurrentCustomerGroup()->getKey() . '_' . $currencyContext->getCurrency()->getId();
            $query->addSelect($this->listingPriceHelper->getSelection($currencyContext) . ' AS price' . $index);
        }

        $rows = [];
        foreach ($query->executeQuery()->fetchAllAssociative() as $row) {
            $prices = [];
            foreach ($keys as $column => $key) {
                if ($row[$column] !== null) {
                    $prices[$key] = (float) $row[$column];
                }
            }
            $rows[] = [
                'variant' => (int) $row['variantId'],
                'product' => (int) $row['productId'],
                'cheapest' => $cheapest && $row['cheapest'],
                'single' => $single && $row['single'],
                'available' => (bool) $row['available'],
                'id' => (int) $row['priceId'],
                'order' => (float) $row['priceOrder'],
                'pseudoPrice' => (float) $row['pseudoPrice'],
                'prices' => $prices,
            ];
        }

        return $rows;
    }
}
