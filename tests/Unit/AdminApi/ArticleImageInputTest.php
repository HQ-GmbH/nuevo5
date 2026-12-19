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

use Nuevo5\AdminApi\Form\ArticleImageInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Images of the article page (C3c5): form of a request, preview image, hints on missing alternative texts.
 */
class ArticleImageInputTest extends TestCase
{
    public function testExistingAndNewImages(): void
    {
        $result = ArticleImageInput::check([
            ['id' => 4, 'main' => false, 'description' => "Vorderseite\nmit Etikett "],
            ['mediaId' => 17, 'main' => true, 'description' => 'Rückseite', 'mappings' => [[9, 3], [5]]],
            ['id' => 6, 'mediaId' => 99],
        ]);

        static::assertSame([], $result['errors']);
        static::assertSame([
            ['id' => 4, 'mediaId' => null, 'main' => false, 'description' => 'Vorderseite mit Etikett', 'mappings' => null],
            ['id' => null, 'mediaId' => 17, 'main' => true, 'description' => 'Rückseite', 'mappings' => [[3, 9], [5]]],
            ['id' => 6, 'mediaId' => null, 'main' => false, 'description' => '', 'mappings' => null],
        ], $result['images'], 'an existing image keeps its medium; options of a rule are sorted');
    }

    /**
     * @return iterable<string, array{0: mixed, 1: array{field: string, code: string}}>
     */
    public static function invalidInput(): iterable
    {
        yield 'not a list' => [['id' => 1], ['field' => 'images', 'code' => 'type']];
        yield 'too many' => [array_fill(0, ArticleImageInput::MAX_IMAGES + 1, ['mediaId' => 1]), ['field' => 'images', 'code' => 'length']];
        yield 'entry as list' => [[[1, 2]], ['field' => 'images.0', 'code' => 'type']];
        yield 'unknown field' => [[['id' => 1, 'path' => 'x']], ['field' => 'images.0.path', 'code' => 'unknown']];
        yield 'neither id nor medium' => [[['main' => true]], ['field' => 'images.0.id', 'code' => 'required']];
        yield 'id as text' => [[['id' => '1']], ['field' => 'images.0.id', 'code' => 'type']];
        yield 'id zero' => [[['id' => 0]], ['field' => 'images.0.id', 'code' => 'min']];
        yield 'id twice' => [[['id' => 3], ['id' => 3]], ['field' => 'images.1.id', 'code' => 'duplicate']];
        yield 'medium twice' => [[['mediaId' => 3], ['mediaId' => 3]], ['field' => 'images.1.mediaId', 'code' => 'duplicate']];
        yield 'main as number' => [[['id' => 3, 'main' => 1]], ['field' => 'images.0.main', 'code' => 'type']];
        yield 'two preview images' => [[['id' => 3, 'main' => true], ['id' => 4, 'main' => true]], ['field' => 'images', 'code' => 'main']];
        yield 'description too long' => [[['id' => 3, 'description' => str_repeat('ä', ArticleImageInput::MAX_DESCRIPTION + 1)]], ['field' => 'images.0.description', 'code' => 'length']];
        yield 'description as number' => [[['id' => 3, 'description' => 5]], ['field' => 'images.0.description', 'code' => 'type']];
        yield 'mappings as object' => [[['id' => 3, 'mappings' => ['a' => [1]]]], ['field' => 'images.0.mappings', 'code' => 'type']];
        yield 'empty rule' => [[['id' => 3, 'mappings' => [[]]]], ['field' => 'images.0.mappings.0', 'code' => 'required']];
        yield 'option as text' => [[['id' => 3, 'mappings' => [['1']]]], ['field' => 'images.0.mappings.0', 'code' => 'type']];
        yield 'option twice in a rule' => [[['id' => 3, 'mappings' => [[1, 1]]]], ['field' => 'images.0.mappings.0', 'code' => 'duplicate']];
        yield 'same rule twice' => [[['id' => 3, 'mappings' => [[1, 2], [2, 1]]]], ['field' => 'images.0.mappings.1', 'code' => 'duplicate']];
        yield 'too many rules' => [[['id' => 3, 'mappings' => array_map(static fn (int $i): array => [$i], range(1, ArticleImageInput::MAX_RULES + 1))]], ['field' => 'images.0.mappings', 'code' => 'length']];
    }

    /**
     * @param array{field: string, code: string} $error
     */
    #[DataProvider('invalidInput')]
    public function testInvalidInputIsReported(mixed $input, array $error): void
    {
        static::assertContains($error, ArticleImageInput::check($input)['errors']);
    }

    public function testNoImagesIsAllowed(): void
    {
        static::assertSame(['images' => [], 'errors' => []], ArticleImageInput::check([]));
    }

    public function testPreviewImageIsTheMarkedOneOrTheFirst(): void
    {
        static::assertSame(1, ArticleImageInput::mainIndex([['main' => false], ['main' => true]]));
        static::assertSame(0, ArticleImageInput::mainIndex([['main' => false], ['main' => false]]));
        static::assertNull(ArticleImageInput::mainIndex([]));
    }

    public function testMissingAlternativeTextsAreHints(): void
    {
        static::assertSame(
            [['imageId' => 2, 'code' => 'missing_alt'], ['imageId' => 3, 'code' => 'missing_alt']],
            ArticleImageInput::warnings([
                ['id' => 1, 'description' => 'Flasche von vorn'],
                ['id' => 2, 'description' => ''],
                ['id' => 3, 'description' => '   '],
            ])
        );
    }

    public function testPreviewPathAsTheMediaManagerCreatesIt(): void
    {
        static::assertSame('media/image/thumbnail/flasche_140x140.jpg', ArticleImageInput::previewPath('IMAGE', 'flasche', 'jpg'));
        static::assertNull(ArticleImageInput::previewPath('VECTOR', 'logo', 'svg'));
        static::assertNull(ArticleImageInput::previewPath('IMAGE', '', 'jpg'));
    }
}
