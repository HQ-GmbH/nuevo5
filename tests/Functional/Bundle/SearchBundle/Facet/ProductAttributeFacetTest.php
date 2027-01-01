<?php

declare(strict_types=1);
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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Bundle\SearchBundle\Facet;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\SearchBundle\Condition\ProductAttributeCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Facet\ProductAttributeFacet;
use Shopware\Bundle\SearchBundle\FacetResult\BooleanFacetResult;
use Shopware\Bundle\SearchBundle\FacetResult\RadioFacetResult;
use Shopware\Bundle\SearchBundle\FacetResult\RangeFacetResult;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListFacetResult;
use Shopware\Bundle\SearchBundle\FacetResultInterface;
use Shopware\Bundle\SearchBundleDBAL\FacetHandler\ProductAttributeFacetHandler;
use Shopware\Bundle\SearchBundleDBAL\QueryBuilder;
use Shopware\Bundle\SearchBundleDBAL\QueryBuilderFactoryInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContext;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;

class ProductAttributeFacetTest extends TestCase
{
    public function testEmptyFilesGetFilteredOut(): void
    {
        $condition = new ProductAttributeCondition(
            'attr1',
            ProductAttributeCondition::OPERATOR_GTE,
            10
        );

        $result = $this->search(
            [
                'e1' => ['attr1' => 10, 'attr2' => ''],
                'e2' => ['attr1' => 20, 'attr2' => 'Test1'],
                'e3' => ['attr1' => 30, 'attr2' => 'Test2'],
            ],
            ['e1', 'e2', 'e3'],
            null,
            [$condition],
            [new ProductAttributeFacet('attr2', ProductAttributeFacet::MODE_VALUE_LIST_RESULT, 'asd', 'Test')]
        );

        $attributeFacet = $result->getFacets()[0];
        static::assertInstanceOf(ValueListFacetResult::class, $attributeFacet);
        static::assertCount(2, $attributeFacet->getValues());
        static::assertSame('Test1', $attributeFacet->getValues()[0]->getLabel());
        static::assertSame('Test2', $attributeFacet->getValues()[1]->getLabel());
    }

    public function testTwoFiltersForTheSameField(): void
    {
        $period = new ProductAttributeCondition('attr3', ProductAttributeCondition::OPERATOR_BETWEEN, ['min' => '2026-01-02']);
        $day = new ProductAttributeCondition('attr3', ProductAttributeCondition::OPERATOR_IN, ['2026-01-01', '2026-01-02']);

        $result = $this->search(
            [
                'f1' => ['attr3' => '2026-01-01'],
                'f2' => ['attr3' => '2026-01-02'],
                'f3' => ['attr3' => '2026-01-03'],
            ],
            ['f2'],
            null,
            [$period, $day->withName('product_attribute_attr3_2')],
            [
                new ProductAttributeFacet('attr3', ProductAttributeFacet::MODE_RANGE_RESULT, 'attr3', 'Period'),
                (new ProductAttributeFacet('attr3', ProductAttributeFacet::MODE_VALUE_LIST_RESULT, 'days', 'Days'))->withName('product_attribute_attr3_2'),
            ]
        );

        [$range, $list] = $result->getFacets();
        static::assertInstanceOf(RangeFacetResult::class, $range);
        static::assertInstanceOf(ValueListFacetResult::class, $list);
        static::assertSame(['product_attribute_attr3', 'product_attribute_attr3_2'], [$range->getFacetName(), $list->getFacetName()]);
        static::assertSame(['2026-01-02', '2026-01-03'], [$range->getActiveMin(), $range->getActiveMax()]);
        static::assertSame([true, true, false], array_map(static fn ($item): bool => $item->isActive(), $list->getValues()));
    }

    /**
     * @return array<string, array{string, class-string<FacetResultInterface>}>
     */
    public static function modes(): array
    {
        return [
            'value list' => [ProductAttributeFacet::MODE_VALUE_LIST_RESULT, ValueListFacetResult::class],
            'radio list' => [ProductAttributeFacet::MODE_RADIO_LIST_RESULT, RadioFacetResult::class],
            'range' => [ProductAttributeFacet::MODE_RANGE_RESULT, RangeFacetResult::class],
            'boolean' => [ProductAttributeFacet::MODE_BOOLEAN_RESULT, BooleanFacetResult::class],
        ];
    }

    /**
     * @param class-string<FacetResultInterface> $expected
     */
    #[DataProvider('modes')]
    public function testEveryModeFindsTheField(string $mode, string $expected): void
    {
        $facet = new ProductAttributeFacet('attr1', $mode, 'form', 'Label');
        $result = $this->search(['m1' => ['attr1' => '10'], 'm2' => ['attr1' => '20']], ['m1', 'm2'], null, [], [$facet])->getFacets()[0];

        static::assertInstanceOf($expected, $result);
        if ($result instanceof ValueListFacetResult || $result instanceof RadioFacetResult) {
            static::assertSame(['10', '20'], array_map(static fn ($item): string => (string) $item->getId(), $result->getValues()));
        }
        if ($result instanceof RangeFacetResult) {
            static::assertEquals([10, 20], [$result->getMin(), $result->getMax()]);
        }
    }

    /**
     * nuevo5: the field is stored as text, in custom filters and product streams.
     */
    public function testFieldIsAlwaysAName(): void
    {
        $queries = [];
        $real = $this->getContainer()->get(Connection::class);
        $connection = static::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('quoteSingleIdentifier')->willReturnCallback($real->quoteSingleIdentifier(...));
        $connection->method('executeQuery')->willReturnCallback(static function (string $sql) use (&$queries): Result {
            $queries[] = $sql;

            return static::createStub(Result::class);
        });
        $factory = static::createStub(QueryBuilderFactoryInterface::class);
        $factory->method('createQuery')->willReturnCallback(static fn (): QueryBuilder => (new QueryBuilder($connection))->select('1')
            ->from('s_articles', 'product')
            ->innerJoin('product', 's_articles_attributes', 'productAttribute', 'productAttribute.articledetailsID = product.main_detail_id'));

        $handler = new ProductAttributeFacetHandler($factory, static::createStub(CrudServiceInterface::class));
        $column = 'productAttribute.`attr``1, (SELECT 1)`';

        foreach (self::modes() as [$mode]) {
            $queries = [];
            $facet = new ProductAttributeFacet('attr`1, (SELECT 1)', $mode, 'form', 'Label');
            $handler->generatePartialFacet($facet, new Criteria(), new Criteria(), $this->getContext());

            static::assertCount(1, $queries, $mode);
            static::assertGreaterThan(2, substr_count($queries[0], $column), $mode);
            static::assertStringNotContainsString('(SELECT 1)', str_replace($column, '', $queries[0]), $mode);
        }
    }

    protected function getProduct(
        string $number,
        ShopContext $context,
        ?Category $category = null,
        $attribute = ['attr1' => 10]
    ): array {
        $product = parent::getProduct($number, $context, $category);
        $product['mainDetail']['attribute'] = $attribute;

        return $product;
    }
}
