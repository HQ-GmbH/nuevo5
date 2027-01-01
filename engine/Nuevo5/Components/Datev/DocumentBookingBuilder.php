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
use Nuevo5\Math\Rounding;
use Shopware\Bundle\CartBundle\CartPositionsMode;

/**
 * Turns a document of the shop into the bookings of a DATEV booking batch. Works on plain data, so it can be tested
 * without a database.
 *
 * - Tax treatment as in the e-invoice (R3, {@see OrderInvoiceMapper}): tax-free orders are intra-community supplies
 *   (EU country of the billing address), exports (outside the EU) or exempt (country of the seller); reverse charge
 *   with the settings of the e-invoice. Taxed positions are "domestic", or "oss" if the order goes to another EU
 *   country (shipping address) for which the shop has tax rules, i.e. charges the tax of that country.
 * - The tax is calculated per tax category and rate as EN 16931 requires (as in the e-invoice) and spread over
 *   goods, shipping costs and discounts of that rate by their share, so the bookings add up to the tax of the
 *   document. One booking per account, tax key and rate: gross amount, customer account against the account of the
 *   slot ({@see AccountSlots}). Automatic accounts get no tax key. If the document has its own positions
 *   (DatevDocument::$storedPositions), the tax is the one of these positions, as printed on the document, so several
 *   cancellations or credit notes of an invoice add up to it.
 * - Invoices debit the customer ("S"), credit notes and cancellation invoices credit him ("H"). Discounts and
 *   redeemed vouchers have the opposite sign. Multi-purpose vouchers (and single-purpose vouchers, whose turnover was
 *   taxed when they were sold) are a means of payment: no tax, booked against the voucher account.
 * - Differences of a few cents between the stored amount of the document and the bookings are booked to the
 *   accounts for rounding differences; larger ones are errors (the order was probably changed after the document).
 * - Foreign currency: amount in the currency of the order, rate (field 4) = currency factor of the order (1 EUR =
 *   factor units) and base amount in EUR.
 */
final class DocumentBookingBuilder
{
    /**
     * Largest difference to the stored amount of the document that is booked as rounding difference.
     */
    public const ROUNDING_TOLERANCE_CENTS = 10;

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
                if ($kind !== null && $rate > 0) {
                    $warnings[] = sprintf('Gutschein „%s“ ist als Zahlungsmittel eingestellt, wurde im Shop aber mit %s %% Steuer berechnet; gebucht als Rabatt. Den Gutschein im Shop ohne Steuer anlegen.', $code, AccountSlots::rate($rate));
                    $kind = null;
                }
                if ($kind !== null) {
                    $vouchers[] = ['slot' => 'voucher.' . $kind, 'net' => $net, 'code' => $code];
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
            $tax = $stored ? (int) Rounding::round((float) ($position['amount'] ?? 0) * 100) - $net : 0;
            $partKey = $purpose . '|' . $case . '|' . $country;
            $taxGroups[$taxKey]['parts'][$partKey] ??= ['purpose' => $purpose, 'case' => $case, 'country' => $country, 'net' => 0, 'tax' => 0];
            $taxGroups[$taxKey]['parts'][$partKey]['net'] += $net;
            $taxGroups[$taxKey]['parts'][$partKey]['tax'] += $tax;
        }

        // Signed gross per booking (positive = the customer owes it on an invoice)
        $lines = [];
        $total = 0;
        foreach ($taxGroups as $group) {
            $shares = match (true) {
                !TaxCategory::hasTax($group['category']) => array_fill(0, \count($group['parts']), 0),
                $stored => array_column(array_values($group['parts']), 'tax'),
                default => self::spread((int) Rounding::round($group['net'] * $group['rate'] / 100), array_map(static fn (array $part): int => $part['net'], array_values($group['parts']))),
            };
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

        // Stored amount of the document against the bookings
        $difference = $document->amountCents - $total;
        $netTotal = array_sum(array_map(static fn (array $line): int => $line['net'], $lines));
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
            $lines[] = ['purpose' => $difference > 0 ? 'rounding.income' : 'rounding.expense', 'case' => '', 'country' => '', 'rate' => 0.0, 'net' => $difference, 'tax' => 0, 'gross' => $difference];
            $warnings[] = sprintf('Rundungsdifferenz von %s zum Betrag des Belegs gebucht.', ExtfFormat::amount(abs($difference)));
        }
        if ($lines === []) {
            $errors[] = 'Beleg ohne Beträge.';
        }

        [$rate, $currencyErrors] = $this->currencyRate($document);
        $errors = array_merge($errors, $currencyErrors);
        $vatId = self::vatId($document->vatId);
        $prefix = self::PREFIX[$document->type] ?? 'RE';
        $text = ExtfFormat::cleanText(sprintf('%s %s %s', $prefix, $document->number, $document->customerName));

        // One booking per account, tax key, case, country and rate; amounts of the same account are added up
        $groups = [];
        $missing = [];
        foreach ($lines as $line) {
            $chain = \in_array($line['purpose'], AccountSlots::SINGLE, true)
                ? [$line['purpose']]
                : AccountSlots::chain($line['purpose'], $line['case'], $line['rate'], $line['country']);
            $account = $settings->account($chain);
            if ($account === null) {
                $missing[$chain[0]] = $this->describe($line['purpose'], $line['case'], $line['rate'], $line['country'], $chain[0]);
                continue;
            }
            $key = implode('|', [$account['account'], $account['taxKey'], $line['case'], $line['country'], AccountSlots::rate($line['rate'])]);
            $groups[$key] ??= ['account' => $account, 'case' => $line['case'], 'country' => $line['country'], 'rate' => $line['rate'], 'gross' => 0, 'net' => 0, 'tax' => 0];
            $groups[$key]['gross'] += $line['gross'];
            $groups[$key]['net'] += $line['net'];
            $groups[$key]['tax'] += $line['tax'];
        }

        $bookings = [];
        $details = [];
        foreach ($groups as $group) {
            if ($group['gross'] === 0) {
                continue;
            }
            $account = $group['account'];
            // On an invoice the customer is debited for positive amounts; credit notes are the other way round
            $debit = ($group['gross'] > 0) !== $document->isCredit();
            $amount = abs($group['gross']);
            $euCountry = match ($group['case']) {
                AccountSlots::CASE_OSS => $group['country'],
                AccountSlots::CASE_INTRA_COMMUNITY, AccountSlots::CASE_REVERSE_CHARGE_EU => $vatId,
                default => '',
            };
            $booking = new Booking(
                $amount,
                $debit ? Booking::DEBIT : Booking::CREDIT,
                $document->currency,
                $debtor,
                $account['account'],
                $account['taxKey'],
                $document->date,
                $number,
                $text,
                $rate,
                $rate !== null ? (int) Rounding::round($amount / $rate) : null,
                $euCountry,
                $group['case'] === AccountSlots::CASE_OSS ? $group['rate'] : null,
                $settings->serviceDate ? $document->orderDate : null,
            );
            $bookings[] = $booking;
            $sign = $group['gross'] > 0 ? 1 : -1;
            $details[] = ['slot' => $account['slot'], 'case' => $group['case'], 'rate' => $group['rate'], 'net' => $sign * $group['net'], 'tax' => $sign * $group['tax']];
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

        return new DocumentResult($bookings, $details, array_values(array_unique($errors)), array_values(array_unique($warnings)));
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
