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

namespace Shopware\Tests\Functional\Bundle\SearchBundle;

use Doctrine\DBAL\Connection;
use Enlight_Controller_Request_RequestTestCase;
use Nuevo5\Components\PropertySlider\PropertyRangeCondition;
use Nuevo5\Components\PropertySlider\PropertyRangeFacetResult;
use PHPUnit\Framework\Attributes\Group;
use Shopware\Bundle\SearchBundle\Condition\PropertyCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaRequestHandlerInterface;
use Shopware\Bundle\SearchBundle\Facet\PropertyFacet;
use Shopware\Bundle\SearchBundle\FacetResult\FacetResultGroup;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListFacetResult;
use Shopware\Bundle\SearchBundle\FacetResultInterface;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContext;
use Shopware\Components\ProductStream\FacetFilter;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;

/**
 * Slider for properties (docs/backend/properties.md): from the parameters of the address to articles and filters.
 */
#[Group('elasticSearch')]
class PropertySliderTest extends TestCase
{
    /**
     * @var array{filterGroupId: int|string, propertyValues: list<array{id: int|string, optionID: int|string}>, all: array<string, mixed>}
     */
    private array $properties;

    private int $length;

    protected function setUp(): void
    {
        parent::setUp();
        // First property: length with a value without a number; second one: colour
        $this->properties = $this->helper->getProperties(2, 5);
        $values = $this->properties['propertyValues'];
        foreach (['10 cm', '20 cm', '30,5 cm', '0 cm', 'nach Wunsch'] as $index => $text) {
            $this->connection()->update('s_filter_values', ['value' => $text, 'position' => $index], ['id' => $values[$index]['id']]);
        }
        $this->length = (int) $values[0]['optionID'];
        $this->connection()->update('s_filter_options', ['slider' => 1, 'slider_unit' => 'cm'], ['id' => $this->length]);
    }

    public function testRangeFindsTheArticles(): void
    {
        $this->find(['propertyMin' => '10', 'propertyMax' => '20'], ['ten', 'twenty']);
    }

    public function testOpenRangeIncludesZero(): void
    {
        $this->find(['propertyMax' => '10'], ['ten', 'zero']);
    }

    public function testEmptyRangeFindsNothing(): void
    {
        $this->find(['propertyMin' => '11', 'propertyMax' => '19'], []);
    }

    public function testNumberEnteredByHandCounts(): void
    {
        $this->connection()->update('s_filter_values', ['numeric_value' => '15'], ['id' => $this->value(4)]);
        $this->find(['propertyMin' => '11', 'propertyMax' => '19'], ['custom']);
    }

    /**
     * A value without a number of the same property is an alternative, another property restricts further.
     */
    public function testCombination(): void
    {
        $this->find(['propertyMin' => '15', 'sFilterProperties' => $this->value(4) . '|' . $this->value(5)], ['custom', 'twenty']);
    }

    public function testWithoutSliderTheParametersAreIgnored(): void
    {
        $this->connection()->update('s_filter_options', ['slider' => 0], ['id' => $this->length]);
        static::assertSame([], $this->conditions(['propertyMin' => '15']));
        $conditions = $this->conditions(['sFilterProperties' => (string) $this->value(1)]);
        static::assertCount(1, $conditions);
        static::assertNotInstanceOf(PropertyRangeCondition::class, $conditions[0]);
    }

    public function testFacet(): void
    {
        $facets = $this->facets($this->find([], ['ten', 'twenty', 'thirty', 'zero', 'custom']));
        static::assertCount(3, $facets, 'slider, its values without a number, colour');

        [$slider, $others, $colour] = $facets;
        static::assertInstanceOf(PropertyRangeFacetResult::class, $slider);
        static::assertFalse($slider->isActive());
        static::assertSame([0.0, 31.0, 1.0, 'cm'], [$slider->getMin(), $slider->getMax(), $slider->getStep(), $slider->getSuffix()]);
        static::assertSame('propertyMin' . $this->length, $slider->getMinFieldName());
        static::assertCount(4, $slider->getValues());

        static::assertInstanceOf(ValueListFacetResult::class, $others);
        static::assertSame([$this->value(4)], array_map(static fn ($item): int => (int) $item->getId(), $others->getValues()));
        static::assertStringContainsString($slider->getLabel(), $others->getLabel());
        static::assertInstanceOf(ValueListFacetResult::class, $colour);
    }

