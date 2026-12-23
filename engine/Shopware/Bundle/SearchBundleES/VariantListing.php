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

namespace Shopware\Bundle\SearchBundleES;

use Nuevo5\Components\Emotion\InStockCondition;
use ONGR\ElasticsearchDSL\Aggregation\AbstractAggregation;
use ONGR\ElasticsearchDSL\Aggregation\Bucketing\FilterAggregation;
use ONGR\ElasticsearchDSL\BuilderInterface;
use ONGR\ElasticsearchDSL\Query\Compound\BoolQuery;
use ONGR\ElasticsearchDSL\Query\TermLevel\ExistsQuery;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermsQuery;
use Shopware\Bundle\ESIndexingBundle\Struct\ProductListing;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\CombinedCondition;
use Shopware\Bundle\SearchBundle\Condition\CreateDateCondition;
use Shopware\Bundle\SearchBundle\Condition\CustomerGroupCondition;
use Shopware\Bundle\SearchBundle\Condition\HasPseudoPriceCondition;
use Shopware\Bundle\SearchBundle\Condition\HeightCondition;
use Shopware\Bundle\SearchBundle\Condition\ImmediateDeliveryCondition;
use Shopware\Bundle\SearchBundle\Condition\IsAvailableCondition;
use Shopware\Bundle\SearchBundle\Condition\IsNewCondition;
use Shopware\Bundle\SearchBundle\Condition\LastProductIdCondition;
use Shopware\Bundle\SearchBundle\Condition\LengthCondition;
use Shopware\Bundle\SearchBundle\Condition\ManufacturerCondition;
use Shopware\Bundle\SearchBundle\Condition\PriceCondition;
use Shopware\Bundle\SearchBundle\Condition\ProductIdCondition;
use Shopware\Bundle\SearchBundle\Condition\PropertyCondition;
use Shopware\Bundle\SearchBundle\Condition\SalesCondition;
use Shopware\Bundle\SearchBundle\Condition\SimilarProductCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\Condition\VoteAverageCondition;
use Shopware\Bundle\SearchBundle\Condition\WeightCondition;
use Shopware\Bundle\SearchBundle\Condition\WidthCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Sorting\PriceSorting;
use Shopware\Bundle\SearchBundleDBAL\VariantHelperInterface;
use Shopware_Components_Config;

/**
 * Queries for the field "listing" of the index (ProductListing). They let the search server choose the same variants as
 * the grouping of the database search: of the variants that fit all filters, the first one of every entry.
 *
 * Products of an index built before the field existed keep the queries of that time ("legacy") until it is rebuilt.
 */
class VariantListing
{
    /**
     * Conditions that are true for all variants of a product or for none. Every other one, also of plugins, can choose
     * another variant than the indexed first one.
     */
    private const PRODUCT_CONDITIONS = [
        CategoryCondition::class,
        CreateDateCondition::class,
        CustomerGroupCondition::class,
        HeightCondition::class,
        IsNewCondition::class,
        LastProductIdCondition::class,
        LengthCondition::class,
        InStockCondition::class,
        ManufacturerCondition::class,
        ProductIdCondition::class,
        PropertyCondition::class,
        SalesCondition::class,
        SimilarProductCondition::class,
        VoteAverageCondition::class,
        WeightCondition::class,
        WidthCondition::class,
    ];

    /**
     * Conditions that getState() takes into account.
     */
    private const STATE_CONDITIONS = [
        HasPseudoPriceCondition::class,
        ImmediateDeliveryCondition::class,
        IsAvailableCondition::class,
        PriceCondition::class,
        VariantCondition::class,
    ];

    public function __construct(
        private readonly VariantHelperInterface $variantHelper,
        private readonly Shopware_Components_Config $config
    ) {
    }

    public function hidesSoldOut(): bool
    {
        return (bool) $this->config->get('hideNoInStock');
    }

    public function hasVariantCondition(Criteria $criteria): bool
    {
        return $criteria->hasConditionOfClass(VariantCondition::class);
    }

    public function isExpanded(Criteria $criteria): bool
    {
        return $this->getGroups($criteria, true) !== [];
    }

    /**
     * True if a price of the criteria takes the variants without stock out of the list.
     */
    public function pricesNeedAvailableVariant(Criteria $criteria): bool
    {
        return $this->hidesSoldOut() && $this->hasVariantCondition($criteria);
    }

