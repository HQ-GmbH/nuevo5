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

use Nuevo5\Math\Rounding;

/**
 * Totals and VAT breakdown according to the calculation rules of EN 16931, in cents:
 *
 * - BR-CO-10: sum of line net amounts; BR-CO-11: sum of allowances on document level
 * - BR-S-08 (and BR-Z-08, BR-E-08, BR-AE-08, BR-IC-08, BR-G-08): taxable amount per VAT category and rate
 *   = line net amounts - allowances of that category and rate
 * - BR-S-09: VAT per rate = taxable amount x rate, rounded commercially to two decimals. If the tax of every line is known,
 *   the VAT is its sum: the same tax as on the document, which may differ by some cents (InvoiceChecker limits that)
 * - BR-CO-13 to BR-CO-16: tax basis, VAT total, grand total, amount due (with rounding amount BT-114)
 */
final class InvoiceCalculator
{
    public function calculate(Invoice $invoice): InvoiceTotals
    {
        $groups = [];
        $lineTotal = 0;
        foreach ($invoice->lines as $line) {
            $lineTotal += $line->netAmountCents;
            $key = self::key($line->taxCategory, $line->taxRate);
            $groups[$key] ??= ['category' => $line->taxCategory, 'rate' => $line->taxRate, 'base' => 0, 'tax' => 0];
            $groups[$key]['base'] += $line->netAmountCents;
            $groups[$key]['tax'] = $groups[$key]['tax'] === null || $line->taxCents === null ? null : $groups[$key]['tax'] + $line->taxCents;
        }

        $allowanceTotal = 0;
        foreach ($invoice->allowances as $allowance) {
            $allowanceTotal += $allowance->amountCents;
            $key = self::key($allowance->taxCategory, $allowance->taxRate);
            $groups[$key] ??= ['category' => $allowance->taxCategory, 'rate' => $allowance->taxRate, 'base' => 0, 'tax' => 0];
            $groups[$key]['base'] -= $allowance->amountCents;
            $groups[$key]['tax'] = $groups[$key]['tax'] === null || $allowance->taxCents === null ? null : $groups[$key]['tax'] - $allowance->taxCents;
        }

        ksort($groups);
        $breakdown = [];
        $taxTotal = 0;
        foreach ($groups as $group) {
            $tax = TaxCategory::hasTax($group['category'])
                ? $group['tax'] ?? self::tax($group['base'], $group['rate'])
                : 0;
            $taxTotal += $tax;
            $breakdown[] = new TaxBreakdown($group['category'], $group['rate'], $group['base'], $tax);
        }

        $taxBasis = $lineTotal - $allowanceTotal;
        $grandTotal = $taxBasis + $taxTotal;
        $rounding = $invoice->expectedPayableCents === null ? 0 : $invoice->expectedPayableCents - $grandTotal;
        $taxInTaxCurrency = $invoice->taxCurrency !== '' && $invoice->taxCurrencyFactor > 0
            ? (int) Rounding::round($taxTotal / $invoice->taxCurrencyFactor)
            : null;

        return new InvoiceTotals(
            $lineTotal,
            $allowanceTotal,
            $taxBasis,
            $taxTotal,
            $grandTotal,
            $rounding,
            $grandTotal + $rounding - $invoice->paidCents,
            $breakdown,
            $taxInTaxCurrency,
            $invoice->paidCents
        );
    }

    /**
     * Tax of a taxable amount in cents by the rule of EN 16931.
     */
    public static function tax(int $baseCents, float $rate): int
    {
        return (int) Rounding::round($baseCents * $rate / 100);
    }

    private static function key(string $category, float $rate): string
    {
        return $category . '|' . sprintf('%07.2F', $rate);
    }
}