    public function testActiveFacet(): void
    {
        $facets = $this->facets($this->find(['propertyMin' => '15', 'sFilterProperties' => (string) $this->value(4)], ['twenty', 'thirty', 'custom']));
        static::assertInstanceOf(PropertyRangeFacetResult::class, $facets[0]);
        static::assertTrue($facets[0]->isActive());
        static::assertSame([15.0, 31.0], [$facets[0]->getActiveMin(), $facets[0]->getActiveMax()]);
        static::assertInstanceOf(ValueListFacetResult::class, $facets[1]);
        static::assertTrue($facets[1]->isActive());
    }

    /**
     * Links from the time before the slider: the article is found and the value can be removed again.
     */
    public function testSelectedNumberStaysInTheList(): void
    {
        $facets = $this->facets($this->find(['sFilterProperties' => (string) $this->value(1)], ['twenty']));
        static::assertInstanceOf(PropertyRangeFacetResult::class, $facets[0]);
        static::assertFalse($facets[0]->isActive());
        static::assertInstanceOf(ValueListFacetResult::class, $facets[1]);
        static::assertSame([$this->value(1), $this->value(4)], array_map(static fn ($item): int => (int) $item->getId(), $facets[1]->getValues()));
    }

    public function testWithoutTwoNumbersTheListStays(): void
    {
        $this->connection()->executeStatement("UPDATE s_filter_values SET value = CONCAT('Text ', id) WHERE optionID = ? AND id <> ?", [$this->length, $this->value(0)]);
        $facets = $this->facets($this->find([], ['ten', 'twenty', 'thirty', 'zero', 'custom']));
        static::assertCount(2, $facets);
        static::assertInstanceOf(ValueListFacetResult::class, $facets[0]);
        static::assertCount(5, $facets[0]->getValues());
    }

    /**
     * A product stream hides the property its own condition uses.
     */
    public function testProductStreamHidesTheSlider(): void
    {
        $result = $this->find([], ['ten', 'twenty', 'thirty', 'zero', 'custom']);
        $criteria = new Criteria();
        $criteria->addBaseCondition(new PropertyCondition([$this->value(1)]));
        (new FacetFilter())->filter($result->getFacets(), $criteria);
        foreach ($this->facets($result) as $facet) {
            static::assertNotInstanceOf(PropertyRangeFacetResult::class, $facet);
        }
    }

    protected function getProduct(string $number, ShopContext $context, ?Category $category = null, $additionally = []): array
    {
        return array_merge(parent::getProduct($number, $context, $category), $additionally);
    }

    /**
     * @param array<string, string> $parameters propertyMin and propertyMax without the id
     * @param list<string>          $expected
     */
    private function find(array $parameters, array $expected): ProductNumberSearchResult
    {
        return $this->search([
            'ten' => $this->combination([0, 6]),
            'twenty' => $this->combination([1, 5]),
            'thirty' => $this->combination([2, 6]),
            'zero' => $this->combination([3, 6]),
            'custom' => $this->combination([4, 5]),
        ], $expected, null, $this->conditions($parameters), [new PropertyFacet()]);
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return list<PropertyCondition>
     */
    private function conditions(array $parameters): array
    {
        $request = new Enlight_Controller_Request_RequestTestCase();
        foreach ($parameters as $name => $value) {
            $request->setParam($name === 'sFilterProperties' ? $name : $name . $this->length, $value);
        }
        $handler = $this->getContainer()->get('shopware_search.property_criteria_request_handler');
        static::assertInstanceOf(CriteriaRequestHandlerInterface::class, $handler);
        $criteria = new Criteria();
        $handler->handleRequest($request, $criteria, $this->getContext());

        return array_values(array_filter($criteria->getConditions(), static fn ($condition): bool => $condition instanceof PropertyCondition));
    }

    /**
     * @return list<FacetResultInterface>
     */
    private function facets(ProductNumberSearchResult $result): array
    {
        $group = $result->getFacets()[0] ?? null;
        static::assertInstanceOf(FacetResultGroup::class, $group);

        return array_values($group->getFacetResults());
    }

    /**
     * @param list<int> $indexes
     *
     * @return array{filterGroupId: int|string, propertyValues: list<array<string, mixed>>}
     */
    private function combination(array $indexes): array
    {
        return [
            'filterGroupId' => $this->properties['filterGroupId'],
            'propertyValues' => array_map(fn (int $index): array => ['id' => $this->value($index)], $indexes),
        ];
    }

    private function value(int $index): int
    {
        return (int) $this->properties['propertyValues'][$index]['id'];
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
