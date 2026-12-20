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

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Nuevo5\Components\EInvoice\CiiWriter;
use Nuevo5\Components\EInvoice\Invoice;
use Nuevo5\Components\EInvoice\PaymentMeans;
use Nuevo5\Components\EInvoice\TaxCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Structure of the CII XML. The complete rules of EN 16931 and XRechnung are checked with the KoSIT validator
 * in the CI (.github/scripts/check-e-invoices.sh) for every sample of SampleInvoices.
 */
class CiiWriterTest extends TestCase
{
    public function testXRechnungHasSpecificationAndBusinessProcess(): void
    {
        $xpath = $this->write(SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG));

        static::assertSame(CiiWriter::SPECIFICATION_XRECHNUNG, $this->text($xpath, '//ram:GuidelineSpecifiedDocumentContextParameter/ram:ID'));
        static::assertSame(CiiWriter::BUSINESS_PROCESS, $this->text($xpath, '//ram:BusinessProcessSpecifiedDocumentContextParameter/ram:ID'));
    }

    public function testEn16931HasNoBusinessProcess(): void
    {
        $xpath = $this->write(SampleInvoices::domestic(Invoice::FORMAT_EN16931));

        static::assertSame(CiiWriter::SPECIFICATION_EN16931, $this->text($xpath, '//ram:GuidelineSpecifiedDocumentContextParameter/ram:ID'));
        static::assertSame(0, $this->countNodes($xpath, '//ram:BusinessProcessSpecifiedDocumentContextParameter'));
    }

    public function testHeaderPartiesAndTotals(): void
    {
        $xpath = $this->write(SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG));

        static::assertSame('20001', $this->text($xpath, '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:ID'));
        static::assertSame('380', $this->text($xpath, '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:TypeCode'));
        static::assertSame('20270115', $this->text($xpath, '//rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString[@format="102"]'));
        static::assertSame('Beispiel Handel GmbH', $this->text($xpath, '//ram:SellerTradeParty/ram:Name'));
        static::assertSame('DE123456789', $this->text($xpath, '//ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]'));
        static::assertSame('30/123/45678', $this->text($xpath, '//ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="FC"]'));
        static::assertSame('rechnung@example.com', $this->text($xpath, '//ram:SellerTradeParty/ram:URIUniversalCommunication/ram:URIID[@schemeID="EM"]'));
        static::assertSame('Kunde & Söhne KG', $this->text($xpath, '//ram:BuyerTradeParty/ram:Name'));
        static::assertSame('20001', $this->text($xpath, '//ram:BuyerReference'));
        static::assertSame('20270114', $this->text($xpath, '//ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime/udt:DateTimeString'));
        static::assertSame('58', $this->text($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'));
        static::assertSame(SampleInvoices::IBAN, $this->text($xpath, '//ram:PayeePartyCreditorFinancialAccount/ram:IBANID'));
        static::assertSame('20270129', $this->text($xpath, '//ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString'));

        $sum = '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:';
        static::assertSame('29.12', $this->text($xpath, $sum . 'LineTotalAmount'));
        static::assertSame('4.20', $this->text($xpath, $sum . 'AllowanceTotalAmount'));
        static::assertSame('24.92', $this->text($xpath, $sum . 'TaxBasisTotalAmount'));
        static::assertSame('4.13', $this->text($xpath, $sum . 'TaxTotalAmount[@currencyID="EUR"]'));
        static::assertSame('29.05', $this->text($xpath, $sum . 'GrandTotalAmount'));
        static::assertSame('29.05', $this->text($xpath, $sum . 'DuePayableAmount'));
        static::assertSame(0, $this->countNodes($xpath, $sum . 'RoundingAmount'));
    }

    public function testLinesBreakdownAndAllowance(): void
    {
        $xpath = $this->write(SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG));

        static::assertSame(3, $this->countNodes($xpath, '//ram:IncludedSupplyChainTradeLineItem'));
        $line = '//ram:IncludedSupplyChainTradeLineItem[1]/';
        static::assertSame('1', $this->text($xpath, $line . 'ram:AssociatedDocumentLineDocument/ram:LineID'));
        static::assertSame('SW10001', $this->text($xpath, $line . 'ram:SpecifiedTradeProduct/ram:SellerAssignedID'));
        static::assertSame('Kaffeebecher „Classic“', $this->text($xpath, $line . 'ram:SpecifiedTradeProduct/ram:Name'));
        static::assertSame('10.00', $this->text($xpath, $line . 'ram:SpecifiedLineTradeAgreement/ram:NetPriceProductTradePrice/ram:ChargeAmount'));
        static::assertSame('2', $this->text($xpath, $line . 'ram:SpecifiedLineTradeDelivery/ram:BilledQuantity[@unitCode="C62"]'));
        static::assertSame('19.00', $this->text($xpath, $line . 'ram:SpecifiedLineTradeSettlement/ram:ApplicableTradeTax/ram:RateApplicablePercent'));
        static::assertSame('20.00', $this->text($xpath, $line . 'ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount'));
        static::assertSame('4.1176', $this->text($xpath, '//ram:IncludedSupplyChainTradeLineItem[3]//ram:ChargeAmount'));

        static::assertSame(2, $this->countNodes($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax'));
        static::assertSame('0.35', $this->text($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax[1]/ram:CalculatedAmount'));
        static::assertSame('5.00', $this->text($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax[1]/ram:BasisAmount'));
        static::assertSame('3.78', $this->text($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax[2]/ram:CalculatedAmount'));
        static::assertSame('19.92', $this->text($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax[2]/ram:BasisAmount'));
        static::assertSame(0, $this->countNodes($xpath, '//ram:ApplicableTradeTax/ram:ExemptionReason'));

        $allowance = '//ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/';
        static::assertSame('false', $this->text($xpath, $allowance . 'ram:ChargeIndicator/udt:Indicator'));
        static::assertSame('4.20', $this->text($xpath, $allowance . 'ram:ActualAmount'));
        static::assertSame('Gutschein NEUKUNDE', $this->text($xpath, $allowance . 'ram:Reason'));
        static::assertSame('S', $this->text($xpath, $allowance . 'ram:CategoryTradeTax/ram:CategoryCode'));
    }

    /**
     * The order of the children must follow the CII schema, otherwise the schema validation fails.
     */
    public function testElementOrderOfTheSettlement(): void
    {
        $xpath = $this->write(SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG));

        static::assertSame(
            ['PaymentReference', 'InvoiceCurrencyCode', 'SpecifiedTradeSettlementPaymentMeans', 'ApplicableTradeTax', 'ApplicableTradeTax',
                'SpecifiedTradeAllowanceCharge', 'SpecifiedTradePaymentTerms', 'SpecifiedTradeSettlementHeaderMonetarySummation'],
            $this->children($xpath, '//ram:ApplicableHeaderTradeSettlement')
        );
        static::assertSame(
            ['CalculatedAmount', 'TypeCode', 'BasisAmount', 'CategoryCode', 'RateApplicablePercent'],
            $this->children($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax[1]')
        );
        static::assertSame(
            ['Name', 'DefinedTradeContact', 'PostalTradeAddress', 'URIUniversalCommunication', 'SpecifiedTaxRegistration', 'SpecifiedTaxRegistration'],
            $this->children($xpath, '//ram:SellerTradeParty')
        );
        static::assertSame(
            ['PostcodeCode', 'LineOne', 'CityName', 'CountryID'],
            $this->children($xpath, '//ram:SellerTradeParty/ram:PostalTradeAddress')
        );
        static::assertSame(
            ['BuyerReference', 'SellerTradeParty', 'BuyerTradeParty', 'SellerOrderReferencedDocument'],
            $this->children($xpath, '//ram:ApplicableHeaderTradeAgreement')
        );
        static::assertSame(
            ['ShipToTradeParty', 'ActualDeliverySupplyChainEvent'],
            $this->children($xpath, '//ram:ApplicableHeaderTradeDelivery')
        );
    }

    public function testDirectDebitHasMandateCreditorAndDebitedAccount(): void
    {
        $invoice = SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG, SampleInvoices::directDebit(), '20011');
        $xml = (new CiiWriter())->write($invoice);
        $xpath = $this->write($invoice);

        static::assertSame('59', $this->text($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'));
        static::assertSame('SEPA-Lastschrift', $this->text($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:Information'));
        static::assertSame(SampleInvoices::CREDITOR_ID, $this->text($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:CreditorReferenceID'));
        static::assertSame(SampleInvoices::DEBTOR_IBAN, $this->text($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:PayerPartyDebtorFinancialAccount/ram:IBANID'));
        static::assertSame('20011', $this->text($xpath, '//ram:SpecifiedTradePaymentTerms/ram:DirectDebitMandateID'));
        static::assertSame(0, $this->countNodes($xpath, '//ram:PayeePartyCreditorFinancialAccount'), 'no credit transfer group (BG-17) with direct debit');
        static::assertStringNotContainsString(SampleInvoices::IBAN, $xml, 'the account of the seller is not part of a direct debit');

        static::assertSame(
            ['CreditorReferenceID', 'PaymentReference', 'InvoiceCurrencyCode', 'SpecifiedTradeSettlementPaymentMeans', 'ApplicableTradeTax', 'ApplicableTradeTax',
                'SpecifiedTradeAllowanceCharge', 'SpecifiedTradePaymentTerms', 'SpecifiedTradeSettlementHeaderMonetarySummation'],
            $this->children($xpath, '//ram:ApplicableHeaderTradeSettlement')
        );
        static::assertSame(['TypeCode', 'Information', 'PayerPartyDebtorFinancialAccount'], $this->children($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans'));
        static::assertSame(['DueDateDateTime', 'DirectDebitMandateID'], $this->children($xpath, '//ram:SpecifiedTradePaymentTerms'));
    }

    public function testMandateReferenceWithoutDueDate(): void
    {
        $sample = SampleInvoices::domestic(Invoice::FORMAT_EN16931);
        $invoice = new Invoice(
            format: Invoice::FORMAT_EN16931,
            typeCode: Invoice::TYPE_INVOICE,
            number: 'R-2',
            issueDate: $sample->issueDate,
            currency: 'EUR',
            seller: $sample->seller,
            buyer: $sample->buyer,
            lines: $sample->lines,
            paymentMeans: SampleInvoices::directDebit(),
        );

        static::assertSame(['DirectDebitMandateID'], $this->children($this->write($invoice), '//ram:SpecifiedTradePaymentTerms'));
    }

    #[DataProvider('otherPaymentMeans')]
    public function testOtherPaymentMeansHaveCodeAndTextButNoAccount(string $code, string $text): void
    {
        $invoice = SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG, new PaymentMeans($code, $text));
        $xpath = $this->write($invoice);

        static::assertSame($code, $this->text($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'));
        static::assertSame($text, $this->text($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:Information'));
        static::assertSame(['TypeCode', 'Information'], $this->children($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans'));
        static::assertSame(0, $this->countNodes($xpath, '//ram:CreditorReferenceID'));
        static::assertSame(0, $this->countNodes($xpath, '//ram:DirectDebitMandateID'));
        static::assertStringNotContainsString(SampleInvoices::IBAN, (new CiiWriter())->write($invoice));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function otherPaymentMeans(): iterable
    {
        yield 'in cash' => [PaymentMeans::IN_CASH, 'Nachnahme'];
        yield 'online payment service' => [PaymentMeans::ONLINE_PAYMENT_SERVICE, 'PayPal'];
        yield 'mutually defined' => [PaymentMeans::MUTUALLY_DEFINED, 'Zahlung nach Vereinbarung'];
    }

    public function testCreditTransferHasTheAccountOfTheSeller(): void
    {
        $xpath = $this->write(SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG, new PaymentMeans(PaymentMeans::CREDIT_TRANSFER, 'Überweisung')));

        static::assertSame('30', $this->text($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'));
        static::assertSame(SampleInvoices::IBAN, $this->text($xpath, '//ram:PayeePartyCreditorFinancialAccount/ram:IBANID'));
        static::assertSame(
            ['TypeCode', 'Information', 'PayeePartyCreditorFinancialAccount', 'PayeeSpecifiedCreditorFinancialInstitution'],
            $this->children($xpath, '//ram:SpecifiedTradeSettlementPaymentMeans')
        );
    }

    public function testWithoutIbanThereIsNoCreditTransferButOtherPaymentMeans(): void
    {
        $sample = SampleInvoices::domestic(Invoice::FORMAT_EN16931);
        $invoice = static fn (PaymentMeans $paymentMeans): Invoice => new Invoice(
            format: Invoice::FORMAT_EN16931,
            typeCode: Invoice::TYPE_INVOICE,
            number: 'R-3',
            issueDate: $sample->issueDate,
            currency: 'EUR',
            seller: $sample->seller,
            buyer: $sample->buyer,
            lines: $sample->lines,
            dueDate: $sample->dueDate,
            paymentMeans: $paymentMeans,
        );

        static::assertSame(0, $this->countNodes($this->write($invoice(new PaymentMeans())), '//ram:SpecifiedTradeSettlementPaymentMeans'), 'BR-61');
        static::assertSame('68', $this->text($this->write($invoice(new PaymentMeans(PaymentMeans::ONLINE_PAYMENT_SERVICE))), '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'));
    }

    public function testTaxFreeInvoiceHasExemptionReasonAndRateZero(): void
    {
        $xpath = $this->write(SampleInvoices::taxFree(TaxCategory::INTRA_COMMUNITY, 'AT', 'ATU12345678'));

        $tax = '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/';
        static::assertSame('K', $this->text($xpath, $tax . 'ram:CategoryCode'));
        static::assertSame('Steuerfreie innergemeinschaftliche Lieferung', $this->text($xpath, $tax . 'ram:ExemptionReason'));
        static::assertSame('0.00', $this->text($xpath, $tax . 'ram:RateApplicablePercent'));
        static::assertSame('0.00', $this->text($xpath, $tax . 'ram:CalculatedAmount'));
        static::assertSame('AT', $this->text($xpath, '//ram:ShipToTradeParty/ram:PostalTradeAddress/ram:CountryID'));
        static::assertSame('ATU12345678', $this->text($xpath, '//ram:BuyerTradeParty/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]'));
    }

    public function testCreditNoteReferencesTheInvoice(): void
    {
        $xpath = $this->write(SampleInvoices::creditNote());

        static::assertSame('381', $this->text($xpath, '//rsm:ExchangedDocument/ram:TypeCode'));
        static::assertSame('20001', $this->text($xpath, '//ram:InvoiceReferencedDocument/ram:IssuerAssignedID'));
        static::assertSame('20270115', $this->text($xpath, '//ram:InvoiceReferencedDocument/ram:FormattedIssueDateTime/qdt:DateTimeString[@format="102"]'));
    }

    public function testCancellationIsCreditNoteWithReferenceToTheInvoice(): void
    {
        $xpath = $this->write(SampleInvoices::cancellation());

        static::assertSame('381', $this->text($xpath, '//rsm:ExchangedDocument/ram:TypeCode'));
        static::assertSame('20001', $this->text($xpath, '//ram:InvoiceReferencedDocument/ram:IssuerAssignedID'));
        static::assertSame('29.05', $this->text($xpath, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount'));
    }

    public function testReverseChargeHasCategoryAeWithExemptionReason(): void
    {
        $xpath = $this->write(SampleInvoices::reverseCharge(Invoice::FORMAT_XRECHNUNG));

        static::assertSame('AE', $this->text($xpath, '//ram:IncludedSupplyChainTradeLineItem[1]//ram:ApplicableTradeTax/ram:CategoryCode'));
        $tax = '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax[ram:CategoryCode="AE"]/';
        static::assertSame('Steuerschuldnerschaft des Leistungsempfängers', $this->text($xpath, $tax . 'ram:ExemptionReason'));
        static::assertSame('0.00', $this->text($xpath, $tax . 'ram:CalculatedAmount'));
        static::assertSame('9000.00', $this->text($xpath, $tax . 'ram:BasisAmount'));
        static::assertSame('0.00', $this->text($xpath, $tax . 'ram:RateApplicablePercent'));
        static::assertSame('3.80', $this->text($xpath, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxTotalAmount[@currencyID="EUR"]'));
    }

    public function testForeignCurrencyHasTaxTotalInEuro(): void
    {
        $xpath = $this->write(SampleInvoices::foreignCurrency(Invoice::FORMAT_XRECHNUNG));

        static::assertSame('USD', $this->text($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:InvoiceCurrencyCode'));
        static::assertSame('EUR', $this->text($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:TaxCurrencyCode'));
        $sum = '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/';
        static::assertSame('19.00', $this->text($xpath, $sum . 'ram:TaxTotalAmount[@currencyID="USD"]'));
        static::assertSame('17.55', $this->text($xpath, $sum . 'ram:TaxTotalAmount[@currencyID="EUR"]'));
        static::assertSame(
            ['PaymentReference', 'TaxCurrencyCode', 'InvoiceCurrencyCode', 'SpecifiedTradeSettlementPaymentMeans', 'ApplicableTradeTax',
                'SpecifiedTradePaymentTerms', 'SpecifiedTradeSettlementHeaderMonetarySummation'],
            $this->children($xpath, '//ram:ApplicableHeaderTradeSettlement')
        );
        static::assertSame(
            ['LineTotalAmount', 'TaxBasisTotalAmount', 'TaxTotalAmount', 'TaxTotalAmount', 'GrandTotalAmount', 'DuePayableAmount'],
            $this->children($xpath, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation')
        );
    }

    public function testEuroInvoiceHasNoTaxCurrency(): void
    {
        $xpath = $this->write(SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG));

        static::assertSame(0, $this->countNodes($xpath, '//ram:TaxCurrencyCode'));
        static::assertSame(1, $this->countNodes($xpath, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxTotalAmount'));
        static::assertSame(0, $this->countNodes($xpath, '//ram:TotalPrepaidAmount'));
    }

    public function testPaidInvoiceHasPrepaidAmountAndNothingDue(): void
    {
        $xpath = $this->write(SampleInvoices::paid());

        $sum = '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/';
        static::assertSame('59.50', $this->text($xpath, $sum . 'ram:GrandTotalAmount'));
        static::assertSame('59.50', $this->text($xpath, $sum . 'ram:TotalPrepaidAmount'));
        static::assertSame('0.00', $this->text($xpath, $sum . 'ram:DuePayableAmount'));
        static::assertSame(
            ['LineTotalAmount', 'TaxBasisTotalAmount', 'TaxTotalAmount', 'GrandTotalAmount', 'TotalPrepaidAmount', 'DuePayableAmount'],
            $this->children($xpath, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation')
        );
    }

    public function testRoundingAmountIsWrittenWhenTheShopTotalDiffers(): void
    {
        $sample = SampleInvoices::publicBuyer();
        $invoice = new Invoice(
            format: $sample->format,
            typeCode: $sample->typeCode,
            number: $sample->number,
            issueDate: $sample->issueDate,
            currency: $sample->currency,
            seller: $sample->seller,
            buyer: $sample->buyer,
            lines: $sample->lines,
            buyerReference: $sample->buyerReference,
            iban: $sample->iban,
            expectedPayableCents: 5001,
        );
        $xpath = $this->write($invoice);

        $sum = '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:';
        static::assertSame('0.01', $this->text($xpath, $sum . 'RoundingAmount'));
        static::assertSame('50.00', $this->text($xpath, $sum . 'GrandTotalAmount'));
        static::assertSame('50.01', $this->text($xpath, $sum . 'DuePayableAmount'));
    }

    /**
     * @return iterable<string, array{0: Invoice}>
     */
    public static function samples(): iterable
    {
        foreach (SampleInvoices::all() as $name => $invoice) {
            yield $name => [$invoice];
        }
    }

    #[DataProvider('samples')]
    public function testEverySampleIsWellFormedUtf8(Invoice $invoice): void
    {
        $xml = (new CiiWriter())->write($invoice);

        static::assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        static::assertTrue(mb_check_encoding($xml, 'UTF-8'));
        if ($xml === '') {
            static::fail('Empty XML');
        }
        $document = new DOMDocument();
        static::assertTrue($document->loadXML($xml, \LIBXML_NONET));
    }

    public function testFormatting(): void
    {
        static::assertSame('0.00', CiiWriter::amount(0));
        static::assertSame('12.05', CiiWriter::amount(1205));
        static::assertSame('-0.01', CiiWriter::amount(-1));
        static::assertSame('19.00', CiiWriter::decimal(19.0));
        static::assertSame('4.1176', CiiWriter::decimal(4.11764706));
        static::assertSame('2', CiiWriter::decimal(2.0, 0));
        static::assertSame('2.5', CiiWriter::decimal(2.5, 0));
    }

    public function testControlCharactersAreRemoved(): void
    {
        $sample = SampleInvoices::publicBuyer();
        $invoice = new Invoice(
            format: $sample->format,
            typeCode: $sample->typeCode,
            number: "R\x0B-1",
            issueDate: $sample->issueDate,
            currency: $sample->currency,
            seller: $sample->seller,
            buyer: $sample->buyer,
            lines: $sample->lines,
        );

        static::assertSame('R-1', $this->text($this->write($invoice), '//rsm:ExchangedDocument/ram:ID'));
    }

    private function write(Invoice $invoice): DOMXPath
    {
        $xml = (new CiiWriter())->write($invoice);
        if ($xml === '') {
            static::fail('Empty XML');
        }
        $document = new DOMDocument();
        static::assertTrue($document->loadXML($xml, \LIBXML_NONET));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('rsm', CiiWriter::NS_RSM);
        $xpath->registerNamespace('ram', CiiWriter::NS_RAM);
        $xpath->registerNamespace('qdt', CiiWriter::NS_QDT);
        $xpath->registerNamespace('udt', CiiWriter::NS_UDT);

        return $xpath;
    }

    private function text(DOMXPath $xpath, string $query): string
    {
        $nodes = $xpath->query($query);
        static::assertNotFalse($nodes);
        static::assertSame(1, $nodes->length, 'Expected exactly one node for ' . $query);

        $node = $nodes->item(0);
        static::assertInstanceOf(DOMNode::class, $node);

        return $node->textContent;
    }

    private function countNodes(DOMXPath $xpath, string $query): int
    {
        $nodes = $xpath->query($query);
        static::assertNotFalse($nodes);

        return $nodes->length;
    }

    /**
     * @return list<string>
     */
    private function children(DOMXPath $xpath, string $query): array
    {
        $nodes = $xpath->query($query);
        static::assertNotFalse($nodes);
        $node = $nodes->item(0);
        static::assertInstanceOf(DOMElement::class, $node);
        $names = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $names[] = (string) $child->localName;
            }
        }

        return $names;
    }
}
