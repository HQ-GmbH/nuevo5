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

namespace Shopware\Tests\Functional\Components\EInvoice;

use Atgp\FacturX\Reader;
use Doctrine\DBAL\Connection;
use DOMDocument;
use DOMXPath;
use League\Flysystem\FilesystemOperator;
use Nuevo5\Components\EInvoice\CiiWriter;
use Nuevo5\Components\EInvoice\EInvoiceResult;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Nuevo5\Components\EInvoice\EInvoiceSettingsReader;
use Nuevo5\Components\EInvoice\Invoice;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Document;

/**
 * E-invoice for an order of the demo data, created together with the PDF of the invoice, credit note or cancellation
 * invoice; as separate XML or embedded into the PDF (ZUGFeRD).
 *
 * If the environment variable NUEVO5_E_INVOICE_SAMPLES names a directory, the created XML is copied there; the CI
 * validates it with the KoSIT validator (.github/scripts/check-e-invoices.sh). ZUGFeRD PDFs are copied there as well
 * and checked with veraPDF for PDF/A conformance (.github/scripts/check-pdfa.sh).
 */
class EInvoiceServiceTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const ORDER_ID = 15;

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function tearDown(): void
    {
        $filesystem = $this->getContainer()->get('shopware.filesystem.private');
        static::assertInstanceOf(FilesystemOperator::class, $filesystem);
        foreach ($this->files as $file) {
            if ($filesystem->fileExists($file)) {
                $filesystem->delete($file);
            }
        }
        parent::tearDown();
    }

    public function testNothingHappensWhileDisabled(): void
    {
        $this->prepareOrder('Muster GmbH');

        $hash = $this->createInvoice();

        static::assertNull($this->service()->findByHash($hash));
        static::assertFalse($this->privateFiles()->fileExists(EInvoiceService::path($hash)));
    }

    public function testConsumersGetNoEInvoiceByDefault(): void
    {
        $this->configure();
        $this->prepareOrder('');

        static::assertNull($this->service()->findByHash($this->createInvoice()));
    }

    public function testEInvoiceIsCreatedWithTheInvoice(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');

        $hash = $this->createInvoice();
        $eInvoice = $this->service()->findByHash($hash);

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
        static::assertSame(Invoice::FORMAT_XRECHNUNG, $eInvoice['format']);
        static::assertSame(self::ORDER_ID, $eInvoice['orderId']);
        static::assertNotNull($eInvoice['file']);

        $xml = $this->privateFiles()->read($eInvoice['file']);
        $xpath = $this->xpath($xml);
        static::assertSame($eInvoice['number'], $xpath->evaluate('string(//rsm:ExchangedDocument/ram:ID)'));
        static::assertSame('Muster GmbH', $xpath->evaluate('string(//ram:BuyerTradeParty/ram:Name)'));
        static::assertSame('DE123456789', $xpath->evaluate('string(//ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID)'));

        $amount = (float) $this->connection()->fetchOne('SELECT invoice_amount FROM s_order WHERE id = ?', [self::ORDER_ID]);
        static::assertSame(sprintf('%.2F', $amount), $xpath->evaluate('string(//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount)'));

        $this->exportSample('order-' . self::ORDER_ID . '-xrechnung.xml', $xml);
    }

    public function testLeitwegIdOfTheCustomerIsTheBuyerReference(): void
    {
        $this->configure(['nuevo5EInvoiceFormat' => Invoice::FORMAT_EN16931]);
        $this->prepareOrder('');
        $customerId = (int) $this->connection()->fetchOne('SELECT userID FROM s_order WHERE id = ?', [self::ORDER_ID]);
        $this->connection()->executeStatement(
            'INSERT INTO s_user_attributes (userID, nuevo5_buyer_reference) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE nuevo5_buyer_reference = VALUES(nuevo5_buyer_reference)',
            [$customerId, '04011000-12345-34']
        );

        $eInvoice = $this->service()->findByHash($this->createInvoice());

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
        static::assertSame(Invoice::FORMAT_XRECHNUNG, $eInvoice['format']);
        static::assertNotNull($eInvoice['file']);
        $xml = $this->privateFiles()->read($eInvoice['file']);
        static::assertSame('04011000-12345-34', $this->xpath($xml)->evaluate('string(//ram:BuyerReference)'));

        $this->exportSample('order-' . self::ORDER_ID . '-leitweg-id.xml', $xml);
    }

    public function testZugferdPdfContainsTheXml(): void
    {
        $this->configure(['nuevo5EInvoiceZugferdPdf' => true]);
        $this->prepareOrder('Muster GmbH');

        $hash = $this->createInvoice();
        $eInvoice = $this->service()->findByHash($hash);

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
        static::assertSame(EInvoiceService::PDF_ZUGFERD, $eInvoice['pdf'], implode(' ', $eInvoice['messages']));
        static::assertSame(Invoice::FORMAT_EN16931, $eInvoice['format'], 'the ZUGFeRD PDF uses the profile EN 16931');
        static::assertNotNull($eInvoice['file']);

        $xml = $this->privateFiles()->read($eInvoice['file']);
        $pdf = $this->privateFiles()->read(EInvoiceService::pdfPath($hash));
        static::assertSame(trim($xml), trim((new Reader())->extractXML($pdf)));
        static::assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $pdf);

        $this->exportSample('order-' . self::ORDER_ID . '-zugferd-en16931.xml', $xml);
        $this->exportSample('order-' . self::ORDER_ID . '-zugferd-invoice.pdf', $pdf);
    }

    public function testZugferdPdfOfACancellationInvoice(): void
    {
        $this->configure(['nuevo5EInvoiceZugferdPdf' => true]);
        $this->prepareOrder('Muster GmbH');
        $invoice = $this->service()->findByHash($this->createInvoice());
        static::assertNotNull($invoice);

        $hash = $this->createDocument(4, ['bid' => $invoice['number']]);
        $eInvoice = $this->service()->findByHash($hash);

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
        static::assertSame(EInvoiceService::PDF_ZUGFERD, $eInvoice['pdf'], implode(' ', $eInvoice['messages']));
        $pdf = $this->privateFiles()->read(EInvoiceService::pdfPath($hash));
        static::assertStringContainsString('factur-x.xml', $pdf);

        $this->exportSample('order-' . self::ORDER_ID . '-zugferd-cancellation.pdf', $pdf);
    }

    public function testWithoutZugferdThePdfStaysAsItIs(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');

        $hash = $this->createInvoice();
        $eInvoice = $this->service()->findByHash($hash);

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceService::PDF_PLAIN, $eInvoice['pdf']);
        static::assertStringNotContainsString('factur-x.xml', $this->privateFiles()->read(EInvoiceService::pdfPath($hash)));
    }

    public function testCancellationInvoiceIsCreditNoteWithOwnNumberAndReference(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');
        $invoice = $this->service()->findByHash($this->createInvoice());
        static::assertNotNull($invoice);

        $hash = $this->createDocument(4, ['bid' => $invoice['number']]);
        $eInvoice = $this->service()->findByHash($hash);

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
        static::assertNotSame($invoice['number'], $eInvoice['number'], 'cancellation invoices get a number of their own');
        static::assertNotNull($eInvoice['file']);
        $xml = $this->privateFiles()->read($eInvoice['file']);
        $xpath = $this->xpath($xml);
        static::assertSame(Invoice::TYPE_CREDIT_NOTE, $xpath->evaluate('string(//rsm:ExchangedDocument/ram:TypeCode)'));
        static::assertSame($eInvoice['number'], $xpath->evaluate('string(//rsm:ExchangedDocument/ram:ID)'));
        static::assertSame($invoice['number'], $xpath->evaluate('string(//ram:InvoiceReferencedDocument/ram:IssuerAssignedID)'));

        $this->exportSample('order-' . self::ORDER_ID . '-cancellation.xml', $xml);
    }

    public function testCancellationWithoutInvoiceIsReported(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');
        $this->connection()->executeStatement('DELETE FROM s_order_documents WHERE orderID = ?', [self::ORDER_ID]);

        $eInvoice = $this->service()->findByHash($this->createDocument(4, ['bid' => '']));

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_FAILED, $eInvoice['status']);
        static::assertStringContainsString('BT-25', implode(' ', $eInvoice['messages']));
    }

    public function testCancellationKeepsTheInvoiceNumberWhileDisabled(): void
    {
        $this->prepareOrder('Muster GmbH');

        $hash = $this->createDocument(4, ['bid' => '20001']);

        static::assertSame('20001', (string) $this->connection()->fetchOne('SELECT docID FROM s_order_documents WHERE hash = ?', [$hash]));
        static::assertNull($this->service()->findByHash($hash));
    }

    public function testForeignCurrencyHasTaxTotalInEuro(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');
        $this->connection()->executeStatement("UPDATE s_order SET currency = 'USD', currencyFactor = 1.0825 WHERE id = ?", [self::ORDER_ID]);

        $eInvoice = $this->service()->findByHash($this->createInvoice());

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
        static::assertNotNull($eInvoice['file']);
        $xml = $this->privateFiles()->read($eInvoice['file']);
        $xpath = $this->xpath($xml);
        static::assertSame('USD', $xpath->evaluate('string(//ram:InvoiceCurrencyCode)'));
        static::assertSame('EUR', $xpath->evaluate('string(//ram:TaxCurrencyCode)'));
        $tax = (float) $xpath->evaluate('string(//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxTotalAmount[@currencyID="USD"])');
        $taxEur = (float) $xpath->evaluate('string(//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxTotalAmount[@currencyID="EUR"])');
        static::assertEqualsWithDelta($tax / 1.0825, $taxEur, 0.006);

        $this->exportSample('order-' . self::ORDER_ID . '-foreign-currency.xml', $xml);
    }

    public function testPaidOrderHasPrepaidAmount(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');
        $this->connection()->executeStatement('UPDATE s_order SET cleared = 12 WHERE id = ?', [self::ORDER_ID]);

        $eInvoice = $this->service()->findByHash($this->createInvoice());

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
        static::assertNotNull($eInvoice['file']);
        $xml = $this->privateFiles()->read($eInvoice['file']);
        $xpath = $this->xpath($xml);
        static::assertSame('0.00', $xpath->evaluate('string(//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount)'));
        static::assertSame(
            $xpath->evaluate('string(//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:GrandTotalAmount)'),
            $xpath->evaluate('string(//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TotalPrepaidAmount)')
        );

        $this->exportSample('order-' . self::ORDER_ID . '-paid.xml', $xml);
    }

    public function testReverseChargeNoticeOnThePdf(): void
    {
        $this->prepareOrder('Muster GmbH');
        $taxId = (int) $this->connection()->fetchOne(
            'SELECT COALESCE(NULLIF(d.taxID, 0), a.taxID) FROM s_order_details d LEFT JOIN s_articles a ON a.id = d.articleID
             WHERE d.orderID = ? AND d.modus = 0 AND d.quantity > 0 ORDER BY d.id LIMIT 1',
            [self::ORDER_ID]
        );
        static::assertGreaterThan(0, $taxId);

        // Settings for reverse charge, but the e-invoice is disabled: no notice
        $this->configure(['nuevo5EInvoiceActive' => false, 'nuevo5EInvoiceReverseChargeTaxIds' => [$taxId]]);
        static::assertStringNotContainsString('Steuerschuldnerschaft des Leistungsempfängers', $this->previewHtml());

        // Enabled without reverse charge settings: no notice
        $this->configure();
        static::assertStringNotContainsString('Steuerschuldnerschaft des Leistungsempfängers', $this->previewHtml());

        $this->configure(['nuevo5EInvoiceReverseChargeTaxIds' => [$taxId]]);
        static::assertStringContainsString('Steuerschuldnerschaft des Leistungsempfängers', $this->previewHtml());
    }

    public function testMissingSettingsAreReported(): void
    {
        $this->configure(['nuevo5EInvoiceIban' => '', 'nuevo5EInvoiceContactPhone' => '']);
        $this->prepareOrder('Muster GmbH');

        $hash = $this->createInvoice();
        $eInvoice = $this->service()->findByHash($hash);

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_FAILED, $eInvoice['status']);
        static::assertNull($eInvoice['file']);
        $messages = implode("\n", $eInvoice['messages']);
        static::assertStringContainsString('IBAN', $messages);
        static::assertStringContainsString('BR-DE-6', $messages);
        static::assertFalse($this->privateFiles()->fileExists(EInvoiceService::path($hash)));
    }

    public function testDeleteRemovesTheEInvoice(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');
        $hash = $this->createInvoice();
        $eInvoice = $this->service()->findByHash($hash);
        static::assertNotNull($eInvoice);

        $this->service()->deleteForDocument($eInvoice['documentId'], $hash);

        static::assertNull($this->service()->findByHash($hash));
        static::assertFalse($this->privateFiles()->fileExists(EInvoiceService::path($hash)));
    }

    public function testSettingsOfTheShop(): void
    {
        $this->configure(['nuevo5EInvoicePaymentDays' => 30]);

        $settings = (new EInvoiceSettingsReader($this->connection()))->forShop(1);

        static::assertTrue($settings->active);
        static::assertSame(30, $settings->paymentDays);
        static::assertSame('Beispiel Handel GmbH', $settings->sellerName);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function configure(array $overrides = []): void
    {
        $values = $overrides + [
            'nuevo5EInvoiceActive' => true,
            'nuevo5EInvoiceFormat' => Invoice::FORMAT_XRECHNUNG,
            'nuevo5EInvoiceSellerName' => 'Beispiel Handel GmbH',
            'nuevo5EInvoiceSellerStreet' => 'Musterstraße 1',
            'nuevo5EInvoiceSellerPostcode' => '10115',
            'nuevo5EInvoiceSellerCity' => 'Berlin',
            'nuevo5EInvoiceSellerCountry' => 'DE',
            'nuevo5EInvoiceSellerVatId' => 'DE123456789',
            'nuevo5EInvoiceSellerEmail' => 'rechnung@example.com',
            'nuevo5EInvoiceContactName' => 'Buchhaltung',
            'nuevo5EInvoiceContactPhone' => '+49 30 1234567',
            'nuevo5EInvoiceContactEmail' => 'buchhaltung@example.com',
            'nuevo5EInvoiceIban' => 'DE89370400440532013000',
            'nuevo5EInvoicePaymentDays' => 14,
            'nuevo5EInvoiceZugferdPdf' => false,
            'nuevo5EInvoiceReverseChargeTaxIds' => [],
            'nuevo5EInvoiceReverseChargeTaxFree' => 'off',
        ];
        foreach ($values as $name => $value) {
            $elementId = $this->connection()->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [$name]);
            static::assertNotFalse($elementId, $name);
            $elementId = (int) $elementId;
            $this->connection()->executeStatement('DELETE FROM s_core_config_values WHERE element_id = ? AND shop_id = 1', [$elementId]);
            $this->connection()->insert('s_core_config_values', ['element_id' => $elementId, 'shop_id' => 1, 'value' => serialize($value)]);
        }
    }

    private function prepareOrder(string $company): void
    {
        $this->connection()->executeStatement(
            "UPDATE s_order_billingaddress SET company = ?, ustid = ?, zipcode = '50667', city = 'Köln' WHERE orderID = ?",
            [$company, $company === '' ? '' : 'DE987654321', self::ORDER_ID]
        );
        $this->connection()->executeStatement(
            "UPDATE s_order SET language = 1, subshopID = 1, taxfree = 0, currency = 'EUR', currencyFactor = 1, cleared = 17 WHERE id = ?",
            [self::ORDER_ID]
        );
    }

    private function createInvoice(): string
    {
        return $this->createDocument(1);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createDocument(int $type, array $config = []): string
    {
        $document = Shopware_Components_Document::initDocument(self::ORDER_ID, $type, $config + [
            'netto' => false,
            'bid' => '',
            'date' => '15.01.2027',
            'delivery_date' => '14.01.2027',
            'shippingCostsAsPosition' => true,
            '_renderer' => 'pdf',
            '_preview' => false,
            '_allowMultipleDocuments' => true,
        ]);
        $document->render();
        $hash = (string) $document->_documentHash;
        $this->files[] = sprintf('documents/%s.pdf', $hash);
        $this->files[] = EInvoiceService::path($hash);

        return $hash;
    }

    /**
     * HTML of an invoice preview (not saved), as it goes into the PDF
     */
    private function previewHtml(int $type = 1): string
    {
        $document = Shopware_Components_Document::initDocument(self::ORDER_ID, $type, [
            'netto' => false,
            'bid' => '',
            'date' => '15.01.2027',
            'delivery_date' => '14.01.2027',
            'shippingCostsAsPosition' => true,
            '_renderer' => 'html',
            '_preview' => true,
        ]);

        return $document->renderHtml();
    }

    private function exportSample(string $name, string $xml): void
    {
        $directory = getenv('NUEVO5_E_INVOICE_SAMPLES');
        if (!\is_string($directory) || $directory === '') {
            return;
        }
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        file_put_contents(rtrim($directory, '/') . '/' . $name, $xml);
    }

    private function xpath(string $xml): DOMXPath
    {
        if ($xml === '') {
            static::fail('Empty XML');
        }
        $document = new DOMDocument();
        static::assertTrue($document->loadXML($xml, \LIBXML_NONET));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('rsm', CiiWriter::NS_RSM);
        $xpath->registerNamespace('ram', CiiWriter::NS_RAM);

        return $xpath;
    }

    private function service(): EInvoiceService
    {
        return $this->getContainer()->get(EInvoiceService::class);
    }

    private function privateFiles(): FilesystemOperator
    {
        $filesystem = $this->getContainer()->get('shopware.filesystem.private');
        static::assertInstanceOf(FilesystemOperator::class, $filesystem);

        return $filesystem;
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
