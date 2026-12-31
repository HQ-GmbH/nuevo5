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

namespace Shopware\Tests\Unit\Components\Pdf;

use Nuevo5\Components\Pdf\DocumentComment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentCommentTest extends TestCase
{
    #[DataProvider('comments')]
    public function testToHtml(string $comment, string $html): void
    {
        static::assertSame($html, DocumentComment::toHtml($comment));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function comments(): array
    {
        return [
            'empty' => ['', ''],
            'text' => ['Vielen Dank für 5 €', 'Vielen Dank für 5 €'],
            'line breaks' => ["Eins\nZwei\r\nDrei", "Eins<br>\nZwei<br>\r\nDrei"],
            'line breaks as markup' => ["Eins<br>Zwei<BR />\nDrei", "Eins<br>\nZwei<br>\nDrei"],
            'markup is text' => ['<b>Muster</b> & "Co"', '&lt;b&gt;Muster&lt;/b&gt; &amp; &quot;Co&quot;'],
        ];
    }
}
