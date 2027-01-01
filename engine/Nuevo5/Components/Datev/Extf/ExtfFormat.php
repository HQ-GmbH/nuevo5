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

namespace Nuevo5\Components\Datev\Extf;

use DateTimeImmutable;
use Normalizer;

/**
 * DATEV-Format, booking batch ("Buchungsstapel"): rows, encoding and checks of a single row.
 *
 * Sources (read on 20.12.2026, see docs/handbuch/datev-export.md, "Quellen"):
 * - Header (31 fields) and its sample row: DATEV Developer Portal, DATEV-Format, sample file
 *   "EXTF_Buchungsstapel.csv" (developer.datev.de); identifier "EXTF", header version 700, format category 21,
 *   format version 13.
 * - Row 1 header, row 2 column names, data from row 3; semicolon; CR/LF: DATEV Developer Portal, "Einstieg".
 * - Field list (125 fields), types and lengths, character set "ANSI" (Windows-1252), decimal comma, text in double
 *   quotes with doubled quotes inside, document date as DDMM, "Belegfeld 1" (36 characters: digits, letters without
 *   umlauts and $ & % * + - /), booking text at most 60 characters, rate in field 4 ("^[1-9]\d{0,3},\d{2,6}$"),
 *   service date field 115 (DDMMYYYY): DATEV document no. 1003221 "Formatbeschreibung Buchungsstapel".
 */
final class ExtfFormat
{
    public const IDENTIFIER = 'EXTF';

    public const HEADER_VERSION = 700;

    public const CATEGORY = 21;

    public const CATEGORY_NAME = 'Buchungsstapel';

    public const FORMAT_VERSION = 13;

    /**
     * Field 8 of the header ("Herkunft"): two letters chosen by the sender; the sample file uses "RE".
     */
    public const ORIGIN = 'RE';

    public const CHARSET = 'Windows-1252';

    public const EOL = "\r\n";

    public const FIELD_COUNT = 125;

    public const HEADER_FIELD_COUNT = 31;

    public const TEXT_MAX = 60;

    public const NUMBER_MAX = 36;

    public const LABEL_MAX = 30;

    /**
     * Largest amount of field 1 (13 digits before the comma).
     */
    public const AMOUNT_MAX_CENTS = 999999999999999;

    /**
     * Field 4: rate from 1 up to below 10000 (expression of the format description).
     */
    public const RATE_MIN = 1.0;

    public const RATE_MAX = 10000.0;

    public const F_AMOUNT = 1;
    public const F_DEBIT_CREDIT = 2;
    public const F_CURRENCY = 3;
    public const F_RATE = 4;
    public const F_BASE_AMOUNT = 5;
    public const F_BASE_CURRENCY = 6;
    public const F_ACCOUNT = 7;
    public const F_CONTRA_ACCOUNT = 8;
    public const F_TAX_KEY = 9;
    public const F_DATE = 10;
    public const F_NUMBER = 11;
    public const F_TEXT = 14;
    public const F_DOCUMENT_LINK = 20;
    public const F_EU_COUNTRY_VAT_ID = 40;
    public const F_EU_RATE = 41;
    public const F_SERVICE_DATE = 115;

    /**
     * Field 20 "Beleglink": at most 210 characters.
     */
    public const LINK_MAX = 210;

    /**
     * Fields of type text: written in double quotes (field 6 as field 3).
     */
    private const TEXT_FIELDS = [2, 3, 6, 9, 11, 12, 14, 20, 40];

