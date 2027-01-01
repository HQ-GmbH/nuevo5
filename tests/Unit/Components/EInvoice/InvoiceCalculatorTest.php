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
use Nuevo5\Components\EInvoice\InvoiceCalculator;
use Nuevo5\Components\EInvoice\InvoiceChecker;
use Nuevo5\Components\EInvoice\InvoiceLine;
use Nuevo5\Components\EInvoice\TaxCategory;
use PHPUnit\Framework\TestCase;

class InvoiceCalculatorTest extends TestCase
{
    public function testTotalsAndBreakdownFollowEn16931(): void
    {
        $totals = (new InvoiceCalculator())->calculate(SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG));

        static::assertSame(2912, $totals->lineTotalCents);
        static::assertSame(420, $totals->allowanceTotalCents);
        static::assertSame(2492, $totals->taxBasisCents);
        static::assertSame(413, $totals->taxTotalCents);
        static::assertSame(2905, $totals->grandTotalCents);
        static::assertSame(0, $totals->roundingCents);
        static::assertSame(2905, $totals->duePayableCents);

        static::assertCount(2, $totals->breakdown);
        [$reduced, $standard] = $totals->breakdown;
        static::assertSame([TaxCategory::STANDARD, 19.0, 1992, 378], [$standard->category, $standard->rate, $standard->basisCents, $standard->taxCents]);
        static::assertSame([TaxCategory::STANDARD, 7.0, 500, 35], [$reduced->category, $reduced->rate, $reduced->basisCents, $reduced->taxCents]);
    }

    public function testDifferenceToTheShopTotalBecomesRoundingAmount(): void
    {
        // Three positions of 0.99 gross (19 %): the shop rounds the net amount per position (0.83 each),
        // EN 16931 calculates the tax per rate: 2.49 x 19 % = 0.4731 -> 0.47, total 2.96 instead of 2.97.
        $line = new InvoiceLine('Aufkleber', 1.0, 0.8319, 83, TaxCategory::STANDARD, 19.0);
        $invoice = new Invoice(
            format: Invoice::FORMAT_EN16931,
            typeCode: Invoice::TYPE_INVOICE,
            number: '1',
            issueDate: new DateTimeImmutable('2027-01-01'),
            currency: 'EUR',
            seller: SampleInvoices::seller(),
            buyer: SampleInvoices::buyer(),
            lines: [$line, $line, $line],
            expectedPayableCents: 297,
        );

        $totals = (new InvoiceCalculator())->calculate($invoice);

        static::assertSame(249, $totals->taxBasisCents);
        static::assertSame(47, $totals->taxTotalCents);
        static::assertSame(296, $totals->grandTotalCents);
        static::assertSame(1, $totals->roundingCents);
        static::assertSame(297, $totals->duePayableCents);
    }

    /**
     * With the tax of every line as on the document there is nothing to round: PDF, DATEV and e-invoice name the same tax.
     */
    public function testTaxOfTheDocumentIsNotCalculatedAgain(): void
    {
        $invoice = SampleInvoices::storedTax();
        $totals = (new InvoiceCalculator())->calculate($invoice);

        static::assertSame([249, 48, 297, 0, 297], [$totals->taxBasisCents, $totals->taxTotalCents, $totals->grandTotalCents, $totals->roundingCents, $totals->duePayableCents]);
        static::assertSame([], (new InvoiceChecker())->check($invoice));
    }

    public function testTaxFreeCategoriesHaveNoTax(): void
    {
        $totals = (new InvoiceCalculator())->calculate(SampleInvoices::taxFree(TaxCategory::INTRA_COMMUNITY, 'AT', 'ATU12345678'));

        static::assertSame(0, $totals->taxTotalCents);
        static::assertSame(16470, $totals->grandTotalCents);
        static::assertCount(1, $totals->breakdown);
        static::assertSame(TaxCategory::INTRA_COMMUNITY, $totals->breakdown[0]->category);
    }

    public function testTaxTotalInEuroWithTheCurrencyFactorOfTheOrder(): void
    {
        $totals = (new InvoiceCalculator())->calculate(SampleInvoices::foreignCurrency(Invoice::FORMAT_XRECHNUNG));

        static::assertSame(1900, $totals->taxTotalCents);
        // 19.00 / 1.0825 = 17.5520...
        static::assertSame(1755, $totals->taxTotalInTaxCurrencyCents);
        static::assertNull((new InvoiceCalculator())->calculate(SampleInvoices::domestic(Invoice::FORMAT_XRECHNUNG))->taxTotalInTaxCurrencyCents);
    }

    public function testPaidAmountIsSubtractedFromTheAmountDue(): void
    {
        $totals = (new InvoiceCalculator())->calculate(SampleInvoices::paid());

        static::assertSame(5950, $totals->grandTotalCents);
        static::assertSame(5950, $totals->paidCents);
        static::assertSame(0, $totals->duePayableCents);
    }

    public function testReverseChargeHasNoTax(): void
    {
        $totals = (new InvoiceCalculator())->calculate(SampleInvoices::reverseCharge(Invoice::FORMAT_XRECHNUNG));

        static::assertSame(380, $totals->taxTotalCents);
        static::assertSame(902380, $totals->duePayableCents);
        $categories = array_map(static fn ($row): array => [$row->category, $row->basisCents, $row->taxCents], $totals->breakdown);
        static::assertContains([TaxCategory::REVERSE_CHARGE, 900000, 0], $categories);
    }
}
