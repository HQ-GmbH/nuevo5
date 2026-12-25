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

namespace Shopware\Tests\Unit\Components\Template;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * {imageSize}: the size must be the one of the file, otherwise images would appear larger or smaller than before.
 */
class ImageSizeTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../engine/Library/Enlight/Template/Plugins/function.imageSize.php';
    }

    /**
     * @param array<string, mixed> $image
     */
    #[DataProvider('images')]
    public function testSize(string $expected, array $image, int $maxWidth = 200, int $maxHeight = 200): void
    {
        $image['thumbnails'] = [['maxWidth' => 1, 'maxHeight' => 1], ['maxWidth' => $maxWidth, 'maxHeight' => $maxHeight]];

        static::assertSame($expected, smarty_function_imageSize(['image' => $image, 'thumbnail' => 1]));
    }

    /**
     * @return iterable<string, array{0: string, 1: array<string, mixed>, 2?: int, 3?: int}>
     */
    public static function images(): iterable
    {
        yield 'landscape' => ['width="200" height="100"', ['width' => 1400, 'height' => 700]];
        yield 'portrait' => ['width="133" height="200"', ['width' => '800', 'height' => '1200']];
        yield 'never larger than the original' => ['width="120" height="80"', ['width' => 120, 'height' => 80]];
        yield 'thumbnail without height' => ['width="600" height="300"', ['width' => 1400, 'height' => 700], 600, 0];
        yield 'very flat' => ['width="200" height="1"', ['width' => 5000, 'height' => 4]];
        yield 'size unknown' => ['', ['width' => null, 'height' => null]];
        yield 'svg' => ['', ['width' => 100, 'height' => 100, 'extension' => 'svg']];
    }

    public function testWithoutImage(): void
    {
        static::assertSame('', smarty_function_imageSize([]));
        static::assertSame('', smarty_function_imageSize(['image' => null]));
        static::assertSame('', smarty_function_imageSize(['image' => ['width' => 10, 'height' => 10, 'thumbnails' => []]]));
    }
}
