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

use Nuevo5\AdminApi\Form\ArticleCategoryInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Categories of the article page (C3c4): form of a request, parents from the category path, shop trees.
 */
class ArticleCategoryInputTest extends TestCase
{
    public function testValidCategoriesAndSeoCategories(): void
    {
        $result = ArticleCategoryInput::check([5, 7, 12], [['shopId' => 1, 'categoryId' => 7], ['shopId' => 2, 'categoryId' => 12]]);

        static::assertSame([], $result['errors']);
        static::assertSame([5, 7, 12], $result['categories']);
        static::assertSame([0 => ['shopId' => 1, 'categoryId' => 7], 1 => ['shopId' => 2, 'categoryId' => 12]], $result['seoCategories']);
    }

    public function testNoCategoriesIsAllowed(): void
    {
        $result = ArticleCategoryInput::check([], []);

        static::assertSame([], $result['errors']);
        static::assertSame([], $result['categories']);
    }

    /**
     * @return iterable<string, array{0: mixed, 1: mixed, 2: array{field: string, code: string}}>
     */
    public static function invalidInput(): iterable
    {
        yield 'categories missing' => [null, [], ['field' => 'categories', 'code' => 'type']];
        yield 'categories as object' => [['a' => 5], [], ['field' => 'categories', 'code' => 'type']];
        yield 'id as text' => [['5'], [], ['field' => 'categories.0', 'code' => 'type']];
        yield 'root category' => [[1], [], ['field' => 'categories.0', 'code' => 'min']];
        yield 'id twice' => [[5, 5], [], ['field' => 'categories.1', 'code' => 'duplicate']];
        yield 'too many' => [range(2, ArticleCategoryInput::MAX_CATEGORIES + 2), [], ['field' => 'categories', 'code' => 'length']];
        yield 'seo as object' => [[5], ['shopId' => 1], ['field' => 'seoCategories', 'code' => 'type']];
        yield 'seo entry as list' => [[5], [[1, 5]], ['field' => 'seoCategories.0', 'code' => 'type']];
        yield 'seo unknown field' => [[5], [['shopId' => 1, 'categoryId' => 5, 'x' => 1]], ['field' => 'seoCategories.0.x', 'code' => 'unknown']];
        yield 'seo shop missing' => [[5], [['categoryId' => 5]], ['field' => 'seoCategories.0.shopId', 'code' => 'type']];
        yield 'seo shop zero' => [[5], [['shopId' => 0, 'categoryId' => 5]], ['field' => 'seoCategories.0.shopId', 'code' => 'min']];
        yield 'seo shop twice' => [[5, 6], [['shopId' => 1, 'categoryId' => 5], ['shopId' => 1, 'categoryId' => 6]], ['field' => 'seoCategories.1.shopId', 'code' => 'duplicate']];
        yield 'seo category not assigned' => [[5], [['shopId' => 1, 'categoryId' => 6]], ['field' => 'seoCategories.0.categoryId', 'code' => 'not_assigned']];
    }

    /**
     * @param array{field: string, code: string} $error
     */
    #[DataProvider('invalidInput')]
    public function testInvalidInputIsReported(mixed $categories, mixed $seoCategories, array $error): void
    {
        $result = ArticleCategoryInput::check($categories, $seoCategories);

        static::assertContains($error, $result['errors']);
    }

    public function testInvalidSeoEntriesAreLeftOutAndKeepTheirIndex(): void
    {
        $result = ArticleCategoryInput::check([5, 6], [['shopId' => 1, 'categoryId' => 9], ['shopId' => 2, 'categoryId' => 6]]);

        static::assertSame([1 => ['shopId' => 2, 'categoryId' => 6]], $result['seoCategories']);
    }

    public function testParentIdsFromThePathRootFirst(): void
    {
        static::assertSame([3, 10, 25], ArticleCategoryInput::parentIds('|25|10|3|1|'));
        static::assertSame([], ArticleCategoryInput::parentIds(''));
        static::assertSame([], ArticleCategoryInput::parentIds('|1|'));
    }

    public function testCategoryInTheTreeOfAShop(): void
    {
        static::assertTrue(ArticleCategoryInput::inShopTree(25, [3, 10], 3), 'below the main category of the shop');
        static::assertTrue(ArticleCategoryInput::inShopTree(3, [], 3), 'the main category itself');
        static::assertFalse(ArticleCategoryInput::inShopTree(25, [4, 10], 3), 'another shop');
        static::assertFalse(ArticleCategoryInput::inShopTree(25, [3, 10], null), 'shop without category');
    }
}
