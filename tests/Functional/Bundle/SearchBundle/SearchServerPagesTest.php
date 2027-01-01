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

use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\SearchBundle\Sorting\ProductNumberSorting;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * Pages behind the limit of the search server ("max_result_window") are empty as those behind the last product. Passes
 * with the search server and with the database.
 */
class SearchServerPagesTest extends TestCase
{
    use ContainerTrait;

    public function testPagesAroundTheLimit(): void
    {
        $window = (int) $this->getContainer()->getParameter('shopware.es.index_settings.max_result_window');
        $all = $this->find(0, $window);
        $numbers = array_keys($all->getProducts());
        $total = $all->getTotalCount();
        static::assertGreaterThan(12, $total);

        static::assertSame(\array_slice($numbers, 0, 12), array_keys($this->find(0, 12)->getProducts()));
        foreach ([12, $window - 12, $window - 4, $window, 10 * $window] as $offset) {
            $page = $this->find($offset, 12);
            static::assertSame(\array_slice($numbers, $offset, 12), array_keys($page->getProducts()), 'Offset ' . $offset);
            static::assertSame($total, $page->getTotalCount(), 'Offset ' . $offset);
        }
    }

    private function find(int $offset, int $limit): ProductNumberSearchResult
    {
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);
        $criteria = (new Criteria())->offset($offset)->limit($limit);
        $criteria->addBaseCondition(new CategoryCondition([3]));
        $criteria->addSorting(new ProductNumberSorting());

        return $this->getContainer()->get('shopware_search.product_number_search')->search($criteria, $context);
    }
}
