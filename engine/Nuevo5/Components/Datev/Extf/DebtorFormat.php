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

/**
 * DATEV-Format, customer and supplier accounts ("Debitoren/Kreditoren"): header and rows.
 *
 * Source (read on 20.12.2026): DATEV Developer Portal (developer.datev.de), DATEV-Format, "Formatbeschreibung" >
 * "Header" (format category 16, format name "Debitoren/Kreditoren", format version 5, header version 700; sample
 * header for master data: fields 15 to 21 empty) and > "Debitoren/Kreditoren" (254 fields with expressions; account
 * length = length of general ledger accounts + 1; field 7 addressee type 0/1/2; fields 9/10 VAT ID as country code
 * and the rest of at most 13 characters; field 18 zip code digits only; field 20 ISO code, required outside Germany).
 * Character set, separator and line end as the booking batch (Windows-1252, semicolon, CR/LF).
 *
 * Only the fields the shop knows are filled; all others stay empty, so DATEV keeps its own values for them.
 */
final class DebtorFormat
{
    public const CATEGORY = 16;

    public const CATEGORY_NAME = 'Debitoren/Kreditoren';

    public const FORMAT_VERSION = 5;

    public const FIELD_COUNT = 254;

    /**
     * Field => maximum length of the text (fields in double quotes).
     */
    private const TEXT_FIELDS = [
        2 => 50, 4 => 30, 5 => 30, 6 => 50, 7 => 1, 8 => 15, 9 => 2, 10 => 13, 15 => 3, 16 => 36, 18 => 10, 19 => 30,
        20 => 2, 33 => 60, 44 => 2, 45 => 34, 47 => 11, 49 => 1, 99 => 15,
    ];

    private const F_ACCOUNT = 1;
    private const F_COMPANY = 2;
    private const F_LAST_NAME = 4;
    private const F_FIRST_NAME = 5;
    private const F_NAME = 6;
    private const F_TYPE = 7;
    private const F_SHORT_NAME = 8;
    private const F_EU_COUNTRY = 9;
    private const F_EU_VAT_ID = 10;
    private const F_ADDRESS_TYPE = 15;
    private const F_STREET = 16;
    private const F_ZIPCODE = 18;
    private const F_CITY = 19;
    private const F_COUNTRY = 20;
    private const F_CORRESPONDENCE = 26;
    private const F_EMAIL = 33;
    private const F_BANK_COUNTRY = 44;
    private const F_IBAN = 45;
    private const F_BIC = 47;
    private const F_MAIN_BANK = 49;
    private const F_CUSTOMER_NUMBER = 99;

