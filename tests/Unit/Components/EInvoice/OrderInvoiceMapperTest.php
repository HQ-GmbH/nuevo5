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

use ArrayObject;
use Nuevo5\Components\EInvoice\EInvoiceSettings;
use Nuevo5\Components\EInvoice\Invoice;
use Nuevo5\Components\EInvoice\InvoiceCalculator;
use Nuevo5\Components\EInvoice\InvoiceChecker;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;
use Nuevo5\Components\EInvoice\PaymentMeans;
use Nuevo5\Components\EInvoice\PaymentMeansResolver;
use Nuevo5\Components\EInvoice\TaxCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OrderInvoiceMapperTest extends TestCase
{
    public function testGrossOrderWithVoucherAndShipping(): void
    {
        $invoice = $this->map();

        static::assertSame(Invoice::FORMAT_XRECHNUNG, $invoice->format);
        static::assertSame(Invoice::TYPE_INVOICE, $invoice->typeCode);
        static::assertSame('20001', $invoice->number);
        static::assertSame('2027-01-15', $invoice->issueDate->format('Y-m-d'));
        static::assertSame('2027-01-29', $invoice->dueDate?->format('Y-m-d'));
        static::assertSame('2027-01-14', $invoice->deliveryDate?->format('Y-m-d'));
        static::assertSame('SW-1001', $invoice->buyerReference, 'without Leitweg-ID the order number is the buyer reference');
        static::assertSame('SW-1001', $invoice->orderReference);

        static::assertCount(3, $invoice->lines);
        static::assertSame('Kaffeebecher „Classic“', $invoice->lines[0]->name);
        static::assertSame(2000, $invoice->lines[0]->netAmountCents);
        static::assertSame(TaxCategory::STANDARD, $invoice->lines[0]->taxCategory);
        static::assertSame('SW10001', $invoice->lines[0]->sellerProductId);
        static::assertSame(TaxCategory::STANDARD, $invoice->lines[1]->taxCategory);
        static::assertSame(7.0, $invoice->lines[1]->taxRate);

        static::assertCount(1, $invoice->allowances);
        static::assertSame('Gutschein 5 €', $invoice->allowances[0]->reason);
        static::assertSame(420, $invoice->allowances[0]->amountCents);

        static::assertSame('Kunde & Söhne KG', $invoice->buyer->name);
        static::assertSame('Erika Mustermann', $invoice->buyer->contactName);
        static::assertSame('DE987654321', $invoice->buyer->vatId);
        static::assertSame('einkauf@example.org', $invoice->buyer->email);
        static::assertSame('20001', $invoice->buyer->id);
        static::assertSame('Einkauf', $invoice->buyer->addressLine2);
        static::assertSame('DE', $invoice->deliverTo?->countryCode);

        static::assertSame(2905, $invoice->expectedPayableCents);
        static::assertSame(0, (new InvoiceCalculator())->calculate($invoice)->roundingCents);
        static::assertSame([], (new InvoiceChecker())->check($invoice));
    }

    public function testLeitwegIdForcesXRechnung(): void
    {
        $invoice = $this->map(settings: $this->settings(['format' => Invoice::FORMAT_EN16931]), document: ['buyerReference' => '04011000-12345-34']);

        static::assertSame(Invoice::FORMAT_XRECHNUNG, $invoice->format);
        static::assertSame('04011000-12345-34', $invoice->buyerReference);
    }

    public function testFormatFromSettingsWithoutLeitwegId(): void
    {
        static::assertSame(Invoice::FORMAT_EN16931, $this->map(settings: $this->settings(['format' => Invoice::FORMAT_EN16931]))->format);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function taxFreeCountries(): iterable
    {
        yield 'EU country: intra-community supply' => ['AT', TaxCategory::INTRA_COMMUNITY, 'Steuerfreie innergemeinschaftliche Lieferung'];
        yield 'third country: export' => ['CH', TaxCategory::EXPORT, 'Steuerfreie Ausfuhrlieferung'];
        yield 'country of the seller: exempt' => ['DE', TaxCategory::EXEMPT, 'Steuerfrei nach § 4 UStG'];
    }

    #[DataProvider('taxFreeCountries')]
    public function testTaxFreeOrders(string $country, string $category, string $reason): void
    {
        $invoice = $this->map(order: ['taxfree' => 1], country: $country);

        foreach ($invoice->lines as $line) {
            static::assertSame($category, $line->taxCategory);
            static::assertSame(0.0, $line->taxRate);
        }
        static::assertSame([$category => $reason], $invoice->exemptionReasons);
        static::assertSame(0, (new InvoiceCalculator())->calculate($invoice)->taxTotalCents);
    }

    public function testZeroRateBecomesCategoryZ(): void
    {
        $invoice = $this->map(positions: [$this->position('Solarmodul', 1, 100.0, 100.0, 0.0)], order: ['invoice_amount' => 100.0]);

        static::assertSame(TaxCategory::ZERO, $invoice->lines[0]->taxCategory);
    }

    public function testShippingIsAddedWhenItIsNoPosition(): void
    {
        $invoice = $this->map(
            positions: [$this->position('Artikel', 1, 11.90, 10.0, 19.0)],
            order: ['invoice_amount' => 16.80, 'invoice_shipping' => 4.90, 'invoice_shipping_net' => 4.12, 'invoice_shipping_tax_rate' => 19.0],
            document: ['shippingIncluded' => false]
        );

        static::assertCount(2, $invoice->lines);
        static::assertSame('Versandkosten', $invoice->lines[1]->name);
        static::assertSame(412, $invoice->lines[1]->netAmountCents);
        static::assertSame(19.0, $invoice->lines[1]->taxRate);
        static::assertSame(0, (new InvoiceCalculator())->calculate($invoice)->roundingCents);
    }

    public function testStoredShippingTaxesBecomeOneLinePerRate(): void
    {
        $invoice = $this->map(
            positions: [$this->position('Artikel', 1, 11.90, 10.0, 19.0), $this->position('Buch', 1, 10.70, 10.0, 7.0)],
            order: [
                'invoice_amount' => 27.50, 'invoice_shipping' => 4.90, 'invoice_shipping_net' => 4.35, 'invoice_shipping_tax_rate' => 0,
                'shippingTaxes' => [['taxRate' => 7.0, 'gross' => 2.45, 'net' => 2.29, 'tax' => 0.16], ['taxRate' => 19.0, 'gross' => 2.45, 'net' => 2.06, 'tax' => 0.39]],
            ],
            document: ['shippingIncluded' => false]
        );

        static::assertSame([7.0, 229, TaxCategory::STANDARD], [$invoice->lines[2]->taxRate, $invoice->lines[2]->netAmountCents, $invoice->lines[2]->taxCategory]);
        static::assertSame([19.0, 206, TaxCategory::STANDARD], [$invoice->lines[3]->taxRate, $invoice->lines[3]->netAmountCents, $invoice->lines[3]->taxCategory]);
        static::assertSame([16, 39], [$invoice->lines[2]->taxCents, $invoice->lines[3]->taxCents], 'The stored tax is not calculated again.');
        static::assertSame(0, (new InvoiceCalculator())->calculate($invoice)->roundingCents);
    }

    public function testStoredShippingCostsOfATaxFreeOrderHaveNoTax(): void
    {
        $invoice = $this->map(
            positions: [$this->position('Artikel', 1, 10.00, 10.0, 0.0)],
            order: [
                'taxfree' => 1, 'invoice_amount' => 14.90, 'invoice_shipping' => 4.90, 'invoice_shipping_net' => 4.90, 'invoice_shipping_tax_rate' => 0,
                'shippingTaxes' => [['taxRate' => 0.0, 'gross' => 4.90, 'net' => 4.90, 'tax' => 0.0]],
            ],
            document: ['shippingIncluded' => false]
        );

        static::assertSame([490, 0], [$invoice->lines[1]->netAmountCents, $invoice->lines[1]->taxCents]);
        static::assertSame(0, (new InvoiceCalculator())->calculate($invoice)->roundingCents);
    }

    public function testCreditNoteReferencesTheInvoice(): void
    {
        $invoice = $this->map(document: ['typeKey' => 'credit', 'number' => '30001', 'precedingInvoiceNumber' => '20001', 'precedingInvoiceDate' => '2027-01-15 10:00:00']);

        static::assertSame(Invoice::TYPE_CREDIT_NOTE, $invoice->typeCode);
        static::assertSame('20001', $invoice->precedingInvoiceNumber);
        static::assertSame('2027-01-15', $invoice->precedingInvoiceDate?->format('Y-m-d'));
        static::assertSame('', $invoice->paymentReference);
    }

    public function testCancellationIsCreditNoteWithReferenceToTheInvoice(): void
    {
        $invoice = $this->map(
            order: ['cleared' => OrderInvoiceMapper::PAYMENT_STATUS_COMPLETELY_PAID],
            document: ['typeKey' => 'cancellation', 'number' => '40001', 'precedingInvoiceNumber' => '20001', 'precedingInvoiceDate' => '2027-01-15 10:00:00']
        );

        static::assertSame(Invoice::TYPE_CREDIT_NOTE, $invoice->typeCode);
        static::assertTrue($invoice->cancellation);
        static::assertSame('20001', $invoice->precedingInvoiceNumber);
        static::assertSame('', $invoice->paymentReference);
        static::assertSame(0, $invoice->paidCents, 'the payment status of the order does not apply to credit notes');
        static::assertSame([], (new InvoiceChecker())->check($invoice));
    }

    public function testCreditNoteIsNoCancellation(): void
    {
        static::assertFalse($this->map(document: ['typeKey' => 'credit', 'precedingInvoiceNumber' => '20001'])->cancellation);
    }

    public function testReverseChargeIsOffByDefault(): void
    {
        $invoice = $this->map(positions: [$this->position('Smartphone', 1, 100.0, 100.0, 0.0, 'SW1', 0, 5)], order: ['invoice_amount' => 100.0]);

        static::assertSame(TaxCategory::ZERO, $invoice->lines[0]->taxCategory);
        static::assertArrayNotHasKey(TaxCategory::REVERSE_CHARGE, $invoice->exemptionReasons);
    }

    public function testReverseChargeByTax(): void
    {
        $settings = $this->settings(['reverseChargeTaxIds' => [5], 'reasonReverseCharge' => 'Steuerschuldnerschaft des Leistungsempfängers']);
        $invoice = $this->map(
            positions: [
                $this->position('Smartphone', 1, 100.0, 100.0, 0.0, 'SW1', 0, 5),
                $this->position('Hülle', 1, 11.90, 10.0, 19.0, 'SW2', 0, 1),
                // tax of the product if the position has none
                ['articleTaxID' => 5] + $this->position('Tablet', 1, 50.0, 50.0, 0.0, 'SW3'),
            ],
            order: ['invoice_amount' => 161.90],
            settings: $settings
        );

        static::assertSame(TaxCategory::REVERSE_CHARGE, $invoice->lines[0]->taxCategory);
        static::assertSame(0.0, $invoice->lines[0]->taxRate);
        static::assertSame(TaxCategory::STANDARD, $invoice->lines[1]->taxCategory);
        static::assertSame(TaxCategory::REVERSE_CHARGE, $invoice->lines[2]->taxCategory);
        static::assertSame([TaxCategory::REVERSE_CHARGE => 'Steuerschuldnerschaft des Leistungsempfängers'], $invoice->exemptionReasons);
        static::assertSame([], (new InvoiceChecker())->check($invoice));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function reverseChargeTaxFree(): iterable
    {
        yield 'off, domestic' => [EInvoiceSettings::REVERSE_CHARGE_OFF, 'DE', TaxCategory::EXEMPT];
        yield 'off, EU' => [EInvoiceSettings::REVERSE_CHARGE_OFF, 'AT', TaxCategory::INTRA_COMMUNITY];
        yield 'domestic, domestic' => [EInvoiceSettings::REVERSE_CHARGE_DOMESTIC, 'DE', TaxCategory::REVERSE_CHARGE];
        yield 'domestic, EU' => [EInvoiceSettings::REVERSE_CHARGE_DOMESTIC, 'AT', TaxCategory::INTRA_COMMUNITY];
        yield 'EU, domestic' => [EInvoiceSettings::REVERSE_CHARGE_EU, 'DE', TaxCategory::EXEMPT];
        yield 'EU, EU' => [EInvoiceSettings::REVERSE_CHARGE_EU, 'AT', TaxCategory::REVERSE_CHARGE];
        yield 'all, domestic' => [EInvoiceSettings::REVERSE_CHARGE_ALL, 'DE', TaxCategory::REVERSE_CHARGE];
        yield 'all, EU' => [EInvoiceSettings::REVERSE_CHARGE_ALL, 'AT', TaxCategory::REVERSE_CHARGE];
        yield 'all, third country' => [EInvoiceSettings::REVERSE_CHARGE_ALL, 'CH', TaxCategory::EXPORT];
    }

    #[DataProvider('reverseChargeTaxFree')]
    public function testReverseChargeForTaxFreeOrders(string $mode, string $country, string $category): void
    {
        $invoice = $this->map(
            order: ['taxfree' => 1],
            country: $country,
            settings: $this->settings(['reverseChargeTaxFree' => $mode, 'reasonReverseCharge' => 'Steuerschuldnerschaft des Leistungsempfängers'])
        );

        foreach ($invoice->lines as $line) {
            static::assertSame($category, $line->taxCategory);
        }
        static::assertSame([$category], array_keys($invoice->exemptionReasons));
    }

    public function testReverseChargeNoticeFollowsTheSameRulesAsTheXml(): void
    {
        $mapper = new OrderInvoiceMapper();
        $billing = ['company' => 'Kunde & Söhne KG', 'country' => ['countryiso' => 'DE']];
        $taxed = [$this->position('Smartphone', 1, 100.0, 100.0, 0.0, 'SW1', 0, 5), $this->position('Hülle', 1, 11.90, 10.0, 19.0, 'SW2', 0, 1)];

        static::assertFalse($mapper->usesReverseCharge(['taxfree' => 0], $taxed, $billing, $this->settings()), 'off without settings');
        static::assertFalse($mapper->usesReverseCharge(['taxfree' => 1], $taxed, $billing, $this->settings()), 'off without settings');

        $byTax = $this->settings(['reverseChargeTaxIds' => [5]]);
        static::assertTrue($mapper->usesReverseCharge(['taxfree' => 0], $taxed, $billing, $byTax));
        static::assertFalse($mapper->usesReverseCharge(['taxfree' => 0], [$taxed[1]], $billing, $byTax), 'no position with the tax');
        $cancelled = ['quantity' => 0] + $taxed[0];
        static::assertFalse($mapper->usesReverseCharge(['taxfree' => 0], [$cancelled, $taxed[1]], $billing, $byTax), 'positions without quantity are not in the XML');

        $domestic = $this->settings(['reverseChargeTaxFree' => EInvoiceSettings::REVERSE_CHARGE_DOMESTIC]);
        static::assertTrue($mapper->usesReverseCharge(['taxfree' => 1], $taxed, $billing, $domestic));
        static::assertFalse($mapper->usesReverseCharge(['taxfree' => 0], $taxed, $billing, $domestic), 'taxed order');
        static::assertFalse($mapper->usesReverseCharge(['taxfree' => 1], $taxed, ['country' => ['countryiso' => 'AT']] + $billing, $domestic), 'EU country stays K');

        // Same decision as the categories of the XML
        $invoice = $this->map(positions: $taxed, order: ['invoice_amount' => 111.90], settings: $this->settings(['reverseChargeTaxIds' => [5], 'reasonReverseCharge' => 'x']));
        static::assertSame(TaxCategory::REVERSE_CHARGE, $invoice->lines[0]->taxCategory);
    }

    public function testForeignCurrencyUsesTheCurrencyFactorOfTheOrder(): void
    {
        $invoice = $this->map(order: ['currency' => 'USD', 'currencyFactor' => 1.0825]);

        static::assertSame('USD', $invoice->currency);
        static::assertSame('EUR', $invoice->taxCurrency);
        static::assertSame(1.0825, $invoice->taxCurrencyFactor);
        static::assertSame([], (new InvoiceChecker())->check($invoice));
    }

    public function testForeignCurrencyNeedsEuroAsDefaultCurrency(): void
    {
        $invoice = $this->map(order: ['currency' => 'USD', 'currencyFactor' => 1.1], document: ['baseCurrency' => 'CHF']);

        static::assertSame(0.0, $invoice->taxCurrencyFactor);
        static::assertStringContainsString('BT-111', implode(' ', (new InvoiceChecker())->check($invoice)));
    }

    public function testEuroOrderHasNoTaxCurrency(): void
    {
        $invoice = $this->map(order: ['currencyFactor' => 1.0]);

        static::assertSame('', $invoice->taxCurrency);
        static::assertSame(0, $invoice->paidCents);
    }

    public function testPaidOrder(): void
    {
        $invoice = $this->map(order: ['cleared' => OrderInvoiceMapper::PAYMENT_STATUS_COMPLETELY_PAID]);

        static::assertSame(2905, $invoice->paidCents);
        static::assertSame(0, (new InvoiceCalculator())->calculate($invoice)->duePayableCents);
        static::assertSame([], (new InvoiceChecker())->check($invoice));
        static::assertSame(0, $this->map(order: ['cleared' => 11])->paidCents, 'partially paid');
    }

    public function testZugferdPdfUsesProfileEn16931ExceptForLeitwegId(): void
    {
        $settings = $this->settings(['zugferdPdf' => true]);

        static::assertSame(Invoice::FORMAT_EN16931, $this->map(settings: $settings)->format);
        static::assertSame(Invoice::FORMAT_XRECHNUNG, $this->map(settings: $settings, document: ['buyerReference' => '04011000-12345-34'])->format);
    }

    public function testBusinessCustomer(): void
    {
        static::assertTrue(OrderInvoiceMapper::isBusinessCustomer(['company' => 'Muster GmbH'], ''));
        static::assertTrue(OrderInvoiceMapper::isBusinessCustomer(['company' => ''], '991-12345-67'));
        static::assertFalse(OrderInvoiceMapper::isBusinessCustomer(['company' => ' '], ''));
    }

    public function testSettingsFromConfig(): void
    {
        $settings = EInvoiceSettings::fromConfig([
            'nuevo5EInvoiceActive' => true,
            'nuevo5EInvoiceFormat' => 'unknown',
            'nuevo5EInvoiceSellerVatId' => ' de 123 456 789 ',
            'nuevo5EInvoiceIban' => 'de89 3704 0044 0532 0130 00',
            'nuevo5EInvoicePaymentDays' => '-3',
        ]);

        static::assertTrue($settings->active);
        static::assertSame(Invoice::FORMAT_XRECHNUNG, $settings->format);
        static::assertTrue($settings->companiesOnly);
        static::assertSame('DE123456789', $settings->sellerVatId);
        static::assertSame(SampleInvoices::IBAN, $settings->iban);
        static::assertSame(0, $settings->paymentDays);
        static::assertSame('', $settings->sellerCountry);
        static::assertFalse($settings->zugferdPdf);
        static::assertSame([], $settings->reverseChargeTaxIds);
        static::assertSame(EInvoiceSettings::REVERSE_CHARGE_OFF, $settings->reverseChargeTaxFree);
    }

    public function testReverseChargeSettingsFromConfig(): void
    {
        $settings = EInvoiceSettings::fromConfig([
            'nuevo5EInvoiceZugferdPdf' => true,
            'nuevo5EInvoiceReverseChargeTaxIds' => ['5', 7, '0', 'x', 5],
            'nuevo5EInvoiceReverseChargeTaxFree' => 'unknown',
        ]);

        static::assertTrue($settings->zugferdPdf);
        static::assertSame([5, 7], $settings->reverseChargeTaxIds);
        static::assertSame(EInvoiceSettings::REVERSE_CHARGE_OFF, $settings->reverseChargeTaxFree);
        static::assertSame([3, 4], EInvoiceSettings::fromConfig(['nuevo5EInvoiceReverseChargeTaxIds' => '3, 4'])->reverseChargeTaxIds);
        static::assertSame(EInvoiceSettings::REVERSE_CHARGE_EU, EInvoiceSettings::fromConfig(['nuevo5EInvoiceReverseChargeTaxFree' => 'eu'])->reverseChargeTaxFree);
    }

    public function testCreditorIdFromConfig(): void
    {
        static::assertSame(SampleInvoices::CREDITOR_ID, EInvoiceSettings::fromConfig([
            'nuevo5EInvoiceCreditorId' => ' de98 zzz0 9999 9999 99 ',
            'sepaSellerId' => 'DE00ZZZ00000000000',
        ])->creditorId);
        static::assertSame(SampleInvoices::CREDITOR_ID, EInvoiceSettings::fromConfig(['sepaSellerId' => 'DE98ZZZ09999999999'])->creditorId, 'empty: SEPA configuration of the core');
        static::assertSame('', EInvoiceSettings::fromConfig([])->creditorId);
    }

    /**
     * Code from the free text field of the payment method; empty or unknown: the default of the payment method of the
     * core, otherwise SEPA credit transfer (58)
     */
    public function testCodeOfTheFreeTextFieldOfThePaymentMethod(): void
    {
        static::assertSame(PaymentMeans::SEPA_DIRECT_DEBIT, PaymentMeansResolver::codeOf('59'));
        static::assertSame(PaymentMeans::MUTUALLY_DEFINED, PaymentMeansResolver::codeOf(' zzz '));
        static::assertSame(PaymentMeans::IN_CASH, PaymentMeansResolver::codeOf(10));
        static::assertSame(PaymentMeans::ONLINE_PAYMENT_SERVICE, PaymentMeansResolver::codeOf('68', 'sepa'), 'the field wins over the default');
        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, PaymentMeansResolver::codeOf(null));
        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, PaymentMeansResolver::codeOf('', 'SwagPaymentPayPalUnified'));
        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, PaymentMeansResolver::codeOf('48'), 'card payments are not supported');
        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, PaymentMeansResolver::codeOf(['59']));
        static::assertSame(PaymentMeans::SEPA_DIRECT_DEBIT, PaymentMeansResolver::codeOf(null, 'sepa'));
        static::assertSame(PaymentMeans::SEPA_DIRECT_DEBIT, PaymentMeansResolver::codeOf('', 'debit'));
        static::assertSame(PaymentMeans::IN_CASH, PaymentMeansResolver::codeOf('48', 'cash'));
        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, PaymentMeansResolver::codeOf(null, 'prepayment'));
        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, PaymentMeansResolver::codeOf(null, 'invoice'));
        foreach (PaymentMeansResolver::DEFAULT_CODES as $code) {
            static::assertContains($code, PaymentMeans::SUPPORTED);
        }
    }

    public function testPaymentMeansOfTheDocument(): void
    {
        static::assertSame(PaymentMeans::SEPA_CREDIT_TRANSFER, $this->map()->paymentMeans->code, 'default without resolver');

        $directDebit = SampleInvoices::directDebit();
        $invoice = $this->map(document: ['paymentMeans' => $directDebit]);

        static::assertSame($directDebit, $invoice->paymentMeans);
        static::assertSame([], (new InvoiceChecker())->check($invoice));
    }

    /**
     * @param list<array<string, mixed>>|null $positions
     * @param array<string, mixed>            $order
     * @param array<string, mixed>            $document
     */
    private function map(
        ?array $positions = null,
        array $order = [],
        array $document = [],
        string $country = 'DE',
        ?EInvoiceSettings $settings = null
    ): Invoice {
        $positions ??= [
            $this->position('Kaffeebecher &bdquo;Classic&ldquo;', 2, 11.90, 10.0, 19.0, 'SW10001'),
            $this->position('<b>Fachbuch</b> E-Rechnung', 1, 5.35, 5.0, 7.0, 'SW10002'),
            $this->position('Versandkosten', 1, 4.90, 4.12, 19.0),
            $this->position('Gutschein 5 &euro;', 1, -5.00, -4.20, 19.0, 'GUTSCHEIN', 2),
        ];
        $billing = [
            'company' => 'Kunde & Söhne KG',
            'department' => 'Einkauf',
            'firstname' => 'Erika',
            'lastname' => 'Mustermann',
            'street' => 'Hauptweg 5',
            'zipcode' => '50667',
            'city' => 'Köln',
            'ustid' => 'de 987654321',
            'country' => new ArrayObject(['countryiso' => $country]),
        ];

        return (new OrderInvoiceMapper())->map(
            $order + ['ordernumber' => 'SW-1001', 'currency' => 'EUR', 'taxfree' => 0, 'invoice_amount' => 29.05],
            $positions,
            $billing,
            ['company' => 'Kunde & Söhne KG', 'street' => 'Lagerstraße 9', 'zipcode' => '50668', 'city' => 'Köln', 'country' => ['countryiso' => $country]],
            ['email' => 'einkauf@example.org', 'customernumber' => '20001'],
            $document + ['typeKey' => 'invoice', 'number' => '20001', 'date' => '15.01.2027', 'deliveryDate' => '14.01.2027', 'shippingIncluded' => true],
            $settings ?? $this->settings()
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function position(string $name, int $quantity, float $price, float $netto, float $tax, string $number = '', int $mode = 0, int $taxId = 0): array
    {
        return [
            'taxID' => $taxId,
            'name' => $name,
            'quantity' => $quantity,
            'price' => $price,
            'netto' => $netto,
            'tax' => $tax,
            'amount' => round($price * $quantity, 2),
            'amount_netto' => round($netto * $quantity, 2),
            'articleordernumber' => $number,
            'modus' => $mode,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function settings(array $overrides = []): EInvoiceSettings
    {
        $seller = SampleInvoices::seller();
        $values = $overrides + [
            'active' => true,
            'format' => Invoice::FORMAT_XRECHNUNG,
            'sellerName' => $seller->name,
            'sellerStreet' => $seller->street,
            'sellerPostcode' => $seller->postcode,
            'sellerCity' => $seller->city,
            'sellerCountry' => 'DE',
            'sellerVatId' => $seller->vatId,
            'sellerEmail' => $seller->email,
            'contactName' => $seller->contactName,
            'contactPhone' => $seller->phone,
            'contactEmail' => $seller->contactEmail,
            'iban' => SampleInvoices::IBAN,
            'paymentDays' => 14,
            'reasonIntraCommunity' => 'Steuerfreie innergemeinschaftliche Lieferung',
            'reasonExport' => 'Steuerfreie Ausfuhrlieferung',
            'reasonExempt' => 'Steuerfrei nach § 4 UStG',
            'zugferdPdf' => false,
        ];
        $config = [];
        foreach ($values as $property => $value) {
            $config[EInvoiceSettings::ELEMENTS[$property]] = $value;
        }

        return EInvoiceSettings::fromConfig($config);
    }
}
