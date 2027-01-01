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
 * Checks the data of an invoice before it is written, so the shop operator gets an understandable message
 * (German, with the number of the business rule) instead of an invalid e-invoice.
 *
 * This covers the mandatory fields that depend on the settings and the customer data. The complete rule sets of
 * EN 16931 and XRechnung (schematron) are checked in the CI with the KoSIT validator against sample invoices.
 */
final class InvoiceChecker
{
    /**
     * Largest accepted difference between the shop total and the EN 16931 total, per VAT breakdown row, without the
     * rounding that the lines explain themselves ({@see explainedRounding()})
     */
    private const MAX_ROUNDING_CENTS_PER_ROW = 2;

    /**
     * From this difference on, the tax of a rate is not accepted as rounded, even if the lines explain it
     */
    private const MAX_TAX_DIFFERENCE_CENTS = 100;

    public function __construct(private readonly InvoiceCalculator $calculator = new InvoiceCalculator())
    {
    }

    /**
     * @return list<string> problems; empty if the invoice can be written
     */
    public function check(Invoice $invoice): array
    {
        $errors = [];
        $xrechnung = $invoice->format === Invoice::FORMAT_XRECHNUNG;
        $seller = $invoice->seller;
        $buyer = $invoice->buyer;

        if (!\in_array($invoice->format, Invoice::FORMATS, true)) {
            $errors[] = sprintf('Unbekanntes Format „%s“.', $invoice->format);
        }
        if ($invoice->number === '') {
            $errors[] = 'Rechnungsnummer fehlt (BT-1, BR-02).';
        }
        if (!preg_match('/^[A-Z]{3}$/', $invoice->currency)) {
            $errors[] = 'Währung fehlt oder ist kein ISO-4217-Code (BT-5, BR-05).';
        }
        if ($invoice->lines === []) {
            $errors[] = 'Die Rechnung hat keine Positionen (BG-25, BR-16).';
        }
        if ($invoice->taxCurrency !== '') {
            if (!preg_match('/^[A-Z]{3}$/', $invoice->taxCurrency) || $invoice->taxCurrency === $invoice->currency) {
                $errors[] = sprintf('Steuerwährung „%s“ ist ungültig (BT-6).', $invoice->taxCurrency);
            } elseif ($invoice->taxCurrencyFactor <= 0) {
                $errors[] = sprintf(
                    'Der Steuerbetrag in %s (BT-111) kann nicht berechnet werden: Währungsfaktor der Bestellung fehlt oder die Standardwährung des Shops ist nicht %s.',
                    $invoice->taxCurrency,
                    $invoice->taxCurrency
                );
            }
        }
        if ($invoice->cancellation && $invoice->precedingInvoiceNumber === '') {
            $errors[] = 'Zur Stornorechnung gibt es keine Rechnung der Bestellung (BT-25); bitte zuerst die Rechnung erstellen.';
        }
        if ($invoice->cancellation && \in_array($invoice->number, ['0', $invoice->precedingInvoiceNumber], true)) {
            $errors[] = 'Die Stornorechnung hat keine eigene Nummer (BT-1): Nummernkreis „doc_3“ (Stornorechnungen) fehlt.';
        }

        // Seller
        if ($seller->name === '') {
            $errors[] = 'Name des Verkäufers fehlt (BT-27, BR-06): Einstellung „Firmenname“ der E-Rechnung.';
        }
        if (!self::isCountry($seller->countryCode)) {
            $errors[] = 'Land des Verkäufers fehlt (BT-40, BR-09).';
        }
        if ($seller->vatId === '') {
            $errors[] = 'USt-IdNr. des Verkäufers fehlt (BT-31, BR-CO-26, BR-S-02).';
        } elseif (!self::hasCountryPrefix($seller->vatId)) {
            $errors[] = 'USt-IdNr. des Verkäufers beginnt nicht mit dem Ländercode (BR-CO-9).';
        }
        if ($xrechnung) {
            foreach ([
                [$seller->street, 'Straße des Verkäufers fehlt (BT-35).'],
                [$seller->postcode, 'PLZ des Verkäufers fehlt (BT-38, BR-DE-4).'],
                [$seller->city, 'Ort des Verkäufers fehlt (BT-37, BR-DE-3).'],
                [$seller->contactName, 'Ansprechpartner des Verkäufers fehlt (BT-41, BR-DE-5).'],
                [$seller->phone, 'Telefonnummer des Verkäufers fehlt (BT-42, BR-DE-6).'],
                [$seller->contactEmail, 'E-Mail-Adresse des Ansprechpartners fehlt (BT-43, BR-DE-7).'],
                [$seller->email, 'Elektronische Adresse des Verkäufers fehlt (BT-34).'],
            ] as [$value, $message]) {
                if ($value === '') {
                    $errors[] = $message;
                }
            }
        }
        foreach (['BT-34' => $seller->email, 'BT-43' => $seller->contactEmail] as $term => $value) {
            if ($value !== '' && !self::isEmail($value)) {
                $errors[] = sprintf('E-Mail-Adresse des Verkäufers ist ungültig (%s).', $term);
            }
        }

        // Buyer
        if ($buyer->name === '') {
            $errors[] = 'Name des Käufers fehlt (BT-44, BR-07).';
        }
        if (!self::isCountry($buyer->countryCode)) {
            $errors[] = 'Land des Käufers fehlt (BT-55, BR-11).';
        }
        if ($buyer->vatId !== '' && !self::hasCountryPrefix($buyer->vatId)) {
            $errors[] = 'USt-IdNr. des Käufers beginnt nicht mit dem Ländercode (BR-CO-9).';
        }
        if ($xrechnung) {
            if ($buyer->postcode === '') {
                $errors[] = 'PLZ des Käufers fehlt (BT-53, BR-DE-9).';
            }
            if ($buyer->city === '') {
                $errors[] = 'Ort des Käufers fehlt (BT-52, BR-DE-8).';
            }
            if ($buyer->email === '') {
                $errors[] = 'Elektronische Adresse des Käufers fehlt (BT-49).';
            }
            if ($invoice->buyerReference === '') {
                $errors[] = 'Käuferreferenz bzw. Leitweg-ID fehlt (BT-10, BR-DE-15).';
            }
        }
        if ($buyer->email !== '' && !self::isEmail($buyer->email)) {
            $errors[] = 'E-Mail-Adresse des Käufers ist ungültig (BT-49).';
        }

        // Payment (BG-16). Messages never contain an IBAN: they are logged and stored.
        $paymentMeans = $invoice->paymentMeans;
        if (!\in_array($paymentMeans->code, PaymentMeans::SUPPORTED, true)) {
            $errors[] = sprintf(
                'Zahlungsart-Code „%s“ wird nicht unterstützt (BT-81); möglich sind %s. Bitte das Plugin der Zahlungsart prüfen (Ereignis Nuevo5_EInvoice_PaymentMeans).',
                mb_substr($paymentMeans->code, 0, 10),
                implode(', ', PaymentMeans::SUPPORTED)
            );
        }
        if ($paymentMeans->isCreditTransfer()) {
            if ($xrechnung && $invoice->iban === '') {
                $errors[] = 'IBAN fehlt (BG-16, BR-DE-1, BR-DE-23): Einstellung „IBAN“ der E-Rechnung.';
            }
            if ($invoice->iban !== '' && !self::isIban($invoice->iban)) {
                $errors[] = 'IBAN ist ungültig (BT-84, BR-DE-19).';
            }
        }
        if ($paymentMeans->isDirectDebit()) {
            if ($paymentMeans->mandateReference === '') {
                $errors[] = 'SEPA-Lastschrift: Mandatsreferenz fehlt (BT-89).';
            }
            if ($paymentMeans->creditorId === '') {
                $errors[] = 'SEPA-Lastschrift: Gläubiger-Identifikationsnummer fehlt (BT-90): Einstellung „Gläubiger-Identifikationsnummer“ der E-Rechnung oder der Zahlungsart SEPA.';
            }
            if ($paymentMeans->debitedIban === '') {
                $errors[] = 'SEPA-Lastschrift: IBAN des Kunden fehlt in den Zahlungsdaten der Bestellung (BT-91).';
            } elseif (!self::isIban($paymentMeans->debitedIban)) {
                $errors[] = 'SEPA-Lastschrift: IBAN des Kunden ist ungültig (BT-91).';
            }
        }

        // VAT
        $categories = [];
        $rates = [];
        foreach ($invoice->lines as $line) {
            $categories[$line->taxCategory] = true;
            $rates[$line->taxCategory][] = $line->taxRate;
            if ($line->netUnitPrice < 0) {
                $errors[] = sprintf('Position „%s“ hat einen negativen Preis (BR-27).', $line->name);
            }
            if ($line->name === '') {
                $errors[] = 'Eine Position hat keine Bezeichnung (BT-153, BR-25).';
            }
        }
        foreach ($invoice->allowances as $allowance) {
            $categories[$allowance->taxCategory] = true;
            $rates[$allowance->taxCategory][] = $allowance->taxRate;
        }
        foreach (array_keys($categories) as $category) {
            if (!\in_array($category, TaxCategory::ALL, true)) {
                $errors[] = sprintf('Unbekannte Steuerkategorie „%s“.', $category);
                continue;
            }
            if (TaxCategory::requiresExemptionReason($category) && trim($invoice->exemptionReasons[$category] ?? '') === '') {
                $errors[] = sprintf('Befreiungsgrund für Steuerkategorie %s fehlt (BT-120).', $category);
            }
            if (\in_array($category, [TaxCategory::INTRA_COMMUNITY, TaxCategory::REVERSE_CHARGE], true) && $buyer->vatId === '') {
                $errors[] = sprintf('USt-IdNr. des Käufers fehlt, Pflicht bei Steuerkategorie %s (BT-48, BR-IC-02, BR-AE-02).', $category);
            }
            if (!TaxCategory::hasTax($category) && array_filter($rates[$category] ?? [], static fn (float $rate): bool => $rate !== 0.0) !== []) {
                $errors[] = sprintf('Steuerkategorie %s verlangt den Steuersatz 0 %% (BR-%s-05); bitte den Steuersatz im Shop prüfen.', $category, self::ruleCode($category));
            }
            if ($category === TaxCategory::INTRA_COMMUNITY) {
                if ($invoice->deliveryDate === null) {
                    $errors[] = 'Lieferdatum fehlt, Pflicht bei innergemeinschaftlicher Lieferung (BT-72, BR-IC-11).';
                }
                if ($invoice->deliverTo === null) {
                    $errors[] = 'Lieferanschrift fehlt, Pflicht bei innergemeinschaftlicher Lieferung (BT-80, BR-IC-12).';
                }
            }
        }

        if ($invoice->deliverTo !== null && $xrechnung) {
            if ($invoice->deliverTo->postcode === '') {
                $errors[] = 'PLZ der Lieferanschrift fehlt (BT-78, BR-DE-11).';
            }
            if ($invoice->deliverTo->city === '') {
                $errors[] = 'Ort der Lieferanschrift fehlt (BT-77, BR-DE-10).';
            }
        }

        if ($errors === [] && $invoice->expectedPayableCents !== null) {
            $totals = $this->calculator->calculate($invoice);
            $limit = self::MAX_ROUNDING_CENTS_PER_ROW * max(1, \count($totals->breakdown));
            $ofRates = [];
            foreach ($totals->breakdown as $row) {
                $ofRates[(string) $row->rate] = TaxCategory::hasTax($row->category) ? $row->taxCents - InvoiceCalculator::tax($row->basisCents, $row->rate) : 0;
            }
            $difference = $totals->roundingCents + array_sum($ofRates);
            $large = array_filter($ofRates, static fn (int $cents): bool => abs($cents) >= self::MAX_TAX_DIFFERENCE_CENTS);
            if (abs(round($difference - self::explainedRounding($invoice))) > $limit) {
                $errors[] = sprintf(
                    'Der Rechnungsbetrag des Shops (%s) weicht um mehr als Rundungsdifferenzen von der Summe nach EN 16931 (%s) ab.',
                    CiiWriter::amount($invoice->expectedPayableCents),
                    CiiWriter::amount($invoice->expectedPayableCents - $difference)
                );
            } elseif ($large !== []) {
                $errors[] = sprintf(
                    'Die Steuer zu %s %% ist je Stück gerundet und weicht dadurch um 1,00 oder mehr von der Steuer nach EN 16931 ab. Abhilfe für neue Bestellungen: Grundeinstellung „Netto-Bestellungen konsequent auf 2 Stellen runden“ ausschalten.',
                    implode(' %, ', array_map(static fn (int|string $rate): string => str_replace('.', ',', (string) $rate), array_keys($large)))
                );
            }
            if ($totals->duePayableCents < 0) {
                $errors[] = 'Der Zahlbetrag ist negativ (BR-CO-16); Gutschriften werden mit positiven Beträgen erstellt.';
            }
        }

        return $errors;
    }

