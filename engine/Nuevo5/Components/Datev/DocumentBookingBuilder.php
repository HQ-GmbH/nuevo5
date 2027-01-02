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

namespace Nuevo5\Components\Datev;

use Nuevo5\Components\Datev\Extf\Booking;
use Nuevo5\Components\Datev\Extf\ExtfFormat;
use Nuevo5\Components\EInvoice\EInvoiceSettings;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;
use Nuevo5\Components\EInvoice\TaxCategory;
use Nuevo5\Components\Voucher\VoucherType;
use Nuevo5\Math\Rounding;
use Shopware\Bundle\CartBundle\CartPositionsMode;

/**
 * Turns a document of the shop into the bookings of a DATEV booking batch. Works on plain data, so it can be tested
 * without a database.
 *
 * - Tax treatment as in the e-invoice (R3, {@see OrderInvoiceMapper}): tax-free orders are intra-community supplies
 *   (EU country of the billing address), exports (outside the EU) or exempt (country of the seller); reverse charge
 *   with the settings of the e-invoice. Taxed positions are "domestic", or "oss" if the order goes to another EU
 *   country (shipping address) for which the shop has tax rules, i.e. charges the tax of that country. The country is the one
 *   stored with the document (DatevDocument::$taxCountry), so later changes of address or tax rules do not matter.
 * - One booking per position of the document (goods, shipping costs, discounts, surcharges, vouchers), never summed
 *   up, also if account and rate are the same: gross amount, customer account against the account of the slot
 *   ({@see AccountSlots}). Automatic accounts get no tax key. Positions of 0.00 cannot be booked in DATEV; they are
 *   in DocumentResult::$positions with "booked" false.
 * - The tax of a position is the one stored with the document (DatevDocument::$storedPositions): its gross minus its
 *   net amount, nothing is calculated again. So the bookings are those of the document, and several cancellations or
 *   credit notes of an invoice add up to it.
 * - Only for documents from before their positions were stored whose order does not have their amount any more, the tax is calculated per tax category and rate as EN
 *   16931 requires (as in the e-invoice), spread over goods, shipping costs and discounts of that rate by their share
 *   and within these over the positions, so the bookings add up to the tax of the document.
 * - Invoices debit the customer ("S"), credit notes and cancellation invoices credit him ("H"). Discounts and
 *   redeemed vouchers have the opposite sign. Multi-purpose vouchers (and single-purpose vouchers, whose turnover was
 *   taxed when they were sold) are a means of payment: no tax, booked against the voucher account. A discount promotion
 *   ({@see VoucherType::Discount}, stored with the order) is always a discount, whatever its rate and the settings say.
 * - Differences of a few cents between the stored amount of the document and the bookings are booked to the
 *   accounts for rounding differences; larger ones are errors (the order was probably changed after the document).
 * - Foreign currency: amount in the currency of the order, rate (field 4) = currency factor of the order (1 EUR =
 *   factor units) and base amount in EUR, rounded per account and spread over its positions. A position worth less than
 *   half a cent gets a whole cent from another position, as DATEV accepts no base amount of 0.00; the sum of the document
 *   stays the same. If no position can give one, it is not booked, with a warning. The cancellation or credit note that
 *   corrects the last part of a position takes what is left of its base amount, so that invoice and corrections add up to
 *   0.00 EUR as well.
 */
final class DocumentBookingBuilder
{
    /**
     * Largest difference to the stored amount of the document that is booked as rounding difference.
     */
    public const ROUNDING_TOLERANCE_CENTS = 10;

    /**
     * Largest difference between the tax a part of a document gets by its share and the tax of its net amount. Larger
     * ones only arise if goods and discounts of a rate nearly cancel each other out; see taxOfParts().
     */
    private const SHARE_TOLERANCE_CENTS = 2;

    private const PREFIX = [
        DatevDocument::TYPE_INVOICE => 'RE',
        DatevDocument::TYPE_CREDIT => 'GS',
        DatevDocument::TYPE_CANCELLATION => 'SR',
    ];