    /**
     * Column names of row 2 ("Überschrift" of the format description; field 73 named as the other bank blocks, the
     * description repeats "Bankverb. 2 Gültig bis" there).
     *
     * @return list<string>
     */
    public static function columns(): array
    {
        $columns = [
            'Konto', 'Name (Adressatentyp Unternehmen)', 'Unternehmensgegenstand', 'Name (Adressatentyp natürl. Person)',
            'Vorname (Adressatentyp natürl. Person)', 'Name (Adressatentyp keine Angabe)', 'Adressatentyp', 'Kurzbezeichnung',
            'EU-Land', 'EU-UStID', 'Anrede', 'Titel/Akad. Grad', 'Adelstitel', 'Namensvorsatz', 'Adressart', 'Straße',
            'Postfach', 'Postleitzahl', 'Ort', 'Land', 'Versandzusatz', 'Adresszusatz', 'Abweichende Anrede',
            'Abw. Zustellbezeichnung 1', 'Abw. Zustellbezeichnung 2', 'Kennz. Korrespondenzadresse', 'Adresse Gültig von',
            'Adresse Gültig bis', 'Telefon', 'Bemerkung (Telefon)', 'Telefon GL', 'Bemerkung (Telefon GL)', 'E-Mail',
            'Bemerkung (E-Mail)', 'Internet', 'Bemerkung (Internet)', 'Fax', 'Bemerkung (Fax)', 'Sonstige',
            'Bemerkung (Sonstige)',
        ];
        $bank = static function (int $number) use (&$columns): void {
            array_push(
                $columns,
                'Bankleitzahl ' . $number, 'Bankbezeichnung ' . $number, 'Bankkonto-Nummer ' . $number,
                'Länderkennzeichen ' . $number, 'IBAN-Nr. ' . $number, 'Leerfeld', 'SWIFT-Code ' . $number,
                'Abw. Kontoinhaber ' . $number, 'Kennz. Hauptbankverb. ' . $number, 'Bankverb. ' . $number . ' Gültig von',
                'Bankverb. ' . $number . ' Gültig bis'
            );
        };
        for ($i = 1; $i <= 5; ++$i) {
            $bank($i);
        }
        array_push(
            $columns,
            'Leerfeld', 'Briefanrede', 'Grußformel', 'Kundennummer', 'Steuernummer', 'Sprache', 'Ansprechpartner',
            'Vertreter', 'Sachbearbeiter', 'Diverse-Konto', 'Ausgabeziel', 'Währungssteuerung', 'Kreditlimit (Debitor)',
            'Zahlungsbedingung', 'Fälligkeit in Tagen (Debitor)', 'Skonto in Prozent (Debitor)', 'Kreditoren-Ziel 1 (Tage)',
            'Kreditoren-Skonto 1 (%)', 'Kreditoren-Ziel 2 (Tage)', 'Kreditoren-Skonto 2 (%)', 'Kreditoren-Ziel 3 Brutto (Tage)',
            'Kreditoren-Ziel 4 (Tage)', 'Kreditoren-Skonto 4 (%)', 'Kreditoren-Ziel 5 (Tage)', 'Kreditoren-Skonto 5 (%)',
            'Mahnung', 'Kontoauszug', 'Mahntext 1', 'Mahntext 2', 'Mahntext 3', 'Kontoauszugstext', 'Mahnlimit Betrag',
            'Mahnlimit %', 'Zinsberechnung', 'Mahnzinssatz 1', 'Mahnzinssatz 2', 'Mahnzinssatz 3', 'Lastschrift', 'Leerfeld',
            'Mandantenbank', 'Zahlungsträger'
        );
        for ($i = 1; $i <= 15; ++$i) {
            $columns[] = 'Indiv. Feld ' . $i;
        }
        array_push(
            $columns,
            'Abweichende Anrede (Rechnungsadresse)', 'Adressart (Rechnungsadresse)', 'Straße (Rechnungsadresse)',
            'Postfach (Rechnungsadresse)', 'Postleitzahl (Rechnungsadresse)', 'Ort (Rechnungsadresse)',
            'Land (Rechnungsadresse)', 'Versandzusatz (Rechnungsadresse)', 'Adresszusatz (Rechnungsadresse)',
            'Abw. Zustellbezeichnung 1 (Rechnungsadresse)', 'Abw. Zustellbezeichnung 2 (Rechnungsadresse)',
            'Adresse Gültig von (Rechnungsadresse)', 'Adresse Gültig bis (Rechnungsadresse)'
        );
        for ($i = 6; $i <= 10; ++$i) {
            $bank($i);
        }
        array_push($columns, 'Nummer Fremdsystem', 'Insolvent');
        for ($i = 1; $i <= 10; ++$i) {
            $columns[] = 'SEPA-Mandatsreferenz ' . $i;
        }
        array_push(
            $columns,
            'Verknüpftes OPOS-Konto', 'Mahnsperre bis', 'Lastschriftsperre bis', 'Zahlungssperre bis', 'Gebührenberechnung',
            'Mahngebühr 1', 'Mahngebühr 2', 'Mahngebühr 3', 'Pauschalenberechnung', 'Verzugspauschale 1',
            'Verzugspauschale 2', 'Verzugspauschale 3', 'Alternativer Suchname', 'Status',
            'Anschrift manuell geändert (Korrespondenzadresse)', 'Anschrift individuell (Korrespondenzadresse)',
            'Anschrift manuell geändert (Rechnungsadresse)', 'Anschrift individuell (Rechnungsadresse)',
            'Fristberechnung bei Debitor', 'Mahnfrist 1', 'Mahnfrist 2', 'Mahnfrist 3', 'Letzte Frist'
        );

        return $columns;
    }

