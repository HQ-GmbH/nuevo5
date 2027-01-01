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

namespace Shopware\Tests\Unit\Components\Datev;

use Nuevo5\Components\Datev\AccountSlots;
use Nuevo5\Components\Datev\DatevDocument;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DocumentBookingBuilder;
use Nuevo5\Components\EInvoice\EInvoiceSettings;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;
use Nuevo5\Components\EInvoice\TaxCategory;
use Nuevo5\Math\Rounding;
use Shopware\Bundle\CartBundle\CartPositionsMode;

/**
 * Reference for DocumentBookingBuilderTest: the amounts per account as the export calculated them until it got one
 * booking per position (positions summed up per account, tax key, case, country and rate).
 */
final class SummedBookings
{
    /**
     * @param list<string> $ossCountries
     *
     * @return array<string, array{gross: int, net: int, tax: int, base: int}> signed cents (positive: the customer owes
     *                                                                         it on an invoice), base in EUR
     */
    public function of(DatevDocument $document, DatevSettings $settings, EInvoiceSettings $taxSettings, array $ossCountries): array
    {
        [$orderCategory] = (new OrderInvoiceMapper())->taxFreeCategory($document->taxFree, $document->billingCountry, $taxSettings);
        $sellerCountry = strtoupper($taxSettings->sellerCountry);

        // Net per tax category and rate (for the tax) and per booking group within it
        $taxGroups = [];
        $vouchers = [];
        foreach ($document->positions as $position) {
            if ((float) ($position['quantity'] ?? 1) === 0.0) {
                continue;
            }
            $net = (int) Rounding::round((float) ($position['amount_netto'] ?? 0) * 100);
            if ($net === 0) {
                continue;
            }
            $rate = $orderCategory === null ? (float) ($position['tax'] ?? 0) : 0.0;
            $category = OrderInvoiceMapper::positionCategory($orderCategory, $position, $rate, $taxSettings);
            $modus = (int) ($position['modus'] ?? CartPositionsMode::PRODUCT);
            $code = trim((string) ($position['articleordernumber'] ?? ''));

            if ($modus === CartPositionsMode::VOUCHER) {
                $kind = $this->voucherKind($code, $rate, $settings);
                if ($kind !== null && $rate === 0.0) {
                    $vouchers[] = ['slot' => 'voucher.' . $kind, 'net' => $net];
                    continue;
                }
            }

            $purpose = match (true) {
                (bool) ($position['shipping'] ?? false) => 'shipping',
                $net < 0 || \in_array($modus, [CartPositionsMode::VOUCHER, CartPositionsMode::CUSTOMER_GROUP_DISCOUNT, CartPositionsMode::SWAG_BUNDLE_DISCOUNT], true) => 'discount',
                default => 'revenue',
            };
            $case = $this->caseOf($category, $rate, $document, $sellerCountry, $ossCountries);
            $country = $case === AccountSlots::CASE_OSS ? $document->shippingCountry : '';
            if ($document->type === DatevDocument::TYPE_CREDIT && $settings->creditNotes === DatevSettings::CREDIT_NOTES_REDUCTION) {
                $purpose = 'credit';
            }

            $taxKey = $category . '|' . AccountSlots::rate($rate);
            $taxGroups[$taxKey] ??= ['category' => $category, 'rate' => $rate, 'net' => 0, 'parts' => []];
            $taxGroups[$taxKey]['net'] += $net;
            $partKey = $purpose . '|' . $case . '|' . $country;
            $taxGroups[$taxKey]['parts'][$partKey] ??= ['purpose' => $purpose, 'case' => $case, 'country' => $country, 'net' => 0];
            $taxGroups[$taxKey]['parts'][$partKey]['net'] += $net;
        }

        // Signed gross per booking (positive = the customer owes it on an invoice)
        $lines = [];
        $total = 0;
        foreach ($taxGroups as $group) {
            $tax = TaxCategory::hasTax($group['category']) ? (int) Rounding::round($group['net'] * $group['rate'] / 100) : 0;
            $shares = DocumentBookingBuilder::spread($tax, array_map(static fn (array $part): int => $part['net'], array_values($group['parts'])));
            foreach (array_values($group['parts']) as $index => $part) {
                $gross = $part['net'] + $shares[$index];
                $total += $gross;
                $lines[] = ['purpose' => $part['purpose'], 'case' => $part['case'], 'country' => $part['country'], 'rate' => $group['rate'], 'net' => $part['net'], 'tax' => $shares[$index], 'gross' => $gross];
            }
        }
        foreach ($vouchers as $voucher) {
            $total += $voucher['net'];
            $lines[] = ['purpose' => $voucher['slot'], 'case' => '', 'country' => '', 'rate' => 0.0, 'net' => $voucher['net'], 'tax' => 0, 'gross' => $voucher['net']];
        }

        $difference = $document->amountCents - $total;
        $netTotal = array_sum(array_column($lines, 'net'));
        if ($difference !== 0 && ($document->taxFree || $document->amountCents !== $netTotal) && abs($difference) <= DocumentBookingBuilder::ROUNDING_TOLERANCE_CENTS) {
            $lines[] = ['purpose' => $difference > 0 ? 'rounding.income' : 'rounding.expense', 'case' => '', 'country' => '', 'rate' => 0.0, 'net' => $difference, 'tax' => 0, 'gross' => $difference];
        }

        $groups = [];
        foreach ($lines as $line) {
            $account = $settings->account(\in_array($line['purpose'], AccountSlots::SINGLE, true)
                ? [$line['purpose']]
                : AccountSlots::chain($line['purpose'], $line['case'], $line['rate'], $line['country'])) ?? ['account' => '', 'taxKey' => ''];
            $key = self::key($account['account'], $account['taxKey'], $line['case'], $line['country'], $line['rate']);
            $groups[$key] ??= ['gross' => 0, 'net' => 0, 'tax' => 0, 'base' => 0];
            $groups[$key]['gross'] += $line['gross'];
            $groups[$key]['net'] += $line['net'];
            $groups[$key]['tax'] += $line['tax'];
        }
        foreach ($groups as $key => $group) {
            $groups[$key]['base'] = ($group['gross'] <=> 0) * (int) Rounding::round(abs($group['gross']) / $document->currencyFactor);
        }

        return $groups;
    }

