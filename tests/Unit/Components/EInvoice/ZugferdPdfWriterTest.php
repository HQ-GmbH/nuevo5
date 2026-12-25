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

namespace Shopware\Tests\Unit\Components\EInvoice;

use Atgp\FacturX\Reader;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\EInvoice\CiiWriter;
use Nuevo5\Components\EInvoice\Invoice;
use Nuevo5\Components\EInvoice\ZugferdPdfWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Shopware\Components\Pdf\HtmlToPdfRenderer;
use Shopware\Tests\Unit\Components\Pdf\PdfOutline;
use Throwable;

/**
 * ZUGFeRD/Factur-X: the XML (profile EN 16931) is embedded into a PDF created by Dompdf, as for the documents of the
 * shop, and can be read back. Conformance to PDF/A-3 is not checked here (to verify with veraPDF).
 */
class ZugferdPdfWriterTest extends TestCase
{
    /**
     * @return iterable<string, array{0: Invoice}>
     */
    public static function en16931Samples(): iterable
    {
        foreach (SampleInvoices::all() as $name => $invoice) {
            if ($invoice->format === Invoice::FORMAT_EN16931) {
                yield $name => [$invoice];
            }
        }
    }

    #[DataProvider('en16931Samples')]
    public function testXmlIsEmbeddedAndCanBeReadBack(Invoice $invoice): void
    {
        $xml = (new CiiWriter())->write($invoice);

        $pdf = (new ZugferdPdfWriter())->embed($this->pdf(), $xml);

        static::assertStringStartsWith('%PDF-1.7', $pdf);
        static::assertStringContainsString(ZugferdPdfWriter::XML_FILENAME, $pdf);
        static::assertStringContainsString('/AFRelationship /Data', $pdf);
        static::assertStringContainsString('/OutputIntents', $pdf);
        static::assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $pdf);
        static::assertStringContainsString('<fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>', $pdf);
        static::assertSame(trim($xml), trim((new Reader())->extractXML($pdf)));
    }

    /**
     * A PDF of the shop keeps its structure for screen readers and is announced as PDF/A-3b and PDF/UA-1.
     */
    #[DataProvider('en16931Samples')]
    public function testStructureOfThePdfStays(Invoice $invoice): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::never())->method('warning');
        $xml = (new CiiWriter())->write($invoice);
        $source = $this->render('<html lang="de"><body><h1>Rechnung 20001</h1><p>2 x 11,90 €</p><pagebreak /><p>Seite 2</p></body></html>', true);

        $pdf = (new ZugferdPdfWriter($logger))->embed($source, $xml);

        static::assertSame((new PdfOutline($source))->structure(), (new PdfOutline($pdf))->structure());
        static::assertSame($xml, (new Reader())->extractXML($pdf));
        foreach (['/AFRelationship /Data', '/OutputIntents', '/Lang (de)', '<pdfaid:part>3</pdfaid:part>', '<pdfuaid:part>1</pdfuaid:part>', '<fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>'] as $entry) {
            static::assertStringContainsString($entry, $pdf);
        }
    }

    public function testPdfWithoutStructureTakesTheOtherWayAndIsLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('warning');

        $pdf = (new ZugferdPdfWriter($logger))->embed($this->pdf(), (new CiiWriter())->write(SampleInvoices::domestic(Invoice::FORMAT_EN16931)));

        static::assertStringNotContainsString('/StructTreeRoot', $pdf);
        static::assertStringContainsString(ZugferdPdfWriter::XML_FILENAME, $pdf);
    }

    public function testInvalidPdfThrows(): void
    {
        $this->expectException(Throwable::class);

        (new ZugferdPdfWriter())->embed('no pdf', (new CiiWriter())->write(SampleInvoices::domestic(Invoice::FORMAT_EN16931)));
    }

    /**
     * PDF without structure, as from other sources
     */
    private function pdf(): string
    {
        return $this->render('<html><body><h1>Rechnung 20001</h1><p>Kaffeebecher „Classic“ 2 x 11,90 €</p><div style="page-break-before: always">Seite 2</div></body></html>', false);
    }

    private function render(string $html, bool $accessible): string
    {
        $directory = sys_get_temp_dir() . '/nuevo5-pdf-test-' . getmypid() . '/zugferd';

        return (new HtmlToPdfRenderer(['accessible' => $accessible, 'tempDir' => $directory, 'fontCache' => $directory], \dirname(__DIR__, 4), static::createStub(Connection::class)))->render($html);
    }
}