    /**
     * ISO 13616 check digits (mod 97).
     */
    public static function isIban(string $iban): bool
    {
        $iban = strtoupper(str_replace(' ', '', $iban));
        if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }
        $digits = '';
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
            $digits .= ctype_digit($char) ? $char : (string) (\ord($char) - 55);
        }
        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder . $chunk) % 97;
        }

        return $remainder === 1;
    }

    /**
     * Cents by which the taxes of the lines differ from the tax of the net sum because the shop rounds every piece or
     * every line. Only lines whose tax is exactly what the shop calculates for their net amount and rate count; a tax
     * that is wrong in any other way stays a difference.
     */
    private static function explainedRounding(Invoice $invoice): float
    {
        $rounding = [];
        $unknown = [];
        foreach ([...$invoice->lines, ...$invoice->allowances] as $item) {
            $rate = (string) $item->taxRate;
            if (!TaxCategory::hasTax($item->taxCategory)) {
                continue;
            }
            if ($item->taxCents === null) {
                // The tax of this rate was calculated from the sum
                $unknown[$rate] = true;
                continue;
            }
            [$net, $quantity, $sign] = $item instanceof InvoiceLine ? [$item->netAmountCents, (int) $item->quantity, 1] : [$item->amountCents, 1, -1];
            if (self::isRounded($net, $item->taxCents, $item->taxRate, $quantity)) {
                $rounding[$rate] = ($rounding[$rate] ?? 0.0) + $sign * ($item->taxCents - $net * $item->taxRate / 100);
            }
        }

        return array_sum(array_diff_key($rounding, $unknown));
    }

    /**
     * Whether the shop gets this tax for the net amount: from the line, from its gross price, or piece by piece.
     */
    private static function isRounded(int $net, int $tax, float $rate, int $quantity): bool
    {
        $factor = 1 + $rate / 100;

        return $tax === InvoiceCalculator::tax($net, $rate)
            // One cent more or less: the last part of a cancelled line has what the others left
            || abs($net - Rounding::round(($net + $tax) / $factor)) <= 1
            || ($quantity > 1 && $net % $quantity === 0 && $net + $tax === $quantity * (int) Rounding::round($net / $quantity * $factor));
    }

    /**
     * Prefix of the business rules of a VAT category (BR-Z-05, BR-AE-05, BR-IC-05, ...).
     */
    private static function ruleCode(string $category): string
    {
        return match ($category) {
            TaxCategory::INTRA_COMMUNITY => 'IC',
            default => $category,
        };
    }

    private static function isCountry(string $code): bool
    {
        return (bool) preg_match('/^[A-Z]{2}$/', $code);
    }

    private static function hasCountryPrefix(string $vatId): bool
    {
        return (bool) preg_match('/^[A-Z]{2}[0-9A-Z+*.]{2,12}$/', $vatId);
    }

    private static function isEmail(string $email): bool
    {
        return filter_var($email, \FILTER_VALIDATE_EMAIL) !== false;
    }
}
