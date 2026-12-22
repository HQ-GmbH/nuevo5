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

namespace Shopware\Tests\Unit\Components\Media;

use Nuevo5\Components\Media\MediaReferenceScanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the clean-up of unused media finds in texts. A use that is missed here would take a medium that is needed.
 */
class MediaReferenceScannerTest extends TestCase
{
    #[DataProvider('files')]
    public function testFindsFiles(string $content, string $stem): void
    {
        static::assertContains($stem, MediaReferenceScanner::references($content)['stems']);
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function files(): iterable
    {
        yield 'Smarty tag' => ['<img src="{media path=\'media/image/Beach-Towel_1.jpg\'}">', 'beach-towel_1'];
        yield 'absolute address' => ['<a href="https://shop.example/media/pdf/manual.pdf?x=1">', 'manual'];
        yield 'encoded folders' => ['https://cdn.example/media/image/a1/b2/c3/towel.png', 'towel'];
        yield 'thumbnail' => ['media/image/thumbnail/towel_200x200.jpg', 'towel'];
        yield 'thumbnail high dpi' => ['media/image/thumbnail/towel_1280x1280@2x.webp', 'towel'];
        yield 'name that looks like a thumbnail' => ['media/image/balmoral_720x600.jpg', 'balmoral_720x600'];
        yield 'JSON' => ['{"path":"media\/image\/towel.jpg"}', 'towel'];
        yield 'JSON in JSON' => ['{"data":"{\"path\":\"media\\\\\/image\\\\\/towel.jpg\"}"}', 'towel'];
        yield 'serialized' => ['a:1:{s:3:"img";s:21:"media/image/towel.jpg";}', 'towel'];
        yield 'URL encoded' => ['?src=media%2Fimage%2Ftowel.jpg', 'towel'];
        yield 'HTML encoded' => ['media&#x2F;image&#x2F;towel.jpg', 'towel'];
        yield 'CSS' => ['background:url(media/image/towel.jpg)', 'towel'];
        yield 'srcset' => ['srcset="media/image/a.jpg 1x, media/image/b.jpg 2x"', 'b'];
        yield 'end of a sentence' => ['See media/pdf/manual.pdf.', 'manual'];
    }

    #[DataProvider('numbers')]
    public function testFindsIds(string $content, int $id): void
    {
        static::assertContains($id, MediaReferenceScanner::references($content)['ids']);
    }

    /**
     * @return iterable<string, array{0: string, 1: int}>
     */
    public static function numbers(): iterable
    {
        yield 'JSON number' => ['{"mediaId":815}', 815];
        yield 'JSON text' => ['{"media_id" : "815"}', 815];
        yield 'JSON in JSON' => ['{\"mediaId\":\"815\"}', 815];
        yield 'nested' => ['[{"a":{"b":[{"mediaId":815}]}}]', 815];
        yield 'list' => ['{"mediaIds":[1,2,815]}', 815];
        yield 'record' => ['{"media":{"id":815,"name":"x"}}', 815];
        yield 'pipes' => ['{"media":"|7|815|"}', 815];
        yield 'serialized number' => ['a:1:{s:7:"mediaId";i:815;}', 815];
        yield 'serialized text' => ['a:1:{s:7:"mediaID";s:3:"815";}', 815];
        yield 'serialized list' => ['a:1:{s:8:"mediaIds";a:2:{i:0;i:4;i:1;i:815;}}', 815];
    }

    /**
     * A text that cannot be searched must end the search instead of counting as a text without media.
     */
    public function testTextThatCannotBeSearched(): void
    {
        $limit = (string) ini_get('pcre.backtrack_limit');
        $jit = (string) ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $this->expectException(RuntimeException::class);
            MediaReferenceScanner::references(str_repeat('media-image ', 50) . 'media/image/towel.jpg');
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
            ini_set('pcre.jit', $jit);
        }
    }

    public function testStemOnlyForNamesFoundReliably(): void
    {
        static::assertSame('beach-towel_1', MediaReferenceScanner::stem('media/image/Beach-Towel_1.JPG'));
        static::assertSame('towel', MediaReferenceScanner::stem('towel.jpg'));
        foreach (['media/image/beach towel.jpg', 'media/image/strandtücher.jpg', 'media/archive/towel.tar.gz', 'media/image/towel', ''] as $path) {
            static::assertNull(MediaReferenceScanner::stem($path), $path);
        }
    }

    public function testFindsMediaInTranslations(): void
    {
        $data = serialize(['__attribute_banner' => '815', 'txtArtikel' => '4711', 'gallery' => '|12|13|', 'imagePath' => 99]);

        static::assertSame([815, 12, 13, 99], MediaReferenceScanner::translated($data, ['banner', 'gallery', 'imagePath']));
        static::assertSame([], MediaReferenceScanner::translated($data, []));
    }
}
