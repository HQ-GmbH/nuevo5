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

namespace Shopware\Tests\Unit\Components\Datev;

use DateTimeImmutable;
use Nuevo5\Components\Datev\DatevDocument;
use Nuevo5\Components\Datev\DocumentPackage;
use Nuevo5\Components\Datev\Extf\Booking;
use Nuevo5\Components\Datev\Extf\ExtfFormat;
use PHPUnit\Framework\TestCase;

/**
 * Document package of the DATEV XML interface online (document.xml) and the document link of the booking batch.
 */
class DocumentPackageTest extends TestCase
{
    public function testDocumentXml(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'n5dv');
        static::assertIsString($path);
        try {
            DocumentPackage::writeDocumentXml($path, (static function () {
                yield ['guid' => 'E0A08953-FBAA-4054-AF36-993D5D68F040', 'file' => 'RE_1001_1.pdf'];
                yield ['guid' => '0B1C2D3E-4F50-4617-8899-AABBCCDDEEFF', 'file' => 'GS_1002_2.pdf'];
            })(), new DateTimeImmutable('2026-12-01 10:00:00'));
            $xml = simplexml_load_file($path);
            static::assertNotFalse($xml);
            static::assertSame('archive', $xml->getName());
            static::assertSame(DocumentPackage::NAMESPACE, $xml->getNamespaces()[''] ?? null);
            static::assertSame('6.0', (string) $xml['version']);
            $xml->registerXPathNamespace('d', DocumentPackage::NAMESPACE);
            $date = $xml->xpath('/d:archive/d:header/d:date');
            static::assertIsArray($date);
            static::assertSame('2026-12-01T10:00:00', (string) $date[0]);
            $documents = $xml->xpath('/d:archive/d:content/d:document');
            static::assertIsArray($documents);
            static::assertCount(2, $documents);
            static::assertSame('E0A08953-FBAA-4054-AF36-993D5D68F040', (string) $documents[0]['guid']);
            $xml->registerXPathNamespace('xsi', 'http://www.w3.org/2001/XMLSchema-instance');
            $extension = $xml->xpath('/d:archive/d:content/d:document[1]/d:extension[@xsi:type="File"]/@name');
            static::assertIsArray($extension);
            static::assertSame('RE_1001_1.pdf', (string) ($extension[0] ?? ''));
            static::assertStringContainsString('<extension xsi:type="File" name="GS_1002_2.pdf"/>', (string) file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    public function testLinkNamesAndLimits(): void
    {
        $booking = new Booking(11900, Booking::DEBIT, 'EUR', '10000', '8400', '', new DateTimeImmutable('2026-11-05'), 'RE1', 'RE RE1');
        $row = ExtfFormat::dataRow($booking->withDocumentLink(DocumentPackage::link('e0a08953-fbaa-4054-af36-993d5d68f040')));
        // Example of the format description, field 20
        static::assertSame('"BEDI ""E0A08953-FBAA-4054-AF36-993D5D68F040"""', explode(';', $row)[19]);
        static::assertSame([], ExtfFormat::check($booking->withDocumentLink(DocumentPackage::link(DocumentPackage::newGuid()))));

        static::assertSame('RE_RE-2026-1001_5.pdf', DocumentPackage::fileName(DatevDocument::TYPE_INVOICE, 'RE/2026/1001', 5));
        static::assertSame('GS_Gutschrift-1_6.pdf', DocumentPackage::fileName(DatevDocument::TYPE_CREDIT, 'Gutschrift 1ä', 6));
        static::assertSame('SR_7.pdf', DocumentPackage::fileName(DatevDocument::TYPE_CANCELLATION, '', 7));

        static::assertTrue(DocumentPackage::fits(0, 0, DocumentPackage::MAX_BYTES * 2), 'An empty package takes any file');
        static::assertFalse(DocumentPackage::fits(DocumentPackage::MAX_DOCUMENTS, 0, 1));
        static::assertFalse(DocumentPackage::fits(1, DocumentPackage::MAX_BYTES - 10, 11));
        static::assertTrue(DocumentPackage::fits(1, DocumentPackage::MAX_BYTES - 10, 10));
        static::assertMatchesRegularExpression('/^[0-9A-F]{8}-[0-9A-F]{4}-4[0-9A-F]{3}-[89AB][0-9A-F]{3}-[0-9A-F]{12}$/', DocumentPackage::newGuid());
    }
}
