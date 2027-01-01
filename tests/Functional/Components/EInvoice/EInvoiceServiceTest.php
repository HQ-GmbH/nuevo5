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
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use League\Flysystem\FilesystemOperator;
use Nuevo5\Components\Document\DocumentCorrections;
use Nuevo5\Components\Document\InvoiceBalances;
use Nuevo5\Components\EInvoice\CiiWriter;
use Nuevo5\Components\EInvoice\EInvoiceResult;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Nuevo5\Components\EInvoice\EInvoiceSettingsReader;
use Nuevo5\Components\EInvoice\Invoice;
use Nuevo5\Components\EInvoice\PaymentMeans;
use Nuevo5\Components\EInvoice\PaymentMeansResolver;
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
     * Fictitious test data with correct check digits (no real account or creditor)
     */
    private const DEBTOR_IBAN = 'DE02120300000000202051';

    private const CREDITOR_ID = 'DE98ZZZ09999999999';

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

    public function testPartOfAnInvoiceNamesItsInvoice(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');
        // Two of the article, so that something is left after the first part
        $detail = $this->connection()->fetchAssociative('SELECT id, price FROM s_order_details WHERE orderID = ? AND modus = 0 AND quantity = 1 ORDER BY price DESC, id LIMIT 1', [self::ORDER_ID]);
        static::assertIsArray($detail);
        $this->connection()->executeStatement('UPDATE s_order_details SET quantity = 2 WHERE id = ?', [$detail['id']]);
        $this->connection()->executeStatement('UPDATE s_order SET invoice_amount = invoice_amount + ? WHERE id = ?', [$detail['price'], self::ORDER_ID]);
        $first = $this->service()->findByHash($this->createInvoice());
        $second = $this->service()->findByHash($this->createInvoice());
        static::assertNotNull($first);
        static::assertNotNull($second);
        static::assertNotSame($first['number'], $second['number']);

        $balances = $this->getContainer()->get(InvoiceBalances::class);
        foreach ([3 => false, 4 => true] as $type => $everything) {
            $balance = $balances->invoice(self::ORDER_ID, $first['number']);
            static::assertNotNull($balance?->content);
            $quantities = [];
            foreach ($balance->content->positions as $position) {
                if ($position->isProduct() && $position->grossCents > 0) {
                    $quantities = [$position->position => 1];
                    break;
                }
            }
            $hash = $this->createDocument($type, [DocumentCorrections::SELECTION => [
                'invoiceId' => $balance->invoiceId, 'state' => $balance->state(), 'everything' => $everything, 'quantities' => $quantities, 'amounts' => [],
            ]]);
            $eInvoice = $this->service()->findByHash($hash);
            static::assertNotNull($eInvoice);
            static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
            static::assertNotNull($eInvoice['file']);
            $xml = $this->privateFiles()->read($eInvoice['file']);
            $xpath = $this->xpath($xml);
            static::assertSame($first['number'], $xpath->evaluate('string(//ram:InvoiceReferencedDocument/ram:IssuerAssignedID)'), 'not the newest invoice');
            $amount = (float) $this->connection()->fetchOne('SELECT ABS(amount) FROM s_order_documents WHERE hash = ?', [$hash]);
            static::assertSame($amount, (float) $xpath->evaluate('string(//ram:DuePayableAmount)'));
            $this->exportSample('order-' . self::ORDER_ID . '-part-' . $type . '.xml', $xml);
        }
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

    public function testCancellationHasItsOwnNumberWhileDisabled(): void
    {
        $this->prepareOrder('Muster GmbH');
        $invoice = $this->createInvoice();
        $number = (string) $this->connection()->fetchOne('SELECT docID FROM s_order_documents WHERE hash = ?', [$invoice]);

        $hash = $this->createDocument(4, ['bid' => $number]);

        $own = (string) $this->connection()->fetchOne('SELECT docID FROM s_order_documents WHERE hash = ?', [$hash]);
        static::assertSame((string) $this->connection()->fetchOne("SELECT number FROM s_order_number WHERE name = 'doc_3'"), $own);
        static::assertNotSame($number, $own);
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

    public function testInvoicePaymentIsSepaCreditTransferWithPaymentMethodName(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');
        $this->setPayment('invoice');

        $xpath = $this->xpath($this->createdXml($this->createInvoice()));

        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, $xpath->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode)'));
        static::assertSame('Rechnung', $xpath->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:Information)'));
        static::assertSame('DE89370400440532013000', $xpath->evaluate('string(//ram:PayeePartyCreditorFinancialAccount/ram:IBANID)'));
    }

    public function testSepaDirectDebitWithMandateCreditorAndDebitedAccount(): void
    {
        $this->configure(['nuevo5EInvoiceCreditorId' => self::CREDITOR_ID]);
        $this->prepareOrder('Muster GmbH');
        $this->setPayment('sepa', self::DEBTOR_IBAN);

        $xml = $this->createdXml($this->createInvoice());
        $xpath = $this->xpath($xml);

        static::assertSame(PaymentMeans::SEPA_DIRECT_DEBIT, $xpath->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode)'));
        $orderNumber = (string) $this->connection()->fetchOne('SELECT ordernumber FROM s_order WHERE id = ?', [self::ORDER_ID]);
        static::assertSame($orderNumber, $xpath->evaluate('string(//ram:SpecifiedTradePaymentTerms/ram:DirectDebitMandateID)'), 'mandate reference = order number, as in the SEPA mandate of the core');
        static::assertSame(self::CREDITOR_ID, $xpath->evaluate('string(//ram:ApplicableHeaderTradeSettlement/ram:CreditorReferenceID)'));
        static::assertSame(self::DEBTOR_IBAN, $xpath->evaluate('string(//ram:PayerPartyDebtorFinancialAccount/ram:IBANID)'));
        static::assertSame(0.0, $xpath->evaluate('count(//ram:PayeePartyCreditorFinancialAccount)'));

        $this->exportSample('order-' . self::ORDER_ID . '-direct-debit.xml', $xml);
    }

    public function testSepaDirectDebitInTheZugferdPdf(): void
    {
        // Creditor identifier from the SEPA configuration of the core, IBAN with spaces from the payment data of the customer
        $this->configure(['nuevo5EInvoiceZugferdPdf' => true, 'sepaSellerId' => self::CREDITOR_ID]);
        $this->prepareOrder('Muster GmbH');
        $this->setPayment('sepa', '', 'DE02 1203 0000 0000 2020 51');

        $hash = $this->createInvoice();
        $eInvoice = $this->service()->findByHash($hash);
        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceService::PDF_ZUGFERD, $eInvoice['pdf'], implode(' ', $eInvoice['messages']));
        $xml = $this->createdXml($hash);
        $xpath = $this->xpath($xml);

        static::assertSame(Invoice::FORMAT_EN16931, $eInvoice['format']);
        static::assertSame(self::CREDITOR_ID, $xpath->evaluate('string(//ram:CreditorReferenceID)'));
        static::assertSame(self::DEBTOR_IBAN, $xpath->evaluate('string(//ram:PayerPartyDebtorFinancialAccount/ram:IBANID)'));

        $this->exportSample('order-' . self::ORDER_ID . '-zugferd-direct-debit.xml', $xml);
        $this->exportSample('order-' . self::ORDER_ID . '-zugferd-direct-debit.pdf', $this->privateFiles()->read(EInvoiceService::pdfPath($hash)));
    }

    public function testSepaDirectDebitWithoutIbanIsReportedWithoutPersonalData(): void
    {
        $this->configure(['nuevo5EInvoiceCreditorId' => '']);
        $this->prepareOrder('Muster GmbH');
        $this->setPayment('sepa');

        $eInvoice = $this->service()->findByHash($this->createInvoice());

        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_FAILED, $eInvoice['status']);
        $messages = implode("\n", $eInvoice['messages']);
        static::assertStringContainsString('BT-90', $messages);
        static::assertStringContainsString('BT-91', $messages);
    }

    public function testCancellationOfADirectDebitIsACreditTransfer(): void
    {
        $this->configure(['nuevo5EInvoiceCreditorId' => self::CREDITOR_ID]);
        $this->prepareOrder('Muster GmbH');
        $this->setPayment('sepa', self::DEBTOR_IBAN);
        $invoice = $this->service()->findByHash($this->createInvoice());
        static::assertNotNull($invoice);

        $xml = $this->createdXml($this->createDocument(4, ['bid' => $invoice['number']]));
        $xpath = $this->xpath($xml);

        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, $xpath->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode)'));
        static::assertStringNotContainsString(self::DEBTOR_IBAN, $xml);
    }

    /**
     * Empty free text field (e.g. after the demo data emptied s_core_paymentmeans_attributes): default of the payment
     * method; a value in the field wins
     */
    public function testEmptyFreeTextFieldMeansTheDefaultOfThePaymentMethod(): void
    {
        $this->configure(['nuevo5EInvoiceCreditorId' => self::CREDITOR_ID]);
        $this->prepareOrder('Muster GmbH');
        $this->setPayment('sepa', self::DEBTOR_IBAN);
        $paymentId = (int) $this->connection()->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'sepa'");
        $this->connection()->executeStatement('DELETE FROM s_core_paymentmeans_attributes WHERE paymentmeanID = ?', [$paymentId]);

        $xml = $this->createdXml($this->createInvoice());
        static::assertSame(PaymentMeans::SEPA_DIRECT_DEBIT, $this->xpath($xml)->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode)'));

        $this->connection()->insert('s_core_paymentmeans_attributes', ['paymentmeanID' => $paymentId, PaymentMeansResolver::ATTRIBUTE => '']);
        $xml = $this->createdXml($this->createInvoice());
        static::assertSame(PaymentMeans::SEPA_DIRECT_DEBIT, $this->xpath($xml)->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode)'));

        $this->connection()->update('s_core_paymentmeans_attributes', [PaymentMeansResolver::ATTRIBUTE => PaymentMeans::SEPA_CREDIT_TRANSFER], ['paymentmeanID' => $paymentId]);
        $xml = $this->createdXml($this->createInvoice());
        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, $this->xpath($xml)->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode)'));
        static::assertStringNotContainsString(self::DEBTOR_IBAN, $xml);
    }

    public function testCashOnDelivery(): void
    {
        $this->configure();
        $this->prepareOrder('Muster GmbH');
        $this->setPayment('cash');

        $xml = $this->createdXml($this->createInvoice());

        static::assertSame(PaymentMeans::IN_CASH, $this->xpath($xml)->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode)'));
        $this->exportSample('order-' . self::ORDER_ID . '-cash.xml', $xml);
    }

    public function testPaymentMethodOfAPluginByFreeTextFieldAndEvent(): void
    {
        $this->connection()->insert('s_core_paymentmeans', [
            'name' => 'nuevo5_test_online',
            'description' => 'Online-Zahlungsdienst',
            'template' => '',
            'class' => '',
            '`table`' => '',
            'hide' => 0,
            'additionaldescription' => '',
            'surchargestring' => '',
            'position' => 99,
            'active' => 1,
            'esdactive' => 0,
            'embediframe' => '',
            'hideprospect' => 0,
        ]);
        // As a plugin would do at its installation: code in the free text field of its payment method
        $this->connection()->insert('s_core_paymentmeans_attributes', [
            'paymentmeanID' => (int) $this->connection()->lastInsertId(),
            PaymentMeansResolver::ATTRIBUTE => PaymentMeans::ONLINE_PAYMENT_SERVICE,
        ]);
        $this->configure();
        $this->prepareOrder('Muster GmbH');
        $this->setPayment('nuevo5_test_online');

        $xml = $this->createdXml($this->createInvoice());
        static::assertSame(PaymentMeans::ONLINE_PAYMENT_SERVICE, $this->xpath($xml)->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode)'));
        static::assertSame('Online-Zahlungsdienst', $this->xpath($xml)->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:Information)'));
        $this->exportSample('order-' . self::ORDER_ID . '-online-payment.xml', $xml);

        $calls = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$calls): array {
            $data = $args->getReturn();
            static::assertIsArray($data);
            $calls[] = ['payment' => $args->get('payment'), 'creditNote' => $args->get('creditNote')];
            $data['code'] = PaymentMeans::MUTUALLY_DEFINED;
            $data['text'] = 'Zahlung über Plugin';

            return $data;
        };
        $events = $this->getContainer()->get('events');
        static::assertInstanceOf(Enlight_Event_EventManager::class, $events);
        $events->addListener(PaymentMeansResolver::EVENT, $listener);
        try {
            $xml = $this->createdXml($this->createInvoice());
        } finally {
            foreach ($events->getListeners(PaymentMeansResolver::EVENT) as $handler) {
                if ($handler->getListener() === $listener) {
                    $events->removeListener($handler);
                }
            }
        }

        static::assertCount(1, $calls);
        static::assertIsArray($calls[0]['payment']);
        static::assertSame('nuevo5_test_online', $calls[0]['payment']['name']);
        static::assertSame(PaymentMeans::ONLINE_PAYMENT_SERVICE, $calls[0]['payment']['e_invoice_payment_means']);
        static::assertFalse($calls[0]['creditNote']);
        $xpath = $this->xpath($xml);
        static::assertSame(PaymentMeans::MUTUALLY_DEFINED, $xpath->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode)'));
        static::assertSame('Zahlung über Plugin', $xpath->evaluate('string(//ram:SpecifiedTradeSettlementPaymentMeans/ram:Information)'));
        $this->exportSample('order-' . self::ORDER_ID . '-mutually-defined.xml', $xml);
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
            'nuevo5EInvoiceCreditorId' => '',
            'sepaSellerId' => '',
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

    /**
     * Sets the payment method of the order and, for direct debits, the payment data as the core plugin PaymentMethods
     * stores them: IBAN of the order (s_core_payment_instance) and/or of the customer (s_core_payment_data).
     */
    private function setPayment(string $name, string $orderIban = '', string $customerIban = ''): void
    {
        $paymentId = (int) $this->connection()->fetchOne('SELECT id FROM s_core_paymentmeans WHERE name = ?', [$name]);
        static::assertGreaterThan(0, $paymentId, $name);
        $customerId = (int) $this->connection()->fetchOne('SELECT userID FROM s_order WHERE id = ?', [self::ORDER_ID]);
        $this->connection()->executeStatement('UPDATE s_order SET paymentID = ? WHERE id = ?', [$paymentId, self::ORDER_ID]);
        $this->connection()->executeStatement('DELETE FROM s_core_payment_instance WHERE order_id = ?', [self::ORDER_ID]);
        $this->connection()->executeStatement('DELETE FROM s_core_payment_data WHERE user_id = ? AND payment_mean_id = ?', [$customerId, $paymentId]);
        if ($orderIban !== '') {
            $this->connection()->insert('s_core_payment_instance', [
                'payment_mean_id' => $paymentId,
                'order_id' => self::ORDER_ID,
                'user_id' => $customerId,
                'iban' => $orderIban,
                'created_at' => '2027-01-10',
            ]);
        }
        if ($customerIban !== '') {
            $this->connection()->insert('s_core_payment_data', [
                'payment_mean_id' => $paymentId,
                'user_id' => $customerId,
                'iban' => $customerIban,
                'created_at' => '2027-01-10',
            ]);
        }
    }

    /**
     * XML of a created e-invoice; fails with the messages otherwise
     */
    private function createdXml(string $hash): string
    {
        $eInvoice = $this->service()->findByHash($hash);
        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
        static::assertNotNull($eInvoice['file']);

        return $this->privateFiles()->read($eInvoice['file']);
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