    private const CASE_NAMES = [
        AccountSlots::CASE_DOMESTIC => 'Inland',
        AccountSlots::CASE_OSS => 'EU-Fernverkauf (OSS)',
        AccountSlots::CASE_INTRA_COMMUNITY => 'innergemeinschaftliche Lieferung',
        AccountSlots::CASE_EXPORT => 'Ausfuhr/Drittland',
        AccountSlots::CASE_EXEMPT => 'steuerfrei Inland',
        AccountSlots::CASE_REVERSE_CHARGE_EU => 'Reverse Charge EU',
        AccountSlots::CASE_REVERSE_CHARGE_DOMESTIC => 'Reverse Charge Inland',
    ];

    private const PURPOSE_NAMES = [
        'revenue' => 'Erlöse',
        'shipping' => 'Versandkosten',
        'discount' => 'Rabatte',
        'credit' => 'Gutschriften',
    ];

    public function __construct(private readonly OrderInvoiceMapper $mapper = new OrderInvoiceMapper())
    {
    }

    /**
     * @param list<string> $ossCountries EU countries for which the shop has tax rules (destination country tax)
     */
    public function build(DatevDocument $document, DatevSettings $settings, EInvoiceSettings $taxSettings, array $ossCountries): DocumentResult
    {
        $open = [];
        foreach ($document->preceding as $index => $preceding) {
            $result = $this->bookings($preceding, $settings, $taxSettings, $ossCountries, $open);
            if ($result->errors !== []) {
                $open = [];
                break;
            }
            $open = self::openBases($open, $result, $index === 0);
        }

        return $this->bookings($document, $settings, $taxSettings, $ossCountries, $open);
    }

    /**
     * Customer account of a document by the settings.
     *
     * @param list<string> $errors
     */
    public function debtor(DatevDocument $document, DatevSettings $settings, array &$errors): string
    {
        $length = $settings->accountLength + 1;
        if ($settings->debtorMode === DatevSettings::DEBTORS_PER_CUSTOMER) {
            $from = (int) $settings->debtorFrom;
            $to = (int) $settings->debtorTo;
            $number = trim($document->customerNumber);
            if ($settings->debtorSource === DatevSettings::DEBTOR_SOURCE_CUSTOMER_NUMBER && preg_match('/^[1-9][0-9]*$/', $number) === 1
                && \strlen($number) === $length && (int) $number >= $from && (int) $number <= $to) {
                return $number;
            }
            $account = $from + $document->customerId;
            if ($document->customerId > 0 && $account <= $to && \strlen((string) $account) === $length) {
                return (string) $account;
            }
            $errors[] = sprintf('Kein Debitorenkonto für Kunde %s: Kundennummer bzw. Kunden-ID passt nicht in den Debitorenbereich %s–%s.', $number !== '' ? $number : (string) $document->customerId, $settings->debtorFrom, $settings->debtorTo);

            return '';
        }

        $account = $settings->debtorsByCountry[$document->billingCountry]
            ?? $settings->debtorsByCustomerGroup[$document->customerGroup]
            ?? $settings->collectiveDebtor;
        if ($account === '') {
            $errors[] = 'Sammeldebitor fehlt. Bitte in den DATEV-Einstellungen eintragen.';
        }

        return $account;
    }

    /**
     * Splits $total over $weights in proportion, so that the parts add up exactly (largest remainder).
     *
     * @param list<int> $weights
     *
     * @return list<int>
     */
    public static function spread(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        if ($weights === [] || $sum === 0) {
            return array_fill(0, \count($weights), 0);
        }
        $parts = [];
        $remainders = [];
        foreach ($weights as $index => $weight) {
            $exact = $total * $weight / $sum;
            $parts[$index] = (int) floor($exact);
            $remainders[$index] = $exact - $parts[$index];
        }
        $left = $total - array_sum($parts);
        arsort($remainders);
        foreach (array_keys($remainders) as $index) {
            if ($left <= 0) {
                break;
            }
            ++$parts[$index];
            --$left;
        }

        return array_values($parts);
    }

