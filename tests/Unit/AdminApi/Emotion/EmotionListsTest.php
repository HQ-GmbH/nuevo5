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

namespace Shopware\Tests\Unit\AdminApi\Emotion;

use Nuevo5\AdminApi\Emotion\EmotionLists;
use PHPUnit\Framework\TestCase;

/**
 * Rows of the lists in elements: new ones are checked, old ones stay valid.
 */
class EmotionListsTest extends TestCase
{
    /**
     * The new backend checks the same cases (admin-app/tests/emotion-banner-areas.test.ts).
     */
    public function testLinksAsInTheNewBackend(): void
    {
        $cases = json_decode((string) file_get_contents(__DIR__ . '/../../../../admin-app/tests/fixtures/shared/emotion-links.json'), true, 512, JSON_THROW_ON_ERROR);
        static::assertIsArray($cases);
        static::assertNotSame([], $cases);
        foreach ($cases as $case) {
            static::assertSame(
                $case,
                [
                    'link' => $case['link'],
                    'problem' => EmotionLists::linkProblem($case['link']),
                    'banner' => EmotionLists::isBannerLink($case['link']) ? null : 'format',
                    'slide' => EmotionLists::isSlideLink($case['link']) ? null : 'format',
                ]
            );
        }
    }

    public function testAreas(): void
    {
        $old = ['x' => 'a', 'y' => '4', 'width' => 10, 'height' => 10, 'link' => 'javascript:alert(1)', 'resizerIndex' => 0];
        static::assertSame([], EmotionLists::areas([$old], [$old]));
        static::assertSame([], EmotionLists::areas([['y' => 9] + $old], [$old]), 'an old link stays valid when the area moves');
        static::assertSame([['field' => '1.link', 'code' => 'format']], EmotionLists::areas([$old, ['resizerIndex' => 1] + $old], [$old]));
        static::assertSame(
            [['field' => '0.link', 'code' => 'required'], ['field' => '0.x', 'code' => 'type'], ['field' => '0.width', 'code' => 'required']],
            EmotionLists::areas([['x' => '1px', 'y' => 1, 'height' => 1.5]], [])
        );
        static::assertSame([['field' => '0.link', 'code' => 'type']], EmotionLists::areas([['link' => ['a']] + $old], [$old]));
    }

    public function testSlides(): void
    {
        $paths = [4 => 'media/image/a.jpg'];
        $slide = ['path' => 'media/image/a.jpg', 'mediaId' => 4, 'title' => 'A'];
        static::assertSame([], EmotionLists::slides([$slide, ['mediaId' => '4'] + $slide], [], $paths));
        $gone = ['path' => 'media/image/gone.jpg', 'mediaId' => 9];
        static::assertSame([], EmotionLists::slides([['title' => 'new'] + $gone], [$gone], $paths), 'a deleted medium stays as long as nobody chooses another one');
        static::assertSame([
            ['field' => '0.path', 'code' => 'required'],
            ['field' => '1.path', 'code' => 'not_found'],
            ['field' => '2.path', 'code' => 'not_found'],
            ['field' => '3.mediaId', 'code' => 'required'],
            ['field' => '4.mediaId', 'code' => 'type'],
        ], EmotionLists::slides([['mediaId' => 4], $gone, ['path' => 'https://example.com/a.jpg'] + $slide, ['path' => 'media/image/a.jpg'], ['mediaId' => 'x'] + $slide], [], $paths));
    }

    public function testLinksOfSlides(): void
    {
        $paths = [4 => 'a.jpg', 5 => 'b.jpg'];
        $slide = static fn (int $id, mixed $link): array => ['path' => $paths[$id], 'mediaId' => $id, 'link' => $link];
        $old = [$slide(4, 'angebote'), $slide(5, 'angebote'), $slide(4, 7)];
        static::assertSame([], EmotionLists::slides([$slide(5, null), $slide(4, ''), $slide(4, '/angebote'), $slide(5, 'https://example.com/')], [], $paths));
        static::assertSame([], EmotionLists::slides([$slide(4, 7), ['title' => 'new'] + $old[1], $old[0]], $old, $paths), 'old links stay valid in any order');
        static::assertSame([], EmotionLists::slides([$slide(5, 'angebote'), $slide(5, 'angebote')], $old, $paths), 'and with another picture');
        static::assertSame(
            [['field' => '0.link', 'code' => 'format'], ['field' => '2.link', 'code' => 'format'], ['field' => '3.link', 'code' => 'type']],
            EmotionLists::slides([$slide(5, 'other'), $old[0], $old[0], $slide(5, ['a'])], [$old[0]], $paths),
            'a stored link counts once'
        );
    }

    public function testNewIds(): void
    {
        static::assertSame(
            ['ids' => [1 => 7], 'errors' => [['field' => '2.supplierId', 'code' => 'required'], ['field' => '3.supplierId', 'code' => 'type']]],
            EmotionLists::newIds([['supplierId' => '3'], ['supplierId' => 7], [], ['supplierId' => 0]], [['supplierId' => '3']], 'supplierId')
        );
    }
}
