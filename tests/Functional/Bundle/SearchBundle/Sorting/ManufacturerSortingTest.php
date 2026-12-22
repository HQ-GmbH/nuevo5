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

namespace Shopware\Tests\Functional\Bundle\SearchBundle\Sorting;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNameSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContext;
use Shopware\Models\Article\Article;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

#[Group('skipElasticsearch')]
class ManufacturerSortingTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    private const PRODUCTS = ['n5-z' => 'zeta', 'n5-none' => null, 'n5-a' => 'Alpha', 'n5-u' => 'Über', 'n5-t' => 'Tau', 'n5-gone' => 0];

    /**
     * @var array<string, int>
     */
    private array $manufacturers = [];

    public function testAscending(): void
    {
        $this->assertOrder(self::PRODUCTS, ['n5-a', 'n5-t', 'n5-u', 'n5-z', 'n5-none', 'n5-gone'], new ManufacturerSorting());
    }

    public function testDescendingKeepsProductsWithoutManufacturerLast(): void
    {
        $this->assertOrder(self::PRODUCTS, ['n5-z', 'n5-u', 'n5-t', 'n5-a', 'n5-none', 'n5-gone'], new ManufacturerSorting(SortingInterface::SORT_DESC));
    }

    public function testManufacturersOfTheSameNameStayTogether(): void
    {
        $this->assertOrder(
            ['n5-1' => 'Same', 'n5-2' => 'same', 'n5-3' => 'Same', 'n5-4' => 'same'],
            ['n5-3', 'n5-1', 'n5-4', 'n5-2'],
            new ManufacturerSorting(),
            new ProductNameSorting(SortingInterface::SORT_DESC)
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function getProduct(string $number, ShopContext $context, ?Category $category = null, $additionally = []): array
    {
        return ['name' => $number] + parent::getProduct($number, $context, $category);
    }

    /**
     * @param string|int|null $additionally name of the manufacturer, 0 for one that does not exist any more
     */
    protected function createProduct(string $number, ShopContext $context, Category $category, $additionally): Article
    {
        $product = parent::createProduct($number, $context, $category, []);
        $connection = $this->getContainer()->get(Connection::class);
        $id = $additionally === 0 ? 999999999 : null;
        if (\is_string($additionally)) {
            if (!isset($this->manufacturers[$additionally])) {
                $connection->insert('s_articles_supplier', ['name' => $additionally, 'img' => '', 'link' => '', 'changed' => '2026-01-01 00:00:00']);
                $this->manufacturers[$additionally] = (int) $connection->lastInsertId();
            }
            $id = $this->manufacturers[$additionally];
        }
        $connection->update('s_articles', ['supplierID' => $id], ['id' => $product->getId()]);

        return $product;
    }

    /**
     * @param array<string, mixed> $products
     * @param list<string>         $expected
     */
    private function assertOrder(array $products, array $expected, SortingInterface ...$sortings): void
    {
        $result = $this->search($products, $expected, null, [], [], $sortings);
        $this->assertSearchResultSorting($result, $expected);
    }
}