    /**
     * Splits $total into whole cents next to the exact parts, so that they add up exactly: rounded down, the cents left
     * over go to the largest remainders. $total may differ from the sum of the exact parts by some cents.
     *
     * @param list<float> $exact
     *
     * @return list<int>
     */
    public static function apportion(int $total, array $exact): array
    {
        $parts = [];
        $remainders = [];
        foreach ($exact as $index => $value) {
            $value = round($value, 6);
            $parts[$index] = (int) floor($value);
            $remainders[$index] = $value - $parts[$index];
        }
        $left = $total - array_sum($parts);
        if ($parts === [] || $left === 0) {
            return array_values($parts);
        }
        // Too much (only if $total is below the exact sum): taken from the smallest remainder, there the largest amount
        $order = array_keys($parts);
        usort($order, static fn (int $a, int $b): int => $left > 0
            ? [$remainders[$b], $a] <=> [$remainders[$a], $b]
            : [$remainders[$a], abs($exact[$b]), $a] <=> [$remainders[$b], abs($exact[$a]), $b]);
        for ($i = 0; $left !== 0; ++$i) {
            $step = $left <=> 0;
            $parts[$order[$i % \count($order)]] += $step;
            $left -= $step;
        }

        return array_values($parts);
    }

    /**
     * What is left of the positions of an invoice after another document: amount and base amount in cents, signed as on
     * the invoice.
     *
     * @param array<int, array{amount: int, base: int}> $open by number of the position on the invoice
     *
     * @return array<int, array{amount: int, base: int}>
     */
    private static function openBases(array $open, DocumentResult $result, bool $isInvoice): array
    {
        $bases = [];
        foreach ($result->details as $index => $detail) {
            $base = (int) $result->bookings[$index]->baseAmountCents;
            $bases[$detail['position'] ?? 0] = $detail['gross'] < 0 ? -$base : $base;
        }
        foreach ($result->positions as $position) {
            $number = $isInvoice ? $position['position'] : $position['invoicePosition'];
            if ($number === null) {
                continue;
            }
            $open[$number] ??= ['amount' => 0, 'base' => 0];
            $sign = $isInvoice ? 1 : -1;
            $open[$number]['amount'] += $sign * $position['gross'];
            $open[$number]['base'] += $sign * ($bases[$position['position'] ?? 0] ?? 0);
        }

        return $open;
    }

