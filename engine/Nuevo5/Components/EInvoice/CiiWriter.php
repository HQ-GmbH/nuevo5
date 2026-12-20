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

namespace Nuevo5\Components\EInvoice;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * Writes an invoice as UN/CEFACT Cross Industry Invoice (CII, D16B) according to EN 16931-3-3.
 *
 * The order of the elements follows the XML schema of CII; optional elements are omitted when empty. The
 * specification identifier (BT-24) selects XRechnung 3.0 or plain EN 16931. Validation against the schematron
 * rules of EN 16931 and XRechnung runs in the CI with the KoSIT validator (.github/scripts/check-e-invoices.sh),
 * not at runtime.
 */
final class CiiWriter
{
    public const NS_RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';
    public const NS_RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';
    public const NS_QDT = 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100';
    public const NS_UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';

    /**
     * BT-24 of XRechnung 3.0 (XRechnung specification 3.0.2, section 11.27)
     */
    public const SPECIFICATION_XRECHNUNG = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';

    /**
     * BT-24 of EN 16931 without CIUS (also used by ZUGFeRD/Factur-X, profile EN 16931)
     */
    public const SPECIFICATION_EN16931 = 'urn:cen.eu:en16931:2017';

    /**
     * BT-23, required by XRechnung 3.0 (PEPPOL-EN16931-R001)
     */
    public const BUSINESS_PROCESS = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

    /**
     * UNTDID 4461: SEPA credit transfer (kept for compatibility, see PaymentMeans)
     */
    public const PAYMENT_MEANS_SEPA_CREDIT_TRANSFER = PaymentMeans::SEPA_CREDIT_TRANSFER;

    private DOMDocument $document;

    public function __construct(private readonly InvoiceCalculator $calculator = new InvoiceCalculator())
    {
        $this->document = new DOMDocument('1.0', 'UTF-8');
    }

    public function write(Invoice $invoice): string
    {
        $this->document = new DOMDocument('1.0', 'UTF-8');
        $this->document->formatOutput = true;
        $totals = $this->calculator->calculate($invoice);

        $root = $this->document->createElementNS(self::NS_RSM, 'rsm:CrossIndustryInvoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ram', self::NS_RAM);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:qdt', self::NS_QDT);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:udt', self::NS_UDT);
        $this->document->appendChild($root);

        $context = $this->rsm($root, 'ExchangedDocumentContext');
        if ($invoice->format === Invoice::FORMAT_XRECHNUNG) {
            $this->ram($this->ram($context, 'BusinessProcessSpecifiedDocumentContextParameter'), 'ID', self::BUSINESS_PROCESS);
        }
        $this->ram(
            $this->ram($context, 'GuidelineSpecifiedDocumentContextParameter'),
            'ID',
            $invoice->format === Invoice::FORMAT_XRECHNUNG ? self::SPECIFICATION_XRECHNUNG : self::SPECIFICATION_EN16931
        );

        $header = $this->rsm($root, 'ExchangedDocument');
        $this->ram($header, 'ID', $invoice->number);
        $this->ram($header, 'TypeCode', $invoice->typeCode);
        $this->dateTime($header, 'IssueDateTime', $invoice->issueDate);
        if ($invoice->note !== '') {
            $this->ram($this->ram($header, 'IncludedNote'), 'Content', $invoice->note);
        }

        $transaction = $this->rsm($root, 'SupplyChainTradeTransaction');
        foreach (array_values($invoice->lines) as $index => $line) {
            $this->line($transaction, $index + 1, $line);
        }

        $agreement = $this->ram($transaction, 'ApplicableHeaderTradeAgreement');
        if ($invoice->buyerReference !== '') {
            $this->ram($agreement, 'BuyerReference', $invoice->buyerReference);
        }
        $this->party($agreement, 'SellerTradeParty', $invoice->seller, true);
        $this->party($agreement, 'BuyerTradeParty', $invoice->buyer, false);
        if ($invoice->orderReference !== '') {
            $this->ram($this->ram($agreement, 'SellerOrderReferencedDocument'), 'IssuerAssignedID', $invoice->orderReference);
        }

