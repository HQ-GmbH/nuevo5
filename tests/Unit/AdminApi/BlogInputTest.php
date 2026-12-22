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

use Nuevo5\AdminApi\Blog\BlogInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fields of a blog article (docs/backend/blog.md).
 */
class BlogInputTest extends TestCase
{
    private const STORED = [
        'id' => 5, 'title' => ' Old ', 'short_description' => '', 'description' => '<p>x</p>', 'active' => 1, 'display_date' => '2020-01-01 10:00:00', 'category_id' => 3,
        'template' => 'gone.tpl', 'meta_title' => null, 'meta_keywords' => null, 'meta_description' => null, 'shop_ids' => '|1|9|', 'author_id' => null, 'views' => 1,
    ];

    public function testANewArticleNeedsTitleTextAndCategory(): void
    {
        $required = [['title', 'required'], ['shortDescription', 'required'], ['categoryId', 'required']];
        static::assertSame($required, self::errors(BlogInput::check([], null, [1], [])));
        static::assertSame($required, self::errors(BlogInput::check(['title' => ' ', 'shortDescription' => null, 'categoryId' => null], null, [1], [])));

        $checked = BlogInput::check([
            'title' => ' Title ', 'shortDescription' => "a\r\nb", 'description' => " <p>\u{1F600}</p> ", 'categoryId' => 7, 'displayDate' => '2026-12-24T18:30', 'shopIds' => [2, 1, 2],
            'tags' => [' a  b ', 'c, A b', '', 'd'], 'mediaIds' => [4, 4, 5], 'previewMediaId' => 5, 'articleIds' => [], 'authorId' => null, 'template' => 'x.tpl',
        ], null, [1, 2], ['', 'x.tpl']);
        static::assertSame([], $checked['errors']);
        static::assertSame([
            'title' => 'Title', 'short_description' => "a\nb", 'description' => ' <p>&#x1F600;</p> ', 'category_id' => 7, 'display_date' => '2026-12-24 18:30:00', 'shop_ids' => '|2|1|', 'author_id' => null, 'template' => 'x.tpl',
        ], $checked['values']);
        static::assertSame([['a b', 'c', 'd'], [4, 5], 5, []], [$checked['tags'], $checked['mediaIds'], $checked['previewMediaId'], $checked['articleIds']]);
    }

    public function testStoredValuesAreAccepted(): void
    {
        $checked = BlogInput::check(['title' => ' Old ', 'shortDescription' => '', 'template' => 'gone.tpl', 'shopIds' => [1, 9]], self::STORED, [1], []);
        static::assertSame([], $checked['errors']);
        static::assertSame(' Old ', $checked['values']['title']);
        // What is not sent stays as it is
        static::assertSame([null, null, null], [$checked['tags'], $checked['mediaIds'], $checked['articleIds']]);
    }

    #[DataProvider('invalid')]
    public function testRejects(string $field, mixed $value, string $code): void
    {
        static::assertSame([[$field, $code]], self::errors(BlogInput::check([$field => $value], self::STORED, [1], [''])));
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function invalid(): iterable
    {
        yield 'title too long' => ['title', str_repeat('a', 256), 'length'];
        yield 'emoji in the title' => ['title', "\u{1F600}", 'characters'];
        yield 'emoji in a tag' => ['tags', ["\u{1F600}"], 'characters'];
        yield 'tag too long' => ['tags', [str_repeat('a', 256)], 'length'];
        yield 'tags as text' => ['tags', 'a,b', 'type'];
        yield 'description for search engines' => ['metaDescription', str_repeat('a', 151), 'length'];
        yield 'no date' => ['displayDate', '', 'required'];
        yield 'impossible date' => ['displayDate', '2026-02-30 10:00', 'invalid'];
        yield 'date without time' => ['displayDate', '2026-02-20', 'invalid'];
        yield 'unknown template' => ['template', 'other.tpl', 'not_found'];
        yield 'unknown shop' => ['shopIds', [3], 'not_found'];
        yield 'media ids as text' => ['mediaIds', ['1'], 'type'];
        yield 'too many articles' => ['articleIds', range(1, 201), 'too_many'];
        yield 'shops as text' => ['shopIds', '1', 'type'];
        yield 'active as number' => ['active', 1, 'type'];
        yield 'author' => ['authorId', 0, 'type'];
        yield 'calls cannot be changed' => ['views', 0, 'unknown'];
    }

    public function testExactlyOnePreviewPicture(): void
    {
        static::assertNull(BlogInput::preview([], 3, [3]));
        static::assertSame(1, BlogInput::preview([1, 2, 3], null, []));
        static::assertSame(3, BlogInput::preview([1, 2, 3], 3, [2]));
        static::assertSame(2, BlogInput::preview([1, 2, 3], null, [9, 2, 3]));
        // The marked picture was removed: the next one takes its place
        static::assertSame(1, BlogInput::preview([1, 3], null, [2]));
    }

    public function testTemplatesOfTheSetting(): void
    {
        static::assertSame([['id' => '', 'name' => 'Standard'], ['id' => 'a.tpl', 'name' => 'Wide: new'], ['id' => 'b.tpl', 'name' => 'b.tpl']], BlogInput::templates(":Standard;a.tpl:Wide: new;\nb.tpl;a.tpl:Twice;"));
        static::assertSame([], BlogInput::templates(''));
    }

    /**
     * @param array{errors: list<array{field: string, code: string}>, ...} $checked
     *
     * @return list<array{string, string}>
     */
    private static function errors(array $checked): array
    {
        return array_map(static fn (array $error): array => [$error['field'], $error['code']], $checked['errors']);
    }
}