    public static function key(string $account, string $taxKey, string $case, string $country, float $rate): string
    {
        return implode('|', [$account, $taxKey, $case, $country, AccountSlots::rate($rate)]);
    }

    /**
     * Case of a booking (see AccountSlots).
     *
     * @param list<string> $ossCountries
     */
    private function caseOf(string $category, float $rate, DatevDocument $document, string $sellerCountry, array $ossCountries): string
    {
        return match ($category) {
            TaxCategory::INTRA_COMMUNITY => AccountSlots::CASE_INTRA_COMMUNITY,
            TaxCategory::EXPORT => AccountSlots::CASE_EXPORT,
            TaxCategory::EXEMPT => AccountSlots::CASE_EXEMPT,
            TaxCategory::REVERSE_CHARGE => $document->billingCountry === $sellerCountry
                ? AccountSlots::CASE_REVERSE_CHARGE_DOMESTIC
                : AccountSlots::CASE_REVERSE_CHARGE_EU,
            default => $rate > 0 && $document->shippingCountry !== $sellerCountry
                && \in_array($document->shippingCountry, OrderInvoiceMapper::EU_COUNTRIES, true)
                && \in_array($document->shippingCountry, $ossCountries, true)
                ? AccountSlots::CASE_OSS
                : AccountSlots::CASE_DOMESTIC,
        };
    }

    private function voucherKind(string $code, float $rate, DatevSettings $settings): ?string
    {
        if ($code !== '' && \in_array($code, $settings->multiPurposeVouchers, true)) {
            return 'multiPurpose';
        }
        if ($code !== '' && \in_array($code, $settings->singlePurposeVouchers, true)) {
            return 'singlePurpose';
        }

        return $settings->taxFreeVouchersMultiPurpose && $rate === 0.0 ? 'multiPurpose' : null;
    }
}