    /**
     * @param list<string>                              $ossCountries
     * @param array<int, array{amount: int, base: int}> $open         {@see self::openBases()}
     */
    private function bookings(DatevDocument $document, DatevSettings $settings, EInvoiceSettings $taxSettings, array $ossCountries, array $open): DocumentResult
    {
        $errors = [];
        $warnings = [];
        $number = ExtfFormat::cleanNumber($document->number);
        if ($number === '') {
            $errors[] = 'Beleg ohne Nummer.';
        }
        if ($document->type === DatevDocument::TYPE_CANCELLATION && $document->sharesInvoiceNumber) {
            $warnings[] = 'Stornorechnung ohne eigene Nummer (gleiche Nummer wie die Rechnung).';
        }

        $debtor = $this->debtor($document, $settings, $errors);
        [$orderCategory] = $this->mapper->taxFreeCategory($document->taxFree, $document->billingCountry, $taxSettings);
        $sellerCountry = strtoupper($taxSettings->sellerCountry);

        $stored = $document->storedPositions;

        // Positions of the document; for old documents, net per tax category and rate (for the tax) and per part of it
        $lines = [];
        $taxGroups = [];
        foreach (array_values($document->positions) as $index => $position) {
            $quantity = (float) ($position['quantity'] ?? 1);
            $net = $quantity === 0.0 ? 0 : (int) Rounding::round((float) ($position['amount_netto'] ?? 0) * 100);
            $rate = $orderCategory === null ? (float) ($position['tax'] ?? 0) : 0.0;
            $modus = (int) ($position['modus'] ?? CartPositionsMode::PRODUCT);
            $code = trim((string) ($position['articleordernumber'] ?? ''));
            $tax = $stored && $quantity !== 0.0 ? (int) Rounding::round((float) ($position['amount'] ?? 0) * 100) - $net : 0;
            $line = ['purpose' => '', 'case' => '', 'country' => '', 'rate' => $rate, 'net' => $net, 'tax' => $tax, 'position' => (int) ($position['position'] ?? $index + 1), 'invoicePosition' => isset($position['invoicePosition']) ? (int) $position['invoicePosition'] : null, 'code' => $code, 'name' => self::name($position['name'] ?? ''), 'quantity' => $quantity];
            if ($net === 0 && $tax === 0) {
                $lines[$index] = $line;
                continue;
            }
            $category = OrderInvoiceMapper::positionCategory($orderCategory, $position, $rate, $taxSettings);
            if (!TaxCategory::hasTax($category)) {
                // A tax that was charged nevertheless shows as difference to the amount of the document
                $line['tax'] = 0;
            }

            if ($modus === CartPositionsMode::VOUCHER) {
                $kind = $this->voucherKind($code, $rate, $settings);
                if (VoucherType::ofStored($position['voucher_type'] ?? null) === VoucherType::Discount) {
                    if (\in_array($code, [...$settings->multiPurposeVouchers, ...$settings->singlePurposeVouchers], true)) {
                        $warnings[] = sprintf('„%s“ steht in den DATEV-Einstellungen als Gutschein, ist aber eine Rabattaktion; gebucht als Rabatt. Die Bestellnummer dort entfernen.', $code);
                    }
                    $kind = null;
                } elseif ($kind !== null && $rate > 0) {
                    $warnings[] = sprintf('Gutschein „%s“ ist als Zahlungsmittel eingestellt, wurde im Shop aber mit %s %% Steuer berechnet; gebucht als Rabatt. Den Gutschein im Shop ohne Steuer anlegen.', $code, AccountSlots::rate($rate));
                    $kind = null;
                }
                if ($kind !== null) {
                    $lines[$index] = ['purpose' => 'voucher.' . $kind, 'rate' => 0.0] + $line;
                    continue;
                }
            }

            $purpose = match (true) {
                (bool) ($position['shipping'] ?? false) => 'shipping',
                $net + $tax < 0 || \in_array($modus, [CartPositionsMode::VOUCHER, CartPositionsMode::CUSTOMER_GROUP_DISCOUNT, CartPositionsMode::SWAG_BUNDLE_DISCOUNT], true) => 'discount',
                default => 'revenue',
            };
            $case = $this->caseOf($category, $rate, $document, $sellerCountry, $ossCountries);
            $country = $case === AccountSlots::CASE_OSS ? ($document->taxCountry ?? $document->shippingCountry) : '';
            if ($document->type === DatevDocument::TYPE_CREDIT && $settings->creditNotes === DatevSettings::CREDIT_NOTES_REDUCTION) {
                $purpose = 'credit';
            }

            $lines[$index] = ['purpose' => $purpose, 'case' => $case, 'country' => $country] + $line;
            if ($stored) {
                continue;
            }
            $taxKey = $category . '|' . AccountSlots::rate($rate);
            $taxGroups[$taxKey] ??= ['category' => $category, 'rate' => $rate, 'parts' => []];
            $taxGroups[$taxKey]['parts'][$purpose . '|' . $case . '|' . $country][$index] = $net;
        }

        $taxes = [];
        foreach ($taxGroups as $group) {
            if (!TaxCategory::hasTax($group['category'])) {
                continue;
            }
            $parts = array_values($group['parts']);
            foreach (self::taxOfParts(array_map(array_sum(...), $parts), $group['rate']) as $part => $tax) {
                $nets = $parts[$part];
                $shares = self::apportion($tax, array_map(static fn (int $net): float => $net * $group['rate'] / 100, array_values($nets)));
                foreach (array_keys($nets) as $i => $index) {
                    $taxes[$index] = $shares[$i];
                }
            }
        }
        foreach ($taxes as $index => $tax) {
            $lines[$index] = ['tax' => $tax] + $lines[$index];
        }
        // Without an amount: nothing to book, but reported
        $empty = $lines !== [] && $document->amountCents === 0 && array_filter($lines, static fn (array $line): bool => $line['net'] !== 0 || $line['tax'] !== 0) === [];
        $netTotal = array_sum(array_column($lines, 'net'));
        $total = $netTotal + array_sum(array_column($lines, 'tax'));

        // Stored amount of the document against the bookings
        $difference = $document->amountCents - $total;
        if ($difference !== 0 && !$document->taxFree && $document->amountCents === $netTotal) {
            // Document stored with the net amount (setting "netto" of the document)
            $difference = 0;
        }
        if (abs($difference) > self::ROUNDING_TOLERANCE_CENTS) {
            $errors[] = sprintf(
                'Betrag des Belegs (%s) weicht von den Positionen %s (%s) ab%s Mit Stornorechnung oder Gutschrift korrigieren oder in DATEV von Hand buchen.',
                ExtfFormat::amount($document->amountCents),
                $stored ? 'des Belegs' : 'der Bestellung',
                ExtfFormat::amount($total),
                $stored ? '.' : '; wurde die Bestellung nach dem Beleg geändert?'
            );
        } elseif ($difference !== 0) {
            $lines[] = ['purpose' => $difference > 0 ? 'rounding.income' : 'rounding.expense', 'case' => '', 'country' => '', 'rate' => 0.0, 'net' => $difference, 'tax' => 0, 'position' => null, 'invoicePosition' => null, 'code' => '', 'name' => 'Rundungsdifferenz', 'quantity' => 1.0];
            $warnings[] = sprintf('Rundungsdifferenz von %s zum Betrag des Belegs gebucht.', ExtfFormat::amount(abs($difference)));
        }
        if ($empty) {
            $warnings[] = 'Beleg über 0,00: keine Buchung, weil DATEV keine Buchung über 0,00 annimmt.';
        } elseif (array_filter($lines, static fn (array $line): bool => $line['net'] !== 0 || $line['tax'] !== 0) === []) {
            $errors[] = 'Beleg ohne Beträge.';
        }

        [$rate, $currencyErrors] = $this->currencyRate($document);
        $errors = array_merge($errors, $currencyErrors);
        $vatId = self::vatId($document->vatId);
        $prefix = self::PREFIX[$document->type] ?? 'RE';

        // Accounts of the positions; the base amount is rounded per account, tax key, case, country and rate
        $accounts = [];
        $groups = [];
        $amounts = [];
        $missing = [];
        foreach ($lines as $index => $line) {
            if ($line['net'] + $line['tax'] === 0) {
                continue;
            }
            $chain = \in_array($line['purpose'], AccountSlots::SINGLE, true)
                ? [$line['purpose']]
                : AccountSlots::chain($line['purpose'], $line['case'], $line['rate'], $line['country']);
            $account = $settings->account($chain);
            if ($account === null) {
                $missing[$chain[0]] = $this->describe($line['purpose'], $line['case'], $line['rate'], $line['country'], $chain[0]);
                continue;
            }
            $accounts[$index] = $account;
            $amounts[$index] = $line['net'] + $line['tax'];
            $groups[$index] = implode('|', [$account['account'], $account['taxKey'], $line['case'], $line['country'], AccountSlots::rate($line['rate'])]);
        }
        $baseAmounts = [];
        if ($rate !== null) {
            $baseAmounts = self::baseAmounts($amounts, $groups, $rate);
            foreach ($amounts as $index => $amount) {
                $left = $open[$lines[$index]['invoicePosition'] ?? 0] ?? null;
                // The last part of the position. 0 if the invoice has not booked it or its parts have used it up
                if ($left !== null && $left['amount'] === $amount && $left['base'] * $amount >= 0) {
                    $baseAmounts[$index] = $left['base'];
                }
            }
            $tooSmall = array_keys($baseAmounts, 0, true);
            if ($tooSmall !== []) {
                $accounts = array_diff_key($accounts, array_flip($tooSmall));
                $warnings[] = sprintf(
                    'Gegenwert unter 0,01 EUR, nicht gebucht (DATEV nimmt keinen Basisumsatz von 0,00 an): %s.',
                    implode(', ', array_map(static fn (int $index): string => $lines[$index]['position'] === null ? $lines[$index]['name'] : 'Position ' . $lines[$index]['position'], $tooSmall))
                );
            }
        }

        $bookings = [];
        $details = [];
        $positions = [];
        foreach ($lines as $index => $line) {
            $gross = $line['net'] + $line['tax'];
            $account = $accounts[$index] ?? null;
            $positions[] = [
                'position' => $line['position'], 'invoicePosition' => $line['invoicePosition'], 'code' => $line['code'], 'name' => $line['name'], 'quantity' => $line['quantity'],
                'net' => $line['net'], 'rate' => $line['rate'], 'tax' => $line['tax'], 'gross' => $gross,
                'account' => $account['account'] ?? '', 'booked' => $account !== null,
            ];
            if ($account === null) {
                continue;
            }
            // On an invoice the customer is debited for positive amounts; credit notes are the other way round
            $debit = ($gross > 0) !== $document->isCredit();
            $euCountry = match ($line['case']) {
                AccountSlots::CASE_OSS => $line['country'],
                AccountSlots::CASE_INTRA_COMMUNITY, AccountSlots::CASE_REVERSE_CHARGE_EU => $vatId,
                default => '',
            };
            $booking = new Booking(
                abs($gross),
                $debit ? Booking::DEBIT : Booking::CREDIT,
                $document->currency,
                $debtor,
                $account['account'],
                $account['taxKey'],
                $document->date,
                $number,
                ExtfFormat::cleanText(ExtfFormat::printable(implode(' ', [$prefix, $document->number, $line['code'], $line['name']]))),
                $rate,
                $rate !== null ? abs($baseAmounts[$index]) : null,
                $euCountry,
                $line['case'] === AccountSlots::CASE_OSS ? $line['rate'] : null,
                $settings->serviceDate ? $document->orderDate : null,
            );
            $bookings[] = $booking;
            $sign = $gross > 0 ? 1 : -1;
            $details[] = ['slot' => $account['slot'], 'case' => $line['case'], 'rate' => $line['rate'], 'net' => $sign * $line['net'], 'tax' => $sign * $line['tax'], 'gross' => $gross, 'position' => $line['position']];
            foreach (ExtfFormat::check($booking) as $message) {
                $errors[] = $message;
            }
            if (\strlen($account['account']) !== $settings->accountLength) {
                $errors[] = sprintf('Konto %s hat nicht die Sachkontenlänge %d (Einstellungen).', $account['account'], $settings->accountLength);
            }
        }
        foreach ($missing as $description) {
            $errors[] = sprintf('Konto fehlt: %s. Bitte in den DATEV-Einstellungen eintragen.', $description);
        }
        foreach ($lines as $line) {
            if ($line['case'] === AccountSlots::CASE_INTRA_COMMUNITY && $vatId === '') {
                $warnings[] = 'Innergemeinschaftliche Lieferung ohne USt-IdNr. des Kunden.';
                break;
            }
        }
        if ($settings->serviceDate) {
            $warnings[] = 'Leistungsdatum (Feld 115) gesetzt; Feld 116 „Datum Zuord. Steuerperiode“ füllt der Export nicht – vorher mit der Steuerberatung klären.';
        }

        if ($errors !== []) {
            // The document does not go into the export
            $positions = array_map(static fn (array $position): array => ['booked' => false] + $position, $positions);
        }

        return new DocumentResult($bookings, $details, array_values(array_unique($errors)), array_values(array_unique($warnings)), $positions);
    }