    /**
     * Header row as the sample header for master data of the format description: no period, label, dictation code,
     * booking type, purpose, lock or currency.
     */
    public static function headerRow(ExtfHeader $header): string
    {
        $chart = match ($header->chart) {
            'SKR03' => '03',
            'SKR04' => '04',
            default => '',
        };
        $fields = [
            self::quote(ExtfFormat::IDENTIFIER), (string) ExtfFormat::HEADER_VERSION, (string) self::CATEGORY, self::quote(self::CATEGORY_NAME),
            (string) self::FORMAT_VERSION, substr($header->created->format('YmdHisu'), 0, 17), '', self::quote(ExtfFormat::ORIGIN),
            self::quote(''), self::quote(''), $header->consultantNumber, $header->clientNumber,
            $header->fiscalYearStart->format('Ymd'), (string) $header->accountLength, '', '', self::quote(''), self::quote(''),
            '', '', '', self::quote(''), '', self::quote(''), '', '', self::quote($chart), '', '', self::quote(''), self::quote(''),
        ];

        return implode(';', $fields);
    }

    public static function columnRow(): string
    {
        return implode(';', self::columns());
    }

    public static function dataRow(Debtor $debtor): string
    {
        $values = array_fill(1, self::FIELD_COUNT, '');
        $set = static function (int $field, string $value) use (&$values): void {
            $value = trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $value));
            if ($value === '') {
                return;
            }
            $max = self::TEXT_FIELDS[$field] ?? null;
            $values[$field] = $max !== null ? self::quote(mb_substr($value, 0, $max)) : $value;
        };

        $set(self::F_ACCOUNT, $debtor->account);
        $set(self::F_TYPE, $debtor->addresseeType);
        if ($debtor->addresseeType === Debtor::TYPE_COMPANY) {
            $set(self::F_COMPANY, $debtor->company);
        } elseif ($debtor->addresseeType === Debtor::TYPE_PERSON) {
            $set(self::F_LAST_NAME, $debtor->lastName);
            $set(self::F_FIRST_NAME, $debtor->firstName);
        } else {
            $set(self::F_NAME, $debtor->name);
        }
        $set(self::F_SHORT_NAME, $debtor->shortName);
        if ($debtor->euCountry !== '' && $debtor->euVatId !== '') {
            $set(self::F_EU_COUNTRY, $debtor->euCountry);
            $set(self::F_EU_VAT_ID, $debtor->euVatId);
        }
        if ($debtor->street !== '' || $debtor->city !== '') {
            $set(self::F_ADDRESS_TYPE, 'STR');
            $set(self::F_STREET, $debtor->street);
            $set(self::F_ZIPCODE, $debtor->zipcode);
            $set(self::F_CITY, $debtor->city);
            $set(self::F_CORRESPONDENCE, '1');
        }
        $set(self::F_COUNTRY, $debtor->country);
        $set(self::F_EMAIL, $debtor->email);
        if ($debtor->iban !== '') {
            $set(self::F_BANK_COUNTRY, substr($debtor->iban, 0, 2));
            $set(self::F_IBAN, $debtor->iban);
            $set(self::F_BIC, $debtor->bic);
            $set(self::F_MAIN_BANK, '1');
        }
        $set(self::F_CUSTOMER_NUMBER, $debtor->customerNumber);

        return implode(';', $values);
    }

    /**
     * Problems of a row by the expressions of the format description (warnings: DATEV rejects or shortens the value).
     *
     * @return list<string>
     */
    public static function check(Debtor $debtor, int $accountLength): array
    {
        $warnings = [];
        if (preg_match('/^[1-9][0-9]*$/', $debtor->account) !== 1 || \strlen($debtor->account) !== $accountLength + 1) {
            $warnings[] = sprintf('Debitorenkonto %s hat nicht %d Stellen.', $debtor->account, $accountLength + 1);
        }
        if ($debtor->zipcode !== '' && preg_match('/^[0-9]{1,10}$/', $debtor->zipcode) !== 1) {
            $warnings[] = 'Postleitzahl mit Buchstaben: DATEV erlaubt nur Ziffern, sie steht deshalb beim Ort.';
        }
        if ($debtor->country !== '' && preg_match('/^[A-Z]{2}$/', $debtor->country) !== 1) {
            $warnings[] = 'Land ohne ISO-Code.';
        }
        if ($debtor->euVatId !== '' && preg_match('/^[A-Z]{2}$/', $debtor->euCountry) !== 1) {
            $warnings[] = 'USt-IdNr. ohne Länderkennzeichen; sie wird nicht übergeben.';
        }

        return $warnings;
    }

    private static function quote(string $value): string
    {
        return '"' . str_replace('"', '""', $value) . '"';
    }
}
