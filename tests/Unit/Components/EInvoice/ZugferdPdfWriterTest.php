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
use Dompdf\Dompdf;
use Nuevo5\Components\EInvoice\CiiWriter;
use Nuevo5\Components\EInvoice\Invoice;
use Nuevo5\Components\EInvoice\ZugferdPdfWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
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

    public function testInvalidPdfThrows(): void
    {
        $this->expectException(Throwable::class);

        (new ZugferdPdfWriter())->embed('no pdf', (new CiiWriter())->write(SampleInvoices::domestic(Invoice::FORMAT_EN16931)));
    }

    private function pdf(): string
    {
        $dompdf = new Dompdf();
        $dompdf->loadHtml('<html><body><h1>Rechnung 20001</h1><p>Kaffeebecher „Classic“ 2 x 11,90 €</p><div style="page-break-before: always">Seite 2</div></body></html>');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
