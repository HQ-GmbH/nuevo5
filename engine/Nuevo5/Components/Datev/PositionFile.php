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

use Nuevo5\AdminApi\ImportExport\TableValues;
use Nuevo5\AdminApi\ImportExport\TableWriter;
use Nuevo5\Components\Datev\Extf\ExtfFormat;

/**
 * File "Positionen_<period>.csv" of an export: every position of every document in readable form, also those that are
 * not booked (amount 0.00, worth less than a cent in EUR, document with errors) and the rounding differences. Cancellations
 * and credit notes name the invoice and its position. The rows with "ja" are the bookings of the booking batch. Not a DATEV format: for reading and checking in a spreadsheet program, hence UTF-8 with byte
 * order mark, semicolon, decimal comma and texts protected against formulas ({@see TableValues::protect()}).
 */
final class PositionFile
{
    public const COLUMNS = [
        'Belegart', 'Belegnummer', 'Datum', 'Bestellnummer', 'Zu Rechnung', 'Position', 'Position der Rechnung', 'Artikelnummer', 'Bezeichnung', 'Menge', 'Netto',
        'Steuersatz', 'Steuer', 'Brutto', 'Währung', 'Konto', 'gebucht',
    ];

    private const TYPES = [
        DatevDocument::TYPE_INVOICE => 'Rechnung',
        DatevDocument::TYPE_CREDIT => 'Gutschrift',
        DatevDocument::TYPE_CANCELLATION => 'Stornorechnung',
    ];

    public static function header(): string
    {
        return "\u{FEFF}" . self::line(self::COLUMNS);
    }

    /**
     * Rows of a document. Amounts as on the document: positive on a credit note, too.
     */
    public static function rows(DatevDocument $document, DocumentResult $result): string
    {
        $rows = '';
        foreach ($result->positions as $position) {
            $rows .= self::line([
                self::TYPES[$document->type] ?? $document->type,
                TableValues::protect($document->number),
                $document->date->format('d.m.Y'),
                TableValues::protect($document->orderNumber),
                TableValues::protect($document->referenceNumber),
                (string) $position['position'],
                (string) $position['invoicePosition'],
                TableValues::protect($position['code']),
                TableValues::protect($position['name']),
                TableWriter::csvCell($position['quantity'], ','),
                ExtfFormat::amount($position['net']),
                TableWriter::csvCell($position['rate'], ','),
                ExtfFormat::amount($position['tax']),
                ExtfFormat::amount($position['gross']),
                TableValues::protect($document->currency),
                $position['account'],
                $position['booked'] ? 'ja' : 'nein',
            ]);
        }

        return $rows;
    }

    /**
     * @param list<string> $cells
     */
    private static function line(array $cells): string
    {
        return implode(';', array_map(static fn (string $cell): string => TableWriter::csvQuote($cell, ';'), $cells)) . "\r\n";
    }
}