    /**
     * Column names of row 2 in the order of the format description.
     *
     * @return list<string>
     */
    public static function columns(): array
    {
        $columns = [
            'Umsatz (ohne Soll/Haben-Kz)', 'Soll/Haben-Kennzeichen', 'WKZ Umsatz', 'Kurs', 'Basisumsatz',
            'WKZ Basisumsatz', 'Konto', 'Gegenkonto (ohne BU-Schlüssel)', 'BU-Schlüssel', 'Belegdatum', 'Belegfeld 1',
            'Belegfeld 2', 'Skonto', 'Buchungstext', 'Postensperre', 'Diverse Adressnummer', 'Geschäftspartnerbank',
            'Sachverhalt', 'Zinssperre', 'Beleglink',
        ];
        for ($i = 1; $i <= 8; ++$i) {
            $columns[] = 'Beleginfo - Art ' . $i;
            $columns[] = 'Beleginfo - Inhalt ' . $i;
        }
        array_push(
            $columns,
            'KOST1 - Kostenstelle', 'KOST2 - Kostenstelle', 'Kost Menge', 'EU-Land u. USt-IdNr. (Bestimmung)',
            'EU-Steuersatz (Bestimmung)', 'Abw. Versteuerungsart', 'Sachverhalt L+L', 'Funktionsergänzung L+L',
            'BU 49 Hauptfunktionstyp', 'BU 49 Hauptfunktionsnummer', 'BU 49 Funktionsergänzung'
        );
        for ($i = 1; $i <= 20; ++$i) {
            $columns[] = 'Zusatzinformation - Art ' . $i;
            $columns[] = 'Zusatzinformation - Inhalt ' . $i;
        }
        array_push(
            $columns,
            'Stück', 'Gewicht', 'Zahlweise', 'Forderungsart', 'Veranlagungsjahr', 'Zugeordnete Fälligkeit', 'Skontotyp',
            'Auftragsnummer', 'Buchungstyp', 'USt-Schlüssel (Anzahlungen)', 'EU-Mitgliedstaat (Anzahlungen)',
            'Sachverhalt L+L (Anzahlungen)', 'EU-Steuersatz (Anzahlungen)', 'Erlöskonto (Anzahlungen)', 'Herkunft-Kz',
            'Leerfeld', 'KOST-Datum', 'SEPA-Mandatsreferenz', 'Skontosperre', 'Gesellschaftername', 'Beteiligtennummer',
            'Identifikationsnummer', 'Zeichnernummer', 'Postensperre bis Datum', 'Bezeichnung SoBil-Sachverhalt',
            'Kennzeichen SoBil-Buchung', 'Festschreibung', 'Leistungsdatum', 'Datum Zuord. Steuerperiode', 'Fälligkeit',
            'Generalumkehr', 'Steuersatz', 'Land', 'Abrechnungsreferenz', 'BVV-Position',
            'EU-Land u. USt-IdNr. (Ursprung)', 'EU-Steuersatz (Ursprung)', 'Abw. Skontokonto'
        );

        return $columns;
    }

    public static function headerRow(ExtfHeader $header): string
    {
        $chart = match ($header->chart) {
            'SKR03' => '03',
            'SKR04' => '04',
            default => '',
        };
        $fields = [
            self::text(self::IDENTIFIER), (string) self::HEADER_VERSION, (string) self::CATEGORY, self::text(self::CATEGORY_NAME),
            (string) self::FORMAT_VERSION, substr($header->created->format('YmdHisu'), 0, 17), '', self::text(self::ORIGIN),
            self::text(''), self::text(''), $header->consultantNumber, $header->clientNumber,
            $header->fiscalYearStart->format('Ymd'), (string) $header->accountLength, $header->from->format('Ymd'),
            $header->to->format('Ymd'), self::text(mb_substr(self::cleanLabel($header->label), 0, self::LABEL_MAX)),
            self::text(mb_substr($header->dictationCode, 0, 2)), '1', '0', $header->locked ? '1' : '0',
            self::text($header->currency), '', self::text(''), '', '', self::text($chart), '', '', self::text(''), self::text(''),
        ];

        return implode(';', $fields);
    }

    public static function columnRow(): string
    {
        return implode(';', self::columns());
    }

