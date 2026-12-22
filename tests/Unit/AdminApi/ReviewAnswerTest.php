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

use Nuevo5\AdminApi\Review\ReviewAnswer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Markup of the shop's answer to a review (docs/backend/reviews.md).
 */
class ReviewAnswerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function answers(): iterable
    {
        yield 'text' => ['Danke & bis bald, 5 > 4', true];
        yield 'editor' => ['<p style="text-align: center;">Danke <strong>sehr</strong>, <em>Ömer</em></p><ul><li><p>eins</p></li></ul>', true];
        yield 'link' => ['<p><a href="https://shop.example/x" target="_blank" rel="noopener">Shop</a> <a href="mailto:a@example.org">Mail</a> <a href="/kontakt">Kontakt</a></p>', true];
        yield 'script' => ['<p>Hallo</p><script>alert(1)</script>', false];
        yield 'event' => ['<p onclick="alert(1)">Hallo</p>', false];
        yield 'javascript link' => ['<a href="javascript:alert(1)">x</a>', false];
        yield 'javascript link with a tab' => ["<a href=\"java\tscript:alert(1)\">x</a>", false];
        yield 'encoded javascript link' => ['<a href="javascript&#58;alert(1)">x</a>', false];
        yield 'data link' => ['<a href="data:text/html,x">x</a>', false];
        yield 'picture' => ['<img src="x" onerror="alert(1)">', false];
        yield 'style' => ['<p style="position:fixed">x</p>', false];
        yield 'comment' => ['<p>x</p><!-- x -->', false];
        yield 'end of the surrounding element' => ['</div></body><p>x</p>', false];
        yield 'frame' => ['<iframe src="https://example.org"></iframe>', false];
    }

    #[DataProvider('answers')]
    public function testAllowsSimpleFormattingOnly(string $html, bool $allowed): void
    {
        static::assertSame($allowed, ReviewAnswer::isAllowed($html));
    }

    public function testAnswerWithoutTextIsNone(): void
    {
        static::assertNull(ReviewAnswer::normalize('<p>&nbsp;</p><p><br></p>'));
        static::assertSame('<p>Danke</p>', ReviewAnswer::normalize(" <p>Danke</p>\n"));
    }
}