    /**
     * Tax of the parts of a tax rate (goods, shipping costs, discounts) in cents, adding up to the tax of the rate: by
     * the share of the net amounts. If these nearly cancel each other out (goods 100.00, voucher -100.00), the shares
     * say nothing (or the sum is 0); then by the tax of each net amount.
     *
     * @param list<int> $nets
     *
     * @return list<int>
     */
    private static function taxOfParts(array $nets, float $rate): array
    {
        $sum = array_sum($nets);
        $tax = (int) Rounding::round($sum * $rate / 100);
        $exact = array_map(static fn (int $net): float => $net * $rate / 100, $nets);
        $shares = self::spread($tax, $nets);
        foreach ($shares as $index => $share) {
            if ($sum === 0 || abs($share - $exact[$index]) > self::SHARE_TOLERANCE_CENTS) {
                return self::apportion($tax, $exact);
            }
        }

        return $shares;
    }

    /**
     * Amounts in EUR of the positions (signed cents), adding up to the rounded sum of each account. A position never gets
     * 0.00 as long as another one can give a cent, first of the same account, then of the whole document: DATEV needs a
     * base amount. The sum of the document does not change.
     *
     * @param array<int, int>    $amounts cents in the currency of the document, by line
     * @param array<int, string> $groups  account of each line, with tax key, case, country and rate
     *
     * @return array<int, int> 0 only if no position can give a cent
     */
    private static function baseAmounts(array $amounts, array $groups, float $rate): array
    {
        $base = [];
        foreach (array_unique($groups) as $group) {
            $own = array_intersect_key($amounts, array_flip(array_keys($groups, $group, true)));
            $base += array_combine(array_keys($own), self::apportion(
                (int) Rounding::round(array_sum($own) / $rate),
                array_map(static fn (int $amount): float => $amount / $rate, array_values($own))
            ));
        }
        foreach ($amounts as $index => $amount) {
            if ($base[$index] !== 0) {
                continue;
            }
            $sign = $amount <=> 0;
            $donor = null;
            foreach ($amounts as $other => $otherAmount) {
                // It keeps its sign and at least one cent
                if ($other === $index || ($base[$other] - $sign) * ($otherAmount <=> 0) <= 0) {
                    continue;
                }
                if ($donor === null || [$groups[$other] === $groups[$index], abs($base[$other])] > [$groups[$donor] === $groups[$index], abs($base[$donor])]) {
                    $donor = $other;
                }
            }
            if ($donor !== null) {
                $base[$index] = $sign;
                $base[$donor] -= $sign;
            }
        }
        ksort($base);

        return $base;
    }