    public static function dataRow(Booking $booking, bool $withServiceDate = false): string
    {
        $values = array_fill(1, self::FIELD_COUNT, '');
        $set = static function (int $field, string $value) use (&$values): void {
            $values[$field] = \in_array($field, self::TEXT_FIELDS, true) ? self::text($value) : $value;
        };

        $set(self::F_AMOUNT, self::amount($booking->amountCents));
        $set(self::F_DEBIT_CREDIT, $booking->debitCredit);
        $set(self::F_CURRENCY, $booking->currency);
        if ($booking->rate !== null && $booking->baseAmountCents !== null) {
            $set(self::F_RATE, self::rate($booking->rate));
            $set(self::F_BASE_AMOUNT, self::amount($booking->baseAmountCents));
            $set(self::F_BASE_CURRENCY, 'EUR');
        }
        $set(self::F_ACCOUNT, $booking->account);
        $set(self::F_CONTRA_ACCOUNT, $booking->contraAccount);
        if ($booking->taxKey !== '') {
            $set(self::F_TAX_KEY, $booking->taxKey);
        }
        $set(self::F_DATE, $booking->documentDate->format('dm'));
        $set(self::F_NUMBER, $booking->documentNumber);
        $set(self::F_TEXT, mb_substr($booking->text, 0, self::TEXT_MAX));
        if ($booking->documentLink !== '') {
            $set(self::F_DOCUMENT_LINK, $booking->documentLink);
        }
        if ($booking->euCountryVatId !== '') {
            $set(self::F_EU_COUNTRY_VAT_ID, $booking->euCountryVatId);
        }
        if ($booking->euRate !== null) {
            $set(self::F_EU_RATE, self::euRate($booking->euRate));
        }
        if ($withServiceDate && $booking->serviceDate !== null) {
            $set(self::F_SERVICE_DATE, $booking->serviceDate->format('dmY'));
        }

        return implode(';', $values);
    }

    /**
     * Converts a row (UTF-8) to Windows-1252 with the line end. Characters outside the character set become "?";
     * check() reports them in the booking text beforehand.
     */
    public static function encode(string $row): string
    {
        return self::toCharset($row) . self::EOL;
    }

    /**
     * "Belegfeld 1": only the allowed characters, umlauts transcribed, at most 36 characters.
     */
    public static function cleanNumber(string $value): string
    {
        $value = strtr($value, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'AE', 'Ö' => 'OE', 'Ü' => 'UE', 'ß' => 'ss', '_' => '-', '.' => '-', ' ' => '']);

