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

namespace Shopware\Tests\Functional\Bundle\SearchBundle\Sorting;

use Doctrine\DBAL\Connection;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\SearchBundle\Sorting\ProductAttributeSorting;
use Shopware\Bundle\SearchBundleDBAL\QueryBuilder;
use Shopware\Bundle\SearchBundleDBAL\SortingHandler\ProductAttributeSortingHandler;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContext;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;

class ProductAttributeSortingTest extends TestCase
{
    public function testSingleFieldSorting(): void
    {
        $sorting = new ProductAttributeSorting('attr1');

        $this->search(
            [
                'first' => ['attr1' => 'Charlie'],
                'second' => ['attr1' => 'Alpha'],
                'third' => ['attr1' => 'Bravo'],
            ],
            ['second', 'third', 'first'],
            null,
            [],
            [],
            [$sorting]
        );
    }

    public function testMultipleFieldSorting(): void
    {
        $this->search(
            [
                'first' => ['attr1' => 'Charlie'],
                'second' => ['attr1' => 'Alpha'],
                'third' => ['attr1' => 'Bravo', 'attr2' => 'Bravo'],
                'fourth' => ['attr1' => 'Bravo', 'attr2' => 'Alpha'],
            ],
            ['second', 'fourth', 'third', 'first'],
            null,
            [],
            [],
            [
                new ProductAttributeSorting('attr1'),
                new ProductAttributeSorting('attr2'),
            ]
        );
    }

    /**
     * nuevo5: field and direction are stored as text, in custom sortings and product streams.
     */
    public function testFieldAndDirectionAreNoSql(): void
    {
        $query = new QueryBuilder($this->getContainer()->get(Connection::class));
        foreach ([[' attr1 ', 'desc'], ['attr1, (SELECT 1)', 'ASC, 2'], ['attr`1', '']] as [$field, $direction]) {
            $sorting = new ProductAttributeSorting($field);
            $sorting->setDirection($direction);
            (new ProductAttributeSortingHandler())->generateSorting($sorting, $query, static::createStub(ShopContextInterface::class));
        }
        $sql = $query->select('1')->from('s_articles_attributes', 'productAttribute')->getSQL();

        static::assertStringEndsWith('ORDER BY productAttribute.`attr1` DESC, productAttribute.`attr1, (SELECT 1)` ASC, productAttribute.`attr``1` ASC', $sql);
    }

    /**
     * @param string                     $number
     * @param array<string, string|null> $attribute
     *
     * @return array<string, mixed>
     */
    protected function getProduct(
        $number,
        ShopContext $context,
        ?Category $category = null,
        $attribute = ['attr1' => null]
    ): array {
        $product = parent::getProduct($number, $context, $category);
        $product['mainDetail']['attribute'] = $attribute;

        return $product;
    }

    protected function search(
        array $products,
        array $expectedNumbers,
        ?Category $category = null,
        array $conditions = [],
        array $facets = [],
        array $sortings = [],
        $context = null,
        array $configs = [],
        bool $variantSearch = false
    ): ProductNumberSearchResult {
        $result = parent::search(
            $products,
            $expectedNumbers,
            $category,
            $conditions,
            $facets,
            $sortings,
            $context
        );

        $this->assertSearchResultSorting($result, $expectedNumbers);

        return $result;
    }
}
