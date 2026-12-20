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

namespace Shopware\Tests\Unit\Components\Legal;

use Nuevo5\Components\Legal\GuaranteeNoticeDocument;
use PHPUnit\Framework\TestCase;

class GuaranteeNoticeDocumentTest extends TestCase
{
    private const TEXTS = [
        'title' => 'Hinweis',
        'intro' => 'Zu Ihrer Bestellung 20001 vom 20.12.2026',
        'noticeTitle' => 'Mitteilung',
        'labelsTitle' => 'Haltbarkeitsgarantie',
        'articleNumber' => 'Artikelnummer',
        'years' => 'Jahre',
    ];

    public function testNoticeAndLabelsAreEmbeddedWithEscapedTexts(): void
    {
        $html = GuaranteeNoticeDocument::html(
            self::TEXTS,
            'data:image/png;base64,AAAA',
            [['ordernumber' => 'SW<1>', 'name' => 'Stuhl "Eiche" & Tisch', 'years' => '5', 'image' => 'data:image/gif;base64,BBBB']]
        );

        static::assertStringContainsString('<h1>Hinweis</h1>', $html);
        static::assertStringContainsString('<h2>Mitteilung</h2>', $html);
        static::assertStringContainsString('src="data:image/png;base64,AAAA"', $html);
        static::assertStringContainsString('<h2>Haltbarkeitsgarantie</h2>', $html);
        static::assertStringContainsString('Stuhl &quot;Eiche&quot; &amp; Tisch (Artikelnummer SW&lt;1&gt;): 5 Jahre', $html);
        static::assertStringContainsString('src="data:image/gif;base64,BBBB"', $html);
        static::assertStringNotContainsString('<1>', $html);
    }

    public function testSectionsWithoutContentAreLeftOut(): void
    {
        $noticeOnly = GuaranteeNoticeDocument::html(self::TEXTS, 'data:image/png;base64,AAAA', []);
        static::assertStringContainsString('Mitteilung', $noticeOnly);
        static::assertStringNotContainsString('Haltbarkeitsgarantie', $noticeOnly);

        $labelsOnly = GuaranteeNoticeDocument::html(
            self::TEXTS,
            null,
            [['ordernumber' => 'SW1', 'name' => 'Stuhl', 'years' => '', 'image' => 'data:image/png;base64,CCCC']]
        );
        static::assertStringNotContainsString('<h2>Mitteilung</h2>', $labelsOnly);
        static::assertStringContainsString('Stuhl (Artikelnummer SW1)</p>', $labelsOnly);
    }

    public function testFilenameIsReducedToSafeCharacters(): void
    {
        static::assertSame('Gewaehrleistungshinweis-20001.pdf', GuaranteeNoticeDocument::filename('Gewaehrleistungshinweis', '20001'));
        static::assertSame('Legal-guarantee-notice-A-1.pdf', GuaranteeNoticeDocument::filename('Legal guarantee/notice', 'A 1'));
        static::assertSame('Gewaehrleistungshinweis.pdf', GuaranteeNoticeDocument::filename('../', ''));
    }

    public function testImageTypeIsDetectedBySignature(): void
    {
        static::assertSame('image/png', GuaranteeNoticeDocument::imageType("\x89PNG\r\n\x1a\nrest"));
        static::assertSame('image/jpeg', GuaranteeNoticeDocument::imageType("\xFF\xD8\xFF\xE0rest"));
        static::assertSame('image/gif', GuaranteeNoticeDocument::imageType('GIF89arest'));
        static::assertSame('', GuaranteeNoticeDocument::imageType('<svg xmlns="http://www.w3.org/2000/svg"/>'));
    }
}