        return substr((string) preg_replace('/[^A-Za-z0-9$&%*+\-\/]/', '', $value), 0, self::NUMBER_MAX);
    }

    /**
     * Booking text: single spaces, no control characters, at most 60 characters.
     */
    public static function cleanText(string $value): string
    {
        $value = trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $value));

        return rtrim(mb_substr($value, 0, self::TEXT_MAX));
    }

    /**
     * Text with characters of Windows-1252 only, e.g. names of articles: others become the next similar one ("ł": "l")
     * or "?", so that a special character in a name does not keep a document out of the export.
     */
    public static function printable(string $value): string
    {
        $value = Normalizer::normalize($value, Normalizer::FORM_C) ?: $value;

        return (string) preg_replace_callback('/[^\x00-\x7F]/u', static function (array $match): string {
            if (self::fitsCharset($match[0])) {
                return $match[0];
            }
            $similar = transliterator_transliterate('Any-Latin; Latin-ASCII', $match[0]);

            return \is_string($similar) && preg_match('/^[\x20-\x7E]+$/', $similar) === 1 ? $similar : '?';
        }, $value);
    }

    /**
     * Beginning of the fiscal year that contains $date (month and day of $fiscalYearStart).
     */
    public static function fiscalYearStartFor(DateTimeImmutable $date, int $month, int $day): DateTimeImmutable
    {
        $year = (int) $date->format('Y');
        $candidate = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));

        return $candidate <= $date->setTime(0, 0) ? $candidate : new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year - 1, $month, $day));
    }

    /**
     * What DATEV refuses in a single row (without chart of accounts and period). Messages in German, as shown in the
     * preview.
     *
     * @return list<string>
     */
    public static function check(Booking $booking): array
    {
        $errors = [];
        if ($booking->amountCents <= 0) {
            $errors[] = 'Umsatz muss größer als 0 sein (DATEV nimmt keine Buchung über 0,00 an).';
        } elseif ($booking->amountCents > self::AMOUNT_MAX_CENTS) {
            $errors[] = 'Umsatz zu groß.';
        }
        if (!\in_array($booking->debitCredit, [Booking::DEBIT, Booking::CREDIT], true)) {
            $errors[] = 'Soll/Haben-Kennzeichen ungültig.';
        }
        foreach (['Konto' => $booking->account, 'Gegenkonto' => $booking->contraAccount] as $name => $account) {
            if (preg_match('/^[1-9][0-9]{0,8}$/', $account) !== 1) {
                $errors[] = sprintf('%s „%s“ ungültig (nur Ziffern, höchstens 9).', $name, $account);
            }
        }
        if ($booking->taxKey !== '' && preg_match('/^[0-9]{1,4}$/', $booking->taxKey) !== 1) {
            $errors[] = sprintf('BU-Schlüssel „%s“ ungültig (1 bis 4 Ziffern).', $booking->taxKey);
        }
        if (preg_match('/^[A-Za-z0-9$&%*+\-\/]{1,36}$/', $booking->documentNumber) !== 1) {
            $errors[] = 'Belegfeld 1 fehlt oder enthält unzulässige Zeichen.';
        }
        if (mb_strlen($booking->text) > self::TEXT_MAX) {
            $errors[] = 'Buchungstext länger als 60 Zeichen.';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $booking->text) === 1) {
            $errors[] = 'Buchungstext enthält Zeilenumbruch oder Steuerzeichen.';
        } elseif (!self::fitsCharset($booking->text)) {
            $errors[] = 'Buchungstext enthält Zeichen außerhalb von Windows-1252.';
        }
        if (preg_match('/^[A-Z]{3}$/', $booking->currency) !== 1) {
            $errors[] = 'Währung ungültig.';
        } elseif ($booking->currency !== 'EUR') {
            if ($booking->rate === null || $booking->baseAmountCents === null) {
                $errors[] = sprintf('Fremdwährung %s ohne Kurs: DATEV verlangt Kurs und Basisumsatz in EUR.', $booking->currency);
            } elseif ($booking->rate < self::RATE_MIN || $booking->rate >= self::RATE_MAX) {
                $errors[] = sprintf('Kurs %s %s je EUR: DATEV nimmt nur Kurse von 1 bis unter 10000 an; diesen Beleg bitte in DATEV von Hand buchen.', self::rate($booking->rate), $booking->currency);
            } elseif ($booking->baseAmountCents <= 0) {
                $errors[] = 'Basisumsatz in EUR muss größer als 0 sein.';
            }
        }
        if ($booking->euRate !== null && ($booking->euRate < 0 || $booking->euRate >= 100)) {
            $errors[] = 'EU-Steuersatz ungültig.';
        }
        if (\strlen($booking->documentLink) > self::LINK_MAX) {
            $errors[] = 'Beleglink länger als 210 Zeichen.';
        }
        if (\strlen($booking->euCountryVatId) > 15) {
            $errors[] = 'EU-Land u. USt-IdNr. länger als 15 Zeichen.';
        }

        return $errors;
    }

    /**
     * Amount with decimal comma, without thousands separator ("1234,50").
     */
    public static function amount(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return sprintf('%s%d,%02d', $sign, intdiv($cents, 100), $cents % 100);
    }

    /**
     * Field 4: comma, 2 to 6 decimals ("1,1052").
     */
    public static function rate(float $rate): string
    {
        $text = rtrim(number_format($rate, 6, '.', ''), '0');
        [$before, $after] = explode('.', $text) + [1 => ''];

        return $before . ',' . str_pad($after, 2, '0');
    }

    /**
     * Field 41 (and 124): two digits before and after the comma ("20,00", "05,50").
     */
    public static function euRate(float $rate): string
    {
        return str_replace('.', ',', sprintf('%05.2F', $rate));
    }

    private static function text(string $value): string
    {
        return '"' . str_replace('"', '""', $value) . '"';
    }

    private static function cleanLabel(string $value): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N} \/._-]+/u', '', $value));
    }

    private static function fitsCharset(string $value): bool
    {
        if ($value === '') {
            return true;
        }
        $converted = mb_convert_encoding($value, self::CHARSET, 'UTF-8');

        return mb_convert_encoding($converted, 'UTF-8', self::CHARSET) === $value;
    }

    private static function toCharset(string $value): string
    {
        $previous = mb_substitute_character();
        mb_substitute_character(0x3F);
        try {
            return mb_convert_encoding($value, self::CHARSET, 'UTF-8');
        } finally {
            mb_substitute_character($previous);
        }
    }
}
