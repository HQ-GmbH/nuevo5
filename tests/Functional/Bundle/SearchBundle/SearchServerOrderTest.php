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
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Facet\VariantFacet;
use Shopware\Bundle\SearchBundle\ProductNumberSearchInterface;
use Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ManualSorting;
use Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting;
use Shopware\Bundle\SearchBundle\Sorting\PopularitySorting;
use Shopware\Bundle\SearchBundle\Sorting\PriceSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNumberSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductStockSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundleDBAL\QueryBuilderFactory;
use Shopware\Bundle\SearchBundleDBAL\VariantHelper;
use Shopware\Bundle\SearchBundleDBAL\VariantHelperInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\BaseProduct;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestContext;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * The search server lists the expanded variants in the same order as the database, also when a sorting treats them
 * alike and when they are spread over several pages. Without a search server both sides are the database.
 */
#[Group('elasticSearch')]
class SearchServerOrderTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    private const SORTINGS = [
        DeliveryTimeSorting::class,
        ManualSorting::class,
        ManufacturerSorting::class,
        PopularitySorting::class,
        PriceSorting::class,
        ProductNumberSorting::class,
        ProductStockSorting::class,
    ];

    /**
     * @var VariantFacet|false|null
     */
    private $originalFacet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalFacet = $this->variantFacet()->getValue($this->variantHelper());
    }

    protected function tearDown(): void
    {
        $this->variantFacet()->setValue($this->variantHelper(), $this->originalFacet);
        parent::tearDown();
    }

    public function testExpandedVariants(): void
    {
        $context = $this->getContext();
        $category = $this->helper->createCategory(['parent' => 3]);
        $groups = $this->helper->insertConfiguratorData(['n5-size' => ['n5-s', 'n5-m', 'n5-l']]);
        $options = [];
        foreach (['n5-first-', 'n5-second-'] as $number) {
            $configurator = $this->helper->createConfiguratorSet($groups);
            $prices = ['prices' => $this->helper->getGraduatedPrices($context->getCurrentCustomerGroup()->getKey())];
            $variants = $this->helper->generateVariants($configurator['groups'], $number, $prices + $this->helper->getUnitData());
            foreach (array_keys($variants) as $index) {
                $variants[$index] = array_merge($variants[$index], ['inStock' => 5, 'lastStock' => false, 'releaseDate' => null, 'shippingTime' => '3']);
            }
            $this->helper->createProduct(array_merge($this->getProduct($number, $context, $category), ['configuratorSet' => $configurator, 'variants' => $variants]));
            $options = array_map(static fn (array $option): int => (int) $option['id'], $configurator['groups'][0]['options']);
        }
        $group = (int) $groups[0]->getId();
        $connection = $this->getContainer()->get(Connection::class);
        // Ids of the variants of both products alternate
        $rows = $connection->fetchAllAssociative("SELECT id, articleID FROM s_articles_details WHERE ordernumber LIKE 'n5-%-_' ORDER BY id");
        static::assertCount(6, $rows);
        $this->swapVariants($connection, (int) $rows[1]['id'], (int) $rows[4]['id']);
        $this->variantFacet()->setValue($this->variantHelper(), new VariantFacet([$group], [$group]));
        $this->helper->refreshSearchIndexes($context->getShop());

        $condition = new VariantCondition($options, true, $group);
        foreach (self::SORTINGS as $class) {
            foreach ([SortingInterface::SORT_ASC, SortingInterface::SORT_DESC] as $direction) {
                $criteria = $this->criteria($category, $condition, new $class($direction));
                $expected = array_map(intval(...), array_column($this->getContainer()->get(QueryBuilderFactory::class)
                    ->createProductQuery($criteria, $context)->executeQuery()->fetchAllAssociative(), '__variant_id'));
                static::assertCount(6, $expected);
                static::assertSame($expected, $this->pages($category, $condition, new $class($direction), $context), $class . ' ' . $direction);
            }
        }
    }

    /**
     * Exchanges the products of two variants with the same option.
     */
    private function swapVariants(Connection $connection, int $first, int $second): void
    {
        $product = static fn (int $variant): int => (int) $connection->fetchOne('SELECT articleID FROM s_articles_details WHERE id = ?', [$variant]);
        foreach ([[$first, $product($second)], [$second, $product($first)]] as [$variant, $productId]) {
            $connection->update('s_articles_details', ['articleID' => $productId], ['id' => $variant]);
            $connection->update('s_articles_prices', ['articleID' => $productId], ['articledetailsID' => $variant]);
        }
    }

    /**
     * @return list<int>
     */
    private function pages(Category $category, VariantCondition $condition, SortingInterface $sorting, TestContext $context): array
    {
        $ids = [];
        foreach ([0, 2, 4] as $offset) {
            $criteria = $this->criteria($category, $condition, $sorting)->offset($offset)->limit(2);
            $products = $this->getContainer()->get(ProductNumberSearchInterface::class)->search($criteria, $context)->getProducts();
            array_push($ids, ...array_values(array_map(static fn (BaseProduct $product): int => $product->getVariantId(), $products)));
        }

        return $ids;
    }

    private function criteria(Category $category, VariantCondition $condition, SortingInterface $sorting): Criteria
    {
        $criteria = new Criteria();
        $criteria->addBaseCondition(new CategoryCondition([$category->getId()]));
        $criteria->addCondition($condition);
        $criteria->addSorting($sorting);

        return $criteria->offset(0)->limit(100);
    }

    private function variantHelper(): VariantHelper
    {
        $helper = $this->getContainer()->get(VariantHelperInterface::class);
        static::assertInstanceOf(VariantHelper::class, $helper);

        return $helper;
    }

    private function variantFacet(): ReflectionProperty
    {
        return new ReflectionProperty(VariantHelper::class, 'variantFacet');
    }
}
