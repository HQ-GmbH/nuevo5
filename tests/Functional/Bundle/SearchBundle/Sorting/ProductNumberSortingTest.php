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

use PHPUnit\Framework\Attributes\Group;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\SearchBundle\Sorting\ProductNumberSorting;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;

#[Group('elasticSearch')]
class ProductNumberSortingTest extends TestCase
{
    public function testNameSorting(): void
    {
        $sorting = new ProductNumberSorting();

        $this->search(
            [
                'first' => 'Charlie',
                'second' => 'Alpha',
                'third' => 'Bravo',
            ],
            ['first', 'second', 'third'],
            null,
            [],
            [],
            [$sorting]
        );
    }

    public function testCaseAndHyphens(): void
    {
        $this->search(
            ['n5-B-1' => null, 'n5-a-2' => null, 'N5-A-10' => null, 'n5-c' => null],
            ['N5-A-10', 'n5-a-2', 'n5-B-1', 'n5-c'],
            null,
            [],
            [],
            [new ProductNumberSorting()]
        );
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