    /**
     * Name of a position as plain text, as in the e-invoice: the document model of the shop delivers HTML entities.
     */
    private static function name(mixed $value): string
    {
        $text = html_entity_decode(strip_tags(\is_scalar($value) ? (string) $value : ''), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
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
            default => $rate > 0 && self::hasForeignTax($document, $sellerCountry, $ossCountries)
                ? AccountSlots::CASE_OSS
                : AccountSlots::CASE_DOMESTIC,
        };
    }

    /**
     * True if the document has the tax of the country it was delivered to: as stored with it, for older documents by the
     * tax rules the shop has now.
     *
     * @param list<string> $ossCountries
     */
    private static function hasForeignTax(DatevDocument $document, string $sellerCountry, array $ossCountries): bool
    {
        if ($document->taxCountry !== null) {
            return $document->taxCountry !== '' && $document->taxCountry !== $sellerCountry;
        }

        return $document->shippingCountry !== $sellerCountry
            && \in_array($document->shippingCountry, OrderInvoiceMapper::EU_COUNTRIES, true)
            && \in_array($document->shippingCountry, $ossCountries, true);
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

    /**
     * @return array{0: float|null, 1: list<string>}
     */
    private function currencyRate(DatevDocument $document): array
    {
        if ($document->currency === 'EUR') {
            return [null, []];
        }
        if ($document->baseCurrency !== 'EUR') {
            return [null, [sprintf('Standardwährung des Shops ist %s, nicht EUR; der Kurs zu EUR ist nicht bekannt.', $document->baseCurrency)]];
        }
        if ($document->currencyFactor <= 0) {
            return [null, [sprintf('Bestellung in %s ohne Währungsfaktor.', $document->currency)]];
        }

        return [$document->currencyFactor, []];
    }

    private function describe(string $purpose, string $case, float $rate, string $country, string $slot): string
    {
        if (\in_array($purpose, AccountSlots::SINGLE, true)) {
            return match ($purpose) {
                'voucher.multiPurpose' => 'Mehrzweckgutscheine',
                'voucher.singlePurpose' => 'Einzweckgutscheine (Einlösung)',
                'rounding.income' => 'Rundungsdifferenzen (Ertrag)',
                default => 'Rundungsdifferenzen (Aufwand)',
            };
        }
        $text = (self::PURPOSE_NAMES[$purpose] ?? $purpose) . ' ' . (self::CASE_NAMES[$case] ?? $case);
        if ($case === AccountSlots::CASE_DOMESTIC) {
            $text .= ' ' . AccountSlots::rate($rate) . ' %';
        }
        if ($country !== '') {
            $text .= ' ' . $country;
        }

        return $text . ' (' . $slot . ')';
    }

    private static function vatId(string $vatId): string
    {
        $vatId = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $vatId));

        return \strlen($vatId) <= 15 ? $vatId : '';
    }
}
