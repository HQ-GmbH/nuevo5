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

namespace Shopware\Tests\Unit\Bundle\SearchBundle;

use Enlight_Controller_Request_RequestHttp;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Condition\ProductAttributeCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaRequestHandler\FacetCriteriaRequestHandler;
use Shopware\Bundle\SearchBundle\Facet\ProductAttributeFacet;
use Shopware\Bundle\StoreFrontBundle\Service\CustomFacetServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Search\CustomFacet;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware_Components_Config;

class FacetCriteriaRequestHandlerTest extends TestCase
{
    public function testEmptyFieldsOfOtherFiltersAreIgnored(): void
    {
        $facets = [
            new ProductAttributeFacet('period', ProductAttributeFacet::MODE_RANGE_RESULT, 'period', 'Period'),
            new ProductAttributeFacet('day', ProductAttributeFacet::MODE_RADIO_LIST_RESULT, 'day', 'Day'),
            new ProductAttributeFacet('days', ProductAttributeFacet::MODE_VALUE_LIST_RESULT, 'days', 'Days'),
            new ProductAttributeFacet('other', ProductAttributeFacet::MODE_RANGE_RESULT, 'other', 'Other'),
        ];
        $criteria = $this->handle($facets, [
            'minperiod' => '2026-01-01',
            'maxperiod' => '2026-02-01',
            'day' => '',
            'days' => '',
            'minother' => '',
            'maxother' => '',
        ]);

        static::assertSame(['product_attribute_period'], array_keys($criteria->getUserConditions()));
        static::assertSame(['min' => '2026-01-01', 'max' => '2026-02-01'], $this->condition($criteria, 'product_attribute_period')->getValue());
        static::assertCount(4, $criteria->getFacets());
    }

    public function testRangeWithOneLimit(): void
    {
        $facet = new ProductAttributeFacet('size', ProductAttributeFacet::MODE_RANGE_RESULT, 'size', 'Size');

        $criteria = $this->handle([$facet], ['minsize' => '0', 'maxsize' => '']);
        static::assertSame(['min' => '0'], $this->condition($criteria, 'product_attribute_size')->getValue());

        static::assertSame([], $this->handle([$facet], ['size' => '1'])->getUserConditions());
    }

    public function testValuesAndCheckbox(): void
    {
        $criteria = $this->handle([
            new ProductAttributeFacet('a', ProductAttributeFacet::MODE_RADIO_LIST_RESULT, 'a', 'A'),
            new ProductAttributeFacet('b', ProductAttributeFacet::MODE_VALUE_LIST_RESULT, 'b', 'B'),
            new ProductAttributeFacet('c', ProductAttributeFacet::MODE_BOOLEAN_RESULT, 'c', 'C'),
            new ProductAttributeFacet('d', ProductAttributeFacet::MODE_BOOLEAN_RESULT, 'd', 'D'),
        ], ['a' => '0', 'b' => 'x|y', 'c' => '1']);

        static::assertEquals([
            'product_attribute_a' => ['=', '0'],
            'product_attribute_b' => ['IN', ['x', 'y']],
            'product_attribute_c' => ['NOT IN', [false]],
        ], array_map(static function ($condition): array {
            static::assertInstanceOf(ProductAttributeCondition::class, $condition);

            return [$condition->getOperator(), $condition->getValue()];
        }, $criteria->getUserConditions()));
    }

    public function testSeveralFiltersForTheSameField(): void
    {
        $facets = [
            new ProductAttributeFacet('day', ProductAttributeFacet::MODE_RANGE_RESULT, 'day', 'Period'),
            new ProductAttributeFacet('day', ProductAttributeFacet::MODE_RADIO_LIST_RESULT, 'day', 'Day'),
            new ProductAttributeFacet('day', ProductAttributeFacet::MODE_VALUE_LIST_RESULT, 'days', 'Days'),
        ];
        $criteria = $this->handle($facets, ['minday' => '1', 'maxday' => '5', 'days' => '2|3']);

        static::assertSame(
            ['product_attribute_day' => 'Period', 'product_attribute_day_2' => 'Day', 'product_attribute_day_3' => 'Days'],
            array_map(static function ($facet): string {
                static::assertInstanceOf(ProductAttributeFacet::class, $facet);

                return $facet->getLabel();
            }, $criteria->getFacets())
        );
        static::assertSame(['product_attribute_day', 'product_attribute_day_3'], array_keys($criteria->getUserConditions()));
        static::assertSame('product_attribute_day', $facets[1]->getName());
        static::assertSame(
            ['field' => 'day', 'value' => ['2', '3'], 'operator' => 'IN'],
            $this->condition($criteria, 'product_attribute_day_3')->jsonSerialize()
        );
    }

    /**
     * One value cannot belong to two filters: as before, the last one is shown.
     */
    public function testSameFieldAndSameParameter(): void
    {
        $criteria = $this->handle([
            new ProductAttributeFacet('day', ProductAttributeFacet::MODE_VALUE_LIST_RESULT, 'day', 'First'),
            new ProductAttributeFacet('day', ProductAttributeFacet::MODE_BOOLEAN_RESULT, 'day', 'Second'),
        ], ['day' => '1']);

        $facet = $criteria->getFacet('product_attribute_day');
        static::assertInstanceOf(ProductAttributeFacet::class, $facet);
        static::assertSame('Second', $facet->getLabel());
        static::assertCount(1, $criteria->getFacets());
        static::assertSame('NOT IN', $this->condition($criteria, 'product_attribute_day')->getOperator());
    }

    /**
     * E.g. the links to the previous and the next product, which are requested without a category
     */
    public function testCategoryWithoutFilters(): void
    {
        $service = static::createStub(CustomFacetServiceInterface::class);
        $service->method('getFacetsOfCategories')->willReturn([]);
        $request = new Enlight_Controller_Request_RequestHttp();
        $request->setControllerName('listing');
        $request->setParams(['categoryId' => '3']);

        $criteria = new Criteria();
        (new FacetCriteriaRequestHandler(static::createStub(Shopware_Components_Config::class), $service))
            ->handleRequest($request, $criteria, static::createStub(ShopContextInterface::class));

        static::assertSame([], $criteria->getFacets());
        static::assertSame([], $criteria->getConditions());
    }

    /**
     * @param list<ProductAttributeFacet> $facets
     * @param array<string, string>       $params
     */
    private function handle(array $facets, array $params): Criteria
    {
        $customFacets = array_map(static function (ProductAttributeFacet $facet): CustomFacet {
            $customFacet = new CustomFacet();
            $customFacet->setFacet($facet);

            return $customFacet;
        }, $facets);
        $service = static::createStub(CustomFacetServiceInterface::class);
        $service->method('getFacetsOfCategories')->willReturn([3 => $customFacets]);

        $request = new Enlight_Controller_Request_RequestHttp();
        $request->setControllerName('listing');
        $request->setParams($params + ['sCategory' => '3']);

        $criteria = new Criteria();
        (new FacetCriteriaRequestHandler(static::createStub(Shopware_Components_Config::class), $service))
            ->handleRequest($request, $criteria, static::createStub(ShopContextInterface::class));

        return $criteria;
    }

    private function condition(Criteria $criteria, string $name): ProductAttributeCondition
    {
        $condition = $criteria->getCondition($name);
        static::assertInstanceOf(ProductAttributeCondition::class, $condition);

        return $condition;
    }
}