        $delivery = $this->ram($transaction, 'ApplicableHeaderTradeDelivery');
        if ($invoice->deliverTo !== null) {
            $this->party($delivery, 'ShipToTradeParty', $invoice->deliverTo, false);
        }
        if ($invoice->deliveryDate !== null) {
            $this->dateTime($this->ram($delivery, 'ActualDeliverySupplyChainEvent'), 'OccurrenceDateTime', $invoice->deliveryDate);
        }

        $this->settlement($transaction, $invoice, $totals);

        $xml = $this->document->saveXML();
        if ($xml === false) {
            throw new RuntimeException('The e-invoice could not be serialised.');
        }

        return $xml;
    }

    public static function amount(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($cents, 100), $cents % 100);
    }

    /**
     * Up to four decimals, at least two (prices, BT-146) or none (quantities, BT-129).
     */
    public static function decimal(float $value, int $minDecimals = 2): string
    {
        $text = rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');
        $decimals = str_contains($text, '.') ? \strlen($text) - strpos($text, '.') - 1 : 0;
        if ($decimals < $minDecimals) {
            $text = sprintf('%.' . $minDecimals . 'F', (float) $text);
        }

        return $text === '-0' || $text === '-0.00' ? ltrim($text, '-') : $text;
    }

    private function line(DOMElement $transaction, int $number, InvoiceLine $line): void
    {
        $item = $this->ram($transaction, 'IncludedSupplyChainTradeLineItem');
        $this->ram($this->ram($item, 'AssociatedDocumentLineDocument'), 'LineID', (string) $number);

        $product = $this->ram($item, 'SpecifiedTradeProduct');
        if ($line->sellerProductId !== '') {
            $this->ram($product, 'SellerAssignedID', $line->sellerProductId);
        }
        $this->ram($product, 'Name', $line->name);

        $this->ram(
            $this->ram($this->ram($item, 'SpecifiedLineTradeAgreement'), 'NetPriceProductTradePrice'),
            'ChargeAmount',
            self::decimal($line->netUnitPrice)
        );

        $quantity = $this->ram($this->ram($item, 'SpecifiedLineTradeDelivery'), 'BilledQuantity', self::decimal($line->quantity, 0));
        $quantity->setAttribute('unitCode', $line->unitCode);

        $settlement = $this->ram($item, 'SpecifiedLineTradeSettlement');
        $tax = $this->ram($settlement, 'ApplicableTradeTax');
        $this->ram($tax, 'TypeCode', 'VAT');
        $this->ram($tax, 'CategoryCode', $line->taxCategory);
        $this->ram($tax, 'RateApplicablePercent', self::decimal($line->taxRate));
        $this->ram(
            $this->ram($settlement, 'SpecifiedTradeSettlementLineMonetarySummation'),
            'LineTotalAmount',
            self::amount($line->netAmountCents)
        );
    }

    private function settlement(DOMElement $transaction, Invoice $invoice, InvoiceTotals $totals): void
    {
        $settlement = $this->ram($transaction, 'ApplicableHeaderTradeSettlement');
        $paymentMeans = $invoice->paymentMeans;
        if ($paymentMeans->isDirectDebit() && $paymentMeans->creditorId !== '') {
            // BT-90
            $this->ram($settlement, 'CreditorReferenceID', $paymentMeans->creditorId);
        }
        if ($invoice->paymentReference !== '') {
            $this->ram($settlement, 'PaymentReference', $invoice->paymentReference);
        }
        if ($invoice->taxCurrency !== '') {
            $this->ram($settlement, 'TaxCurrencyCode', $invoice->taxCurrency);
        }
        $this->ram($settlement, 'InvoiceCurrencyCode', $invoice->currency);

        $this->paymentMeans($settlement, $invoice);

        foreach ($totals->breakdown as $row) {
            $tax = $this->ram($settlement, 'ApplicableTradeTax');
            $this->ram($tax, 'CalculatedAmount', self::amount($row->taxCents));
            $this->ram($tax, 'TypeCode', 'VAT');
            if (TaxCategory::requiresExemptionReason($row->category)) {
                $this->ram($tax, 'ExemptionReason', $invoice->exemptionReasons[$row->category] ?? '');
            }
            $this->ram($tax, 'BasisAmount', self::amount($row->basisCents));
            $this->ram($tax, 'CategoryCode', $row->category);
            $this->ram($tax, 'RateApplicablePercent', self::decimal($row->rate));
        }

        foreach ($invoice->allowances as $allowance) {
            $element = $this->ram($settlement, 'SpecifiedTradeAllowanceCharge');
            $this->udt($this->ram($element, 'ChargeIndicator'), 'Indicator', 'false');
            $this->ram($element, 'ActualAmount', self::amount($allowance->amountCents));
            $this->ram($element, 'Reason', $allowance->reason);
            $tax = $this->ram($element, 'CategoryTradeTax');
            $this->ram($tax, 'TypeCode', 'VAT');
            $this->ram($tax, 'CategoryCode', $allowance->taxCategory);
            $this->ram($tax, 'RateApplicablePercent', self::decimal($allowance->taxRate));
        }

        $mandateReference = $paymentMeans->isDirectDebit() ? $paymentMeans->mandateReference : '';
        if ($invoice->dueDate !== null || $mandateReference !== '') {
            $terms = $this->ram($settlement, 'SpecifiedTradePaymentTerms');
            if ($invoice->dueDate !== null) {
                $this->dateTime($terms, 'DueDateDateTime', $invoice->dueDate);
            }
            if ($mandateReference !== '') {
                // BT-89
                $this->ram($terms, 'DirectDebitMandateID', $mandateReference);
            }
        }

        $summation = $this->ram($settlement, 'SpecifiedTradeSettlementHeaderMonetarySummation');
        $this->ram($summation, 'LineTotalAmount', self::amount($totals->lineTotalCents));
        if ($invoice->allowances !== []) {
            $this->ram($summation, 'AllowanceTotalAmount', self::amount($totals->allowanceTotalCents));
        }
        $this->ram($summation, 'TaxBasisTotalAmount', self::amount($totals->taxBasisCents));
        $this->ram($summation, 'TaxTotalAmount', self::amount($totals->taxTotalCents))->setAttribute('currencyID', $invoice->currency);
        if ($invoice->taxCurrency !== '' && $totals->taxTotalInTaxCurrencyCents !== null) {
            // BT-111 (BR-53)
            $this->ram($summation, 'TaxTotalAmount', self::amount($totals->taxTotalInTaxCurrencyCents))->setAttribute('currencyID', $invoice->taxCurrency);
        }
        if ($totals->roundingCents !== 0) {
            $this->ram($summation, 'RoundingAmount', self::amount($totals->roundingCents));
        }
        $this->ram($summation, 'GrandTotalAmount', self::amount($totals->grandTotalCents));
        if ($totals->paidCents !== 0) {
            $this->ram($summation, 'TotalPrepaidAmount', self::amount($totals->paidCents));
        }
        $this->ram($summation, 'DuePayableAmount', self::amount($totals->duePayableCents));

        if ($invoice->precedingInvoiceNumber !== '') {
            $reference = $this->ram($settlement, 'InvoiceReferencedDocument');
            $this->ram($reference, 'IssuerAssignedID', $invoice->precedingInvoiceNumber);
            if ($invoice->precedingInvoiceDate !== null) {
                $date = $this->ram($reference, 'FormattedIssueDateTime');
                $this->element($date, self::NS_QDT, 'qdt:DateTimeString', $invoice->precedingInvoiceDate->format('Ymd'))
                    ->setAttribute('format', '102');
            }
        }
    }

    /**
     * Payment instructions (BG-16) with the payment means type code (BT-81): for credit transfers (30, 58) the account
     * of the seller (BG-17), for SEPA direct debit (59) the debited account of the buyer (BT-91; mandate reference
     * BT-89 and creditor identifier BT-90 are written elsewhere in the settlement), otherwise only the code and the
     * text. Without the IBAN of the seller, credit transfers are omitted (BR-61); the checker reports that for
     * XRechnung.
     */
    private function paymentMeans(DOMElement $settlement, Invoice $invoice): void
    {
        $paymentMeans = $invoice->paymentMeans;
        if ($paymentMeans->isCreditTransfer() && $invoice->iban === '') {
            return;
        }

        $means = $this->ram($settlement, 'SpecifiedTradeSettlementPaymentMeans');
        $this->ram($means, 'TypeCode', $paymentMeans->code);
        if ($paymentMeans->text !== '') {
            $this->ram($means, 'Information', $paymentMeans->text);
        }

        if ($paymentMeans->isDirectDebit()) {
            if ($paymentMeans->debitedIban !== '') {
                $this->ram($this->ram($means, 'PayerPartyDebtorFinancialAccount'), 'IBANID', $paymentMeans->debitedIban);
            }

            return;
        }
        if (!$paymentMeans->isCreditTransfer()) {
            return;
        }

        $account = $this->ram($means, 'PayeePartyCreditorFinancialAccount');
        $this->ram($account, 'IBANID', $invoice->iban);
        if ($invoice->accountName !== '') {
            $this->ram($account, 'AccountName', $invoice->accountName);
        }
        if ($invoice->bic !== '') {
            $this->ram($this->ram($means, 'PayeeSpecifiedCreditorFinancialInstitution'), 'BICID', $invoice->bic);
        }
    }

    private function party(DOMElement $parent, string $name, Party $party, bool $seller): void
    {
        $element = $this->ram($parent, $name);
        if ($party->id !== '') {
            $this->ram($element, 'ID', $party->id);
        }
        $this->ram($element, 'Name', $party->name);

        if ($party->contactName !== '' || $party->phone !== '' || $party->contactEmail !== '') {
            $contact = $this->ram($element, 'DefinedTradeContact');
            if ($party->contactName !== '') {
                $this->ram($contact, 'PersonName', $party->contactName);
            }
            if ($party->phone !== '') {
                $this->ram($this->ram($contact, 'TelephoneUniversalCommunication'), 'CompleteNumber', $party->phone);
            }
            if ($party->contactEmail !== '') {
                $this->ram($this->ram($contact, 'EmailURIUniversalCommunication'), 'URIID', $party->contactEmail);
            }
        }

        $address = $this->ram($element, 'PostalTradeAddress');
        if ($party->postcode !== '') {
            $this->ram($address, 'PostcodeCode', $party->postcode);
        }
        if ($party->street !== '') {
            $this->ram($address, 'LineOne', $party->street);
        }
        if ($party->addressLine2 !== '') {
            $this->ram($address, 'LineTwo', $party->addressLine2);
        }
        if ($party->city !== '') {
            $this->ram($address, 'CityName', $party->city);
        }
        $this->ram($address, 'CountryID', $party->countryCode);

        if ($party->email !== '') {
            $this->ram($this->ram($element, 'URIUniversalCommunication'), 'URIID', $party->email)->setAttribute('schemeID', 'EM');
        }
        if ($party->vatId !== '') {
            $this->ram($this->ram($element, 'SpecifiedTaxRegistration'), 'ID', $party->vatId)->setAttribute('schemeID', 'VA');
        }
        if ($seller && $party->taxNumber !== '') {
            $this->ram($this->ram($element, 'SpecifiedTaxRegistration'), 'ID', $party->taxNumber)->setAttribute('schemeID', 'FC');
        }
    }

    private function dateTime(DOMElement $parent, string $name, DateTimeImmutable $date): void
    {
        $this->udt($this->ram($parent, $name), 'DateTimeString', $date->format('Ymd'))->setAttribute('format', '102');
    }

    private function rsm(DOMElement $parent, string $name): DOMElement
    {
        return $this->element($parent, self::NS_RSM, 'rsm:' . $name);
    }

    private function ram(DOMElement $parent, string $name, ?string $text = null): DOMElement
    {
        return $this->element($parent, self::NS_RAM, 'ram:' . $name, $text);
    }

    private function udt(DOMElement $parent, string $name, string $text): DOMElement
    {
        return $this->element($parent, self::NS_UDT, 'udt:' . $name, $text);
    }

    private function element(DOMElement $parent, string $namespace, string $qualifiedName, ?string $text = null): DOMElement
    {
        $element = $this->document->createElementNS($namespace, $qualifiedName);
        if ($text !== null) {
            $element->appendChild($this->document->createTextNode(self::clean($text)));
        }
        $parent->appendChild($element);

        return $element;
    }

    /**
     * Removes characters that are not allowed in XML 1.0 and surrounding white space.
     */
    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text));
    }
}