    /**
     * True if the first variant is not known in advance and has to be chosen among the hits (VariantSelector).
     */
    public function needsSelection(Criteria $criteria): bool
    {
        if (!$this->hasVariantCondition($criteria) || !$this->isIndexed($criteria)) {
            return false;
        }
        if (\count($this->getGroups($criteria, false)) > 1) {
            return true;
        }
        foreach ($criteria->getConditions() as $condition) {
            if (!\in_array($condition::class, self::STATE_CONDITIONS, true) && !$this->isProductCondition($condition)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The variants with an option of the filter.
     */
    public function getOptionQuery(VariantCondition $condition, Criteria $criteria): BuilderInterface
    {
        $legacy = $this->all([
            $this->isExpanded($criteria)
                ? new TermQuery('visibility.' . ProductListing::groupKey($this->getGroups($criteria, true)), true)
                : new TermQuery('isMainVariant', true),
            new TermsQuery('filterConfiguration.options.id', $condition->getOptionIds()),
        ]);

        return $this->isIndexed($criteria)
            ? $this->withLegacy(new TermsQuery('configuration.options.id', $condition->getOptionIds()), $legacy)
            : $legacy;
    }

    /**
     * The first variant of every entry of the list; null if VariantSelector chooses it.
     */
    public function getEntryQuery(Criteria $criteria): ?BuilderInterface
    {
        if (!$this->hasVariantCondition($criteria) || !$this->isIndexed($criteria) || $this->needsSelection($criteria)) {
            return null;
        }
        $filtered = $this->getGroups($criteria, false);
        $entry = ProductListing::entry($this->getState($criteria), $this->getGroups($criteria, true), $filtered);
        $query = $this->all([new TermQuery('listing.entries.keyword', $entry)]);
        $optionIds = $this->getFilteredOptions($criteria);
        if (\count($optionIds) > 1) {
            $query->add(new TermsQuery(
                'listing.earlierEntries.keyword',
                array_map(static fn (int $optionId): string => $entry . ':' . $optionId, $optionIds)
            ), BoolQuery::MUST_NOT);
        }

        return $this->withLegacy($query);
    }

    /**
     * Which variants count for the entries, see ProductListing::STATE_*.
     */
    public function getState(Criteria $criteria): string
    {
        $expanded = $this->isExpanded($criteria);
        if ($expanded && $criteria->hasConditionOfClass(ImmediateDeliveryCondition::class)) {
            return ProductListing::STATE_IN_STOCK;
        }
        if ($expanded && $criteria->hasConditionOfClass(IsAvailableCondition::class)) {
            return ProductListing::STATE_AVAILABLE;
        }
        if (!$this->hidesSoldOut()) {
            return ProductListing::STATE_ACTIVE;
        }
        $hasPrice = $criteria->hasConditionOfClass(PriceCondition::class)
            || ($expanded && $criteria->hasConditionOfClass(HasPseudoPriceCondition::class));
        foreach ($criteria->getSortings() as $sorting) {
            $hasPrice = $hasPrice || $sorting instanceof PriceSorting;
        }

        return $hasPrice ? ProductListing::STATE_AVAILABLE : ProductListing::STATE_ACTIVE;
    }

    /**
     * @return list<int> sorted
     */
    public function getExpandedGroups(Criteria $criteria): array
    {
        return $this->getGroups($criteria, true);
    }

    /**
     * Products with the field "listing" have to fit the query, all others the legacy one.
     */
    public function withLegacy(BuilderInterface $query, ?BuilderInterface $legacy = null): BoolQuery
    {
        $older = $this->getLegacyQuery();
        if ($legacy !== null) {
            $older->add($legacy, BoolQuery::FILTER);
        }

        $both = new BoolQuery();
        $both->add($this->all([$this->getIndexedQuery(), $query]), BoolQuery::SHOULD);
        $both->add($older, BoolQuery::SHOULD);

        return $both;
    }

    /**
     * Products of an index built before the field "listing" existed. After changes such an index has products of both kinds.
     */
    public function getLegacyQuery(): BoolQuery
    {
        $query = new BoolQuery();
        $query->add($this->getIndexedQuery(), BoolQuery::MUST_NOT);

        return $query;
    }

    /**
     * @param list<BuilderInterface> $queries
     */
    public function all(array $queries): BoolQuery
    {
        $all = new BoolQuery();
        foreach ($queries as $query) {
            $all->add($query, BoolQuery::FILTER);
        }

        return $all;
    }

    /**
     * True if the search contains variants because of a filter the filter values must not depend on. As in the
     * database search they are then those of the main variants.
     */
    public function countsMainVariants(Criteria $criteria): bool
    {
        return !$criteria->generatePartialFacets() && $this->hasVariantCondition($criteria);
    }

    /**
     * Applies countsMainVariants(); the result then has the name of the aggregation twice.
     */
    public function restrictFacet(AbstractAggregation $aggregation, Criteria $criteria): AbstractAggregation
    {
        if (!$this->countsMainVariants($criteria)) {
            return $aggregation;
        }
        $filter = new FilterAggregation($aggregation->getName(), new TermQuery('isMainVariant', true));
        $filter->addAggregation($aggregation);

        return $filter;
    }

    private function getIndexedQuery(): ExistsQuery
    {
        return new ExistsQuery('listing.inStock');
    }

    /**
     * The index only knows the options of the groups that belong to the variant filter.
     */
    private function isIndexed(Criteria $criteria): bool
    {
        $facet = $this->variantHelper->getVariantFacet();
        if ($facet === null) {
            return false;
        }
        $expandable = array_map(\intval(...), $facet->getExpandGroupIds());

        return array_diff($this->getGroups($criteria, true), $expandable) === []
            && array_diff($this->getGroups($criteria, false), array_diff(array_map(\intval(...), $facet->getGroupIds()), $expandable)) === [];
    }

    private function isProductCondition(ConditionInterface $condition): bool
    {
        if ($condition instanceof CombinedCondition) {
            foreach ($condition->getConditions() as $innerCondition) {
                if (!$this->isProductCondition($innerCondition)) {
                    return false;
                }
            }

            return true;
        }

        return \in_array($condition::class, self::PRODUCT_CONDITIONS, true);
    }

    /**
     * @return list<int> sorted
     */
    private function getGroups(Criteria $criteria, bool $expanded): array
    {
        $groups = [];
        foreach ($criteria->getConditionsByClass(VariantCondition::class) as $condition) {
            if ((bool) $condition->expandVariants() === $expanded) {
                $groups[] = $condition->getGroupId();
            }
        }
        $groups = array_unique($groups);
        sort($groups, SORT_NUMERIC);

        return $groups;
    }

    /**
     * @return list<int> options that all filters without own entries accept
     */
    private function getFilteredOptions(Criteria $criteria): array
    {
        $optionIds = null;
        foreach ($criteria->getConditionsByClass(VariantCondition::class) as $condition) {
            if (!$condition->expandVariants()) {
                $optionIds = $optionIds === null ? $condition->getOptionIds() : array_intersect($optionIds, $condition->getOptionIds());
            }
        }

        return array_values($optionIds ?? []);
    }
}
