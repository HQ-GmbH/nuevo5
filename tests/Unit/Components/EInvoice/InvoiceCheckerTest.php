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

use DateTimeImmutable;
use Nuevo5\Components\EInvoice\Invoice;
use Nuevo5\Components\EInvoice\InvoiceChecker;
use Nuevo5\Components\EInvoice\InvoiceLine;
use Nuevo5\Components\EInvoice\Party;
use Nuevo5\Components\EInvoice\PaymentMeans;
use Nuevo5\Components\EInvoice\TaxCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InvoiceCheckerTest extends TestCase
{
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
    public function testSamplesHaveNoProblems(Invoice $invoice): void
    {
        static::assertSame([], (new InvoiceChecker())->check($invoice));
    }

    public function testXRechnungNeedsSellerContactIbanAndBuyerReference(): void
    {
        $seller = new Party('Beispiel Handel GmbH', '', '', '', 'DE', 'DE123456789');
        $errors = (new InvoiceChecker())->check($this->invoice(Invoice::FORMAT_XRECHNUNG, $seller, iban: '', buyerReference: ''));

        $text = implode("\n", $errors);
        foreach (['BR-DE-3', 'BR-DE-4', 'BR-DE-5', 'BR-DE-6', 'BR-DE-7', 'BT-34', 'BR-DE-1', 'BR-DE-15'] as $rule) {
            static::assertStringContainsString($rule, $text);
        }
    }

    public function testEn16931NeedsNoSellerContact(): void
    {
        $seller = new Party('Beispiel Handel GmbH', '', '', '', 'DE', 'DE123456789');

        static::assertSame([], (new InvoiceChecker())->check($this->invoice(Invoice::FORMAT_EN16931, $seller, iban: '', buyerReference: '')));
    }

    public function testSellerVatIdIsRequired(): void
    {
        $seller = new Party('Beispiel Handel GmbH', '', '', '', 'DE', '', '30/123/45678');

        static::assertStringContainsString('BR-CO-26', implode(' ', (new InvoiceChecker())->check($this->invoice(Invoice::FORMAT_EN16931, $seller))));
    }

    public function testInvalidIbanIsReported(): void
    {
        $errors = (new InvoiceChecker())->check($this->invoice(Invoice::FORMAT_EN16931, SampleInvoices::seller(), iban: 'DE89370400440532013001'));

        static::assertSame(['IBAN ist ungültig (BT-84, BR-DE-19).'], $errors);
    }

    public function testIbanCheckDigits(): void
    {
        static::assertTrue(InvoiceChecker::isIban('DE89 3704 0044 0532 0130 00'));
        static::assertTrue(InvoiceChecker::isIban('AT611904300234573201'));
        static::assertFalse(InvoiceChecker::isIban('DE89370400440532013001'));
        static::assertFalse(InvoiceChecker::isIban('123'));
    }

    public function testExemptionReasonAndBuyerVatIdForIntraCommunitySupply(): void
    {
        $sample = SampleInvoices::taxFree(TaxCategory::INTRA_COMMUNITY, 'AT', '');
        $invoice = new Invoice(
            format: $sample->format,
            typeCode: $sample->typeCode,
            number: $sample->number,
            issueDate: $sample->issueDate,
            currency: $sample->currency,
            seller: $sample->seller,
            buyer: $sample->buyer,
            lines: $sample->lines,
            exemptionReasons: [],
            buyerReference: $sample->buyerReference,
            iban: $sample->iban,
        );

        $text = implode("\n", (new InvoiceChecker())->check($invoice));
        static::assertStringContainsString('Befreiungsgrund für Steuerkategorie K', $text);
        static::assertStringContainsString('BR-IC-02', $text);
        static::assertStringContainsString('BR-IC-11', $text);
        static::assertStringContainsString('BR-IC-12', $text);
    }

    public function testLargeDifferenceToTheShopTotalIsReported(): void
    {
        $errors = (new InvoiceChecker())->check($this->invoice(Invoice::FORMAT_EN16931, SampleInvoices::seller(), expected: 2000));

        static::assertCount(1, $errors);
        static::assertStringContainsString('weicht', $errors[0]);
    }

    /**
     * The tax of a line may be rounded per piece or come from the gross price. Everything else is a difference.
     */
    public function testOnlyRoundingOfTheShopIsExplained(): void
    {
        $line = static fn (float $quantity, int $net, int $tax): InvoiceLine => new InvoiceLine('A', $quantity, $net / 100 / $quantity, $net, TaxCategory::STANDARD, 19.0, taxCents: $tax);
        $check = fn (InvoiceLine ...$lines): array => (new InvoiceChecker())->check($this->invoice(
            Invoice::FORMAT_EN16931,
            SampleInvoices::seller(),
            expected: array_sum(array_map(static fn (InvoiceLine $line): int => $line->netAmountCents + (int) $line->taxCents, $lines)),
            lines: array_values($lines)
        ));
        static::assertSame([], $check($line(200.0, 247800, 47000)), 'per piece: 82 cents less than the tax of the sum');
        static::assertSame([], $check(...array_fill(0, 30, $line(1.0, 83, 16))), '30 x 0.99 gross');
        static::assertStringContainsString('weicht', implode(' ', $check($line(6.0, 7434, 1407))), 'neither per piece nor from the sum');
        static::assertStringContainsString('weicht', implode(' ', $check($line(1.0, 10000, 700))), '7 % instead of 19 %');
        $errors = $check($line(300.0, 371700, 70500));
        static::assertCount(1, $errors);
        static::assertStringContainsString('zu 19 % ist je Stück gerundet', $errors[0]);
    }

    public function testReverseChargeNeedsRateZeroReasonAndBuyerVatId(): void
    {
        $invoice = new Invoice(
            format: Invoice::FORMAT_EN16931,
            typeCode: Invoice::TYPE_INVOICE,
            number: '1',
            issueDate: new DateTimeImmutable('2027-01-01'),
            currency: 'EUR',
            seller: SampleInvoices::seller(),
            buyer: SampleInvoices::buyer('DE', ''),
            lines: [new InvoiceLine('Smartphone', 1.0, 10.0, 1000, TaxCategory::REVERSE_CHARGE, 19.0)],
        );

        $text = implode("\n", (new InvoiceChecker())->check($invoice));
        static::assertStringContainsString('BR-AE-05', $text);
        static::assertStringContainsString('Befreiungsgrund für Steuerkategorie AE', $text);
        static::assertStringContainsString('BR-AE-02', $text);
    }

    public function testCancellationNeedsTheInvoice(): void
    {
        $sample = SampleInvoices::cancellation();
        $invoice = new Invoice(
            format: $sample->format,
            typeCode: $sample->typeCode,
            number: $sample->number,
            issueDate: $sample->issueDate,
            currency: $sample->currency,
            seller: $sample->seller,
            buyer: $sample->buyer,
            lines: $sample->lines,
            allowances: $sample->allowances,
            buyerReference: $sample->buyerReference,
            iban: $sample->iban,
            cancellation: true,
        );

        static::assertSame(
            ['Zur Stornorechnung gibt es keine Rechnung der Bestellung (BT-25); bitte zuerst die Rechnung erstellen.'],
            (new InvoiceChecker())->check($invoice)
        );
    }

    public function testTaxTotalInEuroNeedsTheCurrencyFactor(): void
    {
        $sample = SampleInvoices::foreignCurrency(Invoice::FORMAT_EN16931);
        $invoice = new Invoice(
            format: $sample->format,
            typeCode: $sample->typeCode,
            number: $sample->number,
            issueDate: $sample->issueDate,
            currency: $sample->currency,
            seller: $sample->seller,
            buyer: $sample->buyer,
            lines: $sample->lines,
            taxCurrency: 'EUR',
            taxCurrencyFactor: 0.0,
        );

        $errors = (new InvoiceChecker())->check($invoice);
        static::assertCount(1, $errors);
        static::assertStringContainsString('BT-111', $errors[0]);
    }

    public function testDirectDebitNeedsMandateCreditorAndDebitedIban(): void
    {
        $errors = (new InvoiceChecker())->check($this->invoice(Invoice::FORMAT_XRECHNUNG, SampleInvoices::seller(), paymentMeans: new PaymentMeans(PaymentMeans::SEPA_DIRECT_DEBIT)));

        static::assertCount(3, $errors);
        static::assertStringContainsString('BT-89', $errors[0]);
        static::assertStringContainsString('BT-90', $errors[1]);
        static::assertStringContainsString('BT-91', $errors[2]);
    }

    public function testInvalidDebitedIbanIsReportedWithoutTheIban(): void
    {
        $iban = 'DE02120300000000202052';
        $errors = (new InvoiceChecker())->check($this->invoice(
            Invoice::FORMAT_XRECHNUNG,
            SampleInvoices::seller(),
            paymentMeans: new PaymentMeans(PaymentMeans::SEPA_DIRECT_DEBIT, '', '1', SampleInvoices::CREDITOR_ID, $iban)
        ));

        static::assertCount(1, $errors);
        static::assertStringContainsString('BT-91', $errors[0]);
        static::assertStringNotContainsString($iban, $errors[0]);
    }

    public function testDirectDebitAndOtherPaymentMeansNeedNoIbanOfTheSeller(): void
    {
        $checker = new InvoiceChecker();

        static::assertSame([], $checker->check($this->invoice(Invoice::FORMAT_XRECHNUNG, SampleInvoices::seller(), iban: '', paymentMeans: SampleInvoices::directDebit())));
        static::assertSame([], $checker->check($this->invoice(Invoice::FORMAT_XRECHNUNG, SampleInvoices::seller(), iban: '', paymentMeans: new PaymentMeans(PaymentMeans::ONLINE_PAYMENT_SERVICE))));
        static::assertSame([], $checker->check($this->invoice(Invoice::FORMAT_XRECHNUNG, SampleInvoices::seller(), iban: 'invalid', paymentMeans: new PaymentMeans(PaymentMeans::IN_CASH))));

        $errors = $checker->check($this->invoice(Invoice::FORMAT_XRECHNUNG, SampleInvoices::seller(), iban: '', paymentMeans: new PaymentMeans(PaymentMeans::CREDIT_TRANSFER)));
        static::assertCount(1, $errors);
        static::assertStringContainsString('IBAN fehlt', $errors[0]);
    }

    /**
     * Card payments need the card number (BG-18), which the shop does not have
     */
    public function testUnsupportedPaymentMeansCodeIsReported(): void
    {
        $errors = (new InvoiceChecker())->check($this->invoice(Invoice::FORMAT_EN16931, SampleInvoices::seller(), paymentMeans: new PaymentMeans('48')));

        static::assertCount(1, $errors);
        static::assertStringContainsString('„48“', $errors[0]);
        static::assertStringContainsString('BT-81', $errors[0]);
    }

    /**
     * @param list<InvoiceLine>|null $lines
     */
    private function invoice(
        string $format,
        Party $seller,
        string $iban = SampleInvoices::IBAN,
        string $buyerReference = '1',
        ?int $expected = null,
        ?PaymentMeans $paymentMeans = null,
        ?array $lines = null
    ): Invoice {
        return new Invoice(
            format: $format,
            typeCode: Invoice::TYPE_INVOICE,
            number: '1',
            issueDate: new DateTimeImmutable('2027-01-01'),
            currency: 'EUR',
            seller: $seller,
            buyer: SampleInvoices::buyer(),
            lines: $lines ?? [new InvoiceLine('Artikel', 1.0, 10.0, 1000, TaxCategory::STANDARD, 19.0)],
            buyerReference: $buyerReference,
            iban: $iban,
            expectedPayableCents: $expected,
            paymentMeans: $paymentMeans ?? new PaymentMeans(),
        );
    }
}
