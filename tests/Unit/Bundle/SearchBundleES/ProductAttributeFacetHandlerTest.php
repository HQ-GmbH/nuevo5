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

namespace Shopware\Tests\Unit\Bundle\SearchBundleES;

use ONGR\ElasticsearchDSL\Search;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Facet\ProductAttributeFacet;
use Shopware\Bundle\SearchBundle\FacetResult\BooleanFacetResult;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListFacetResult;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\SearchBundleES\FacetHandler\ProductAttributeFacetHandler;
use Shopware\Bundle\SearchBundleES\VariantListing;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

class ProductAttributeFacetHandlerTest extends TestCase
{
    /**
     * A page can contain several lists, for instance in a shopping world. The handler is the same for all of them.
     */
    public function testEverySearchOnlyGetsItsOwnFacets(): void
    {
        $variantListing = static::createStub(VariantListing::class);
        $variantListing->method('restrictFacet')->willReturnArgument(0);
        $handler = new ProductAttributeFacetHandler(static::createStub(CrudServiceInterface::class), $variantListing);
        $context = static::createStub(ShopContextInterface::class);

        foreach ([
            [ProductAttributeFacet::MODE_VALUE_LIST_RESULT, ['buckets' => [['key' => '10'], ['key' => '20']]], ValueListFacetResult::class],
            [ProductAttributeFacet::MODE_BOOLEAN_RESULT, ['product_attribute_attr1_count' => ['value' => 2]], BooleanFacetResult::class],
            [ProductAttributeFacet::MODE_VALUE_LIST_RESULT, ['buckets' => [['key' => '30']]], ValueListFacetResult::class],
        ] as [$mode, $aggregation, $expected]) {
            $facet = new ProductAttributeFacet('attr1', $mode, 'form', 'Label');
            $criteria = (new Criteria())->addFacet($facet);
            $result = new ProductNumberSearchResult([], 2, []);

            $handler->handle($facet, $criteria, new Search(), $context);
            $handler->hydrate(['aggregations' => [$facet->getName() => $aggregation]], $result, $criteria, $context);

            static::assertCount(1, $result->getFacets());
            static::assertInstanceOf($expected, $result->getFacets()[0]);
        }
    }
}
