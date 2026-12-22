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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Category\CategoryCopies;
use Nuevo5\AdminApi\Category\CategoryListing;
use Nuevo5\AdminApi\Category\CategoryManualSorting;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Sorting\ManualSorting;
use Shopware\Bundle\SearchBundle\Sorting\PriceSorting;

class CategoryArticlesTest extends TestCase
{
    public function testRunType(): void
    {
        static::assertLessThanOrEqual(20, \strlen(CategoryCopies::TYPE));
    }

    public function testStoredIds(): void
    {
        static::assertSame([], CategoryListing::ids(null));
        static::assertSame([], CategoryListing::ids(''));
        static::assertSame([3, 5], CategoryListing::ids('|3|5|'));
        static::assertSame([3], CategoryListing::ids('3'));
    }

    public function testManualSortingIsRecognized(): void
    {
        static::assertTrue(CategoryListing::isManual((string) json_encode([ManualSorting::class => ['direction' => 'ASC']])));
        static::assertFalse(CategoryListing::isManual((string) json_encode([PriceSorting::class => ['direction' => 'ASC']])));
        static::assertFalse(CategoryListing::isManual('broken'));
    }

    public function testPositions(): void
    {
        static::assertSame(
            ['positions' => [7 => 2, 5 => 1], 'code' => null],
            CategoryManualSorting::check([['articleId' => 7, 'position' => 2], ['articleId' => 5, 'position' => 1]])
        );
        foreach ([
            'required' => [],
            'type' => [['articleId' => '7', 'position' => 1]],
            'min' => [['articleId' => 7, 'position' => 0]],
            'duplicate' => [['articleId' => 7, 'position' => 1], ['articleId' => 8, 'position' => 1]],
            'too_many' => array_map(static fn (int $id): array => ['articleId' => $id, 'position' => $id], range(1, 101)),
        ] as $code => $positions) {
            static::assertSame(['positions' => [], 'code' => $code], CategoryManualSorting::check($positions));
        }
        static::assertSame('duplicate', CategoryManualSorting::check([['articleId' => 7, 'position' => 1], ['articleId' => 7, 'position' => 2]])['code']);
        static::assertSame('type', CategoryManualSorting::check([['articleId' => 7, 'position' => 1, 'x' => 1]])['code']);
        static::assertSame('type', CategoryManualSorting::check('7')['code']);
    }
}
