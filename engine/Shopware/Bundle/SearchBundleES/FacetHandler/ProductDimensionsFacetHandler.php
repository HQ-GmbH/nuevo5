<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\SearchBundleES\FacetHandler;

use ONGR\ElasticsearchDSL\Aggregation\Bucketing\FilterAggregation;
use ONGR\ElasticsearchDSL\Aggregation\Bucketing\TermsAggregation;
use ONGR\ElasticsearchDSL\Aggregation\Metric\StatsAggregation;
use ONGR\ElasticsearchDSL\Search;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundle\Facet\HeightFacet;
use Shopware\Bundle\SearchBundle\Facet\LengthFacet;
use Shopware\Bundle\SearchBundle\Facet\WeightFacet;
use Shopware\Bundle\SearchBundle\Facet\WidthFacet;
use Shopware\Bundle\SearchBundle\FacetInterface;
use Shopware\Bundle\SearchBundle\FacetResult\RangeFacetResult;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\SearchBundleES\HandlerInterface;
use Shopware\Bundle\SearchBundleES\ResultHydratorInterface;
use Shopware\Bundle\SearchBundleES\VariantListing;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

class ProductDimensionsFacetHandler implements HandlerInterface, ResultHydratorInterface
{
    private const AGGREGATION_SIZE = 10000;

    public function __construct(private readonly VariantListing $variantListing)
    {
    }

    public function supports(CriteriaPartInterface $criteriaPart)
    {
        return $criteriaPart instanceof WeightFacet
            || $criteriaPart instanceof WidthFacet
            || $criteriaPart instanceof LengthFacet
            || $criteriaPart instanceof HeightFacet
        ;
    }

    public function handle(
        CriteriaPartInterface $criteriaPart,
        Criteria $criteria,
        Search $search,
        ShopContextInterface $context
    ) {
        $name = $criteriaPart->getName();
        if ($criteria->generatePartialFacets() && $criteria->hasCondition($name)) {
            // Of the variants of a product only those within the chosen range count: see getStats()
            $aggregation = new TermsAggregation($name . '_values', 'listing.' . $name);
            $aggregation->addParameter('size', self::AGGREGATION_SIZE);
            $search->addAggregation($aggregation);
        } else {
            $search->addAggregation(new StatsAggregation($name . '_variants', 'listing.' . $name));
        }
        $legacy = new FilterAggregation($name, $this->variantListing->getLegacyQuery());
        $legacy->addAggregation(new StatsAggregation($name, $name));
        $search->addAggregation($legacy);
    }

    public function hydrate(
        array $elasticResult,
        ProductNumberSearchResult $result,
        Criteria $criteria,
        ShopContextInterface $context
    ) {
        if (!isset($elasticResult['aggregations'])) {
            return;
        }

        foreach ($criteria->getFacets() as $criteriaFacet) {
            if (!$criteriaFacet instanceof WeightFacet
                && !$criteriaFacet instanceof WidthFacet
                && !$criteriaFacet instanceof LengthFacet
                && !$criteriaFacet instanceof HeightFacet
            ) {
                continue;
            }

            if (!\array_key_exists($criteriaFacet->getName(), $elasticResult['aggregations'])) {
                continue;
            }

            $data = $this->getStats($elasticResult['aggregations'], $criteriaFacet->getName(), $criteria);
            if ($data === null) {
                continue;
            }

            $facetResult = $this->createRangeFacet($criteriaFacet, $data, $criteria);
            if (!$facetResult) {
                continue;
            }

            $result->addFacet($facetResult);
        }
    }

    /**
     * @param array<string, array<string, mixed>> $aggregations
     *
     * @return array{min: float, max: float}|null
     */
    private function getStats(array $aggregations, string $name, Criteria $criteria): ?array
    {
        $values = array_column($aggregations[$name . '_values']['buckets'] ?? [], 'key');
        if ($values !== []) {
            $condition = $criteria->getCondition($name);
            $getter = ucfirst($name);
            $min = (float) $condition?->{'getMin' . $getter}();
            $max = (float) $condition?->{'getMax' . $getter}();
            $values = array_filter($values, static fn ($value): bool => $value >= $min && ($max <= 0 || $value <= $max));
            if ($values !== []) {
                return ['min' => (float) min($values), 'max' => (float) max($values)];
            }
        }
        // Both: an older index gets products with "listing" one after the other
        $stats = null;
        foreach ([$aggregations[$name . '_variants'] ?? [], $aggregations[$name][$name] ?? []] as $data) {
            if (isset($data['min'], $data['max'])) {
                $stats = [
                    'min' => min((float) $data['min'], $stats['min'] ?? INF),
                    'max' => max((float) $data['max'], $stats['max'] ?? -INF),
                ];
            }
        }

        return $stats;
    }

    /**
     * @param WeightFacet|WidthFacet|LengthFacet|HeightFacet $facet
     * @param array{min: float, max: float}                  $stats
     */
    private function createRangeFacet(FacetInterface $facet, array $stats, Criteria $criteria): ?RangeFacetResult
    {
        $name = $facet->getName();

        $minField = 'min' . ucfirst($name);
        $maxField = 'max' . ucfirst($name);

        $min = round($stats['min'], $facet->getDigits());
        $max = round($stats['max'], $facet->getDigits());

        $activeMin = $min;
        $activeMax = $max;

        if ($condition = $criteria->getCondition($name)) {
            $method = 'get' . ucfirst($minField);
            $activeMin = $condition->$method();

            $method = 'get' . ucfirst($maxField);
            $activeMax = $condition->$method();
        }

        if ($min === $max) {
            return null;
        }

        $activeMin = round((float) $activeMin, $facet->getDigits());
        $activeMax = round((float) $activeMax, $facet->getDigits());

        $label = $facet->getLabel() ?? '';

        return new RangeFacetResult(
            $name,
            $criteria->hasCondition($name),
            $label,
            $min,
            $max,
            $activeMin,
            $activeMax,
            $minField,
            $maxField,
            [],
            $facet->getSuffix(),
            $facet->getDigits(),
            'frontend/listing/filter/facet-range.tpl'
        );
    }
}
