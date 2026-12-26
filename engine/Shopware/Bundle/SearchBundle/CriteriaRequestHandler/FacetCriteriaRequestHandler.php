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
 * since 2026-12-25; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\SearchBundle\CriteriaRequestHandler;

use Enlight_Controller_Request_RequestHttp as Request;
use Shopware\Bundle\SearchBundle\Condition\CombinedCondition;
use Shopware\Bundle\SearchBundle\Condition\ProductAttributeCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaRequestHandlerInterface;
use Shopware\Bundle\SearchBundle\Facet\CombinedConditionFacet;
use Shopware\Bundle\SearchBundle\Facet\ProductAttributeFacet;
use Shopware\Bundle\SearchBundle\FacetInterface;
use Shopware\Bundle\StoreFrontBundle\Service\CustomFacetServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Search\CustomFacet;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware_Components_Config;

class FacetCriteriaRequestHandler implements CriteriaRequestHandlerInterface
{
    private Shopware_Components_Config $config;

    private CustomFacetServiceInterface $facetService;

    public function __construct(
        Shopware_Components_Config $config,
        CustomFacetServiceInterface $facetService
    ) {
        $this->config = $config;
        $this->facetService = $facetService;
    }

    /**
     * {@inheritdoc}
     */
    public function handleRequest(
        Request $request,
        Criteria $criteria,
        ShopContextInterface $context
    ) {
        if ($this->isSearchPage($request)) {
            $ids = $this->config->get('searchFacets', '');
            /** @var int[] $ids */
            $ids = array_filter(explode('|', $ids));
            $customFacets = $this->facetService->getList($ids, $context);
        } elseif ($this->isCategoryListing($request)) {
            $categoryId = (int) $request->getParam('sCategory');
            $customFacets = $this->facetService->getFacetsOfCategories([$categoryId], $context);
            /** @var CustomFacet[]|null $customFacets */
            $customFacets = array_shift($customFacets);
        } else {
            $customFacets = $this->facetService->getAllCategoryFacets($context);
        }

        // Nothing is found for a category without filters or for a request without a category
        foreach (self::getFacets($customFacets ?? []) as $facet) {
            $criteria->addFacet($facet);

            if ($facet instanceof ProductAttributeFacet) {
                $this->handleProductAttributeFacet($request, $criteria, $facet);
            } elseif ($facet instanceof CombinedConditionFacet) {
                $this->handleCombinedConditionFacet($request, $criteria, $facet);
            }
        }
    }

    /**
     * Facets of the filters as they belong into the criteria.
     *
     * Facets and conditions are named after the field. A further filter for the same field needs its own name, or it
     * would take the place of the first one. The first filter keeps the usual name. Filters that share their request
     * parameter cannot be told apart; of these the last one still counts.
     *
     * @param iterable<CustomFacet> $customFacets
     *
     * @return array<string, FacetInterface> by name
     */
    public static function getFacets(iterable $customFacets): array
    {
        $facets = [];
        $names = [];
        foreach ($customFacets as $customFacet) {
            $facet = $customFacet->getFacet();
            if (!$facet) {
                continue;
            }
            $name = $facet->getName();
            if ($facet instanceof ProductAttributeFacet) {
                $range = $facet->getMode() === ProductAttributeFacet::MODE_RANGE_RESULT ? 'min' : '';
                $key = $facet->getField() . '|' . $range . $facet->getFormFieldName();
                for ($i = 2; !isset($names[$key]) && isset($facets[$name]); ++$i) {
                    $name = $facet->getName() . '_' . $i;
                }
                $name = $names[$key] ??= $name;
                if ($name !== $facet->getName()) {
                    $facet = $facet->withName($name);
                }
            }
            $facets[$name] = $facet;
        }

        return $facets;
    }

    /**
     * @return bool
     */
    private function isCategoryListing(Request $request)
    {
        return strtolower($request->getControllerName()) === 'listing';
    }

    /**
     * @return bool
     */
    private function isSearchPage(Request $request)
    {
        $params = $request->getParams();

        return \array_key_exists('sSearch', $params);
    }

    private function handleProductAttributeFacet(
        Request $request,
        Criteria $criteria,
        ProductAttributeFacet $facet
    ) {
        $condition = $this->createAttributeCondition($request, $facet);
        if ($condition !== null) {
            $criteria->addCondition($condition->withName($facet->getName()));
        }
    }

    private function createAttributeCondition(Request $request, ProductAttributeFacet $facet): ?ProductAttributeCondition
    {
        $field = $facet->getField();
        $parameter = $facet->getFormFieldName();

        switch ($facet->getMode()) {
            case ProductAttributeFacet::MODE_BOOLEAN_RESULT:
                if (!\array_key_exists($parameter, $request->getParams())) {
                    return null;
                }

                return new ProductAttributeCondition($field, ProductAttributeCondition::OPERATOR_NOT_IN, [false]);

            case ProductAttributeFacet::MODE_RADIO_LIST_RESULT:
                $value = $this->getFilledParam($request, $parameter);
                if ($value === null) {
                    return null;
                }

                return new ProductAttributeCondition($field, ProductAttributeCondition::OPERATOR_EQ, $value);

            case ProductAttributeFacet::MODE_RANGE_RESULT:
                $range = array_filter([
                    'min' => $this->getFilledParam($request, 'min' . $parameter),
                    'max' => $this->getFilledParam($request, 'max' . $parameter),
                ], static fn (?string $value): bool => $value !== null);
                if ($range === []) {
                    return null;
                }

                return new ProductAttributeCondition($field, ProductAttributeCondition::OPERATOR_BETWEEN, $range);

            case ProductAttributeFacet::MODE_VALUE_LIST_RESULT:
                $value = $this->getFilledParam($request, $parameter);
                if ($value === null) {
                    return null;
                }

                return new ProductAttributeCondition($field, ProductAttributeCondition::OPERATOR_IN, explode('|', $value));

            default:
                return null;
        }
    }

    /**
     * The filter form also sends the fields of the filters nobody has used, and those are empty.
     */
    private function getFilledParam(Request $request, string $parameter): ?string
    {
        $value = $request->getParam($parameter);

        return \is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private function handleCombinedConditionFacet(
        Request $request,
        Criteria $criteria,
        CombinedConditionFacet $facet
    ) {
        if (!$request->has($facet->getRequestParameter())) {
            return;
        }
        $criteria->addCondition(
            new CombinedCondition(
                $facet->getConditions()
            )
        );
    }
}
