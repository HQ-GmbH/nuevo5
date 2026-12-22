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

namespace Nuevo5\AdminApi\ImportExport;

use Generator;

/**
 * Writes the files of the article export and the example file of the import: CSV (separator, character set,
 * decimal separator of the options; UTF-8 with byte order mark, so that spreadsheet programs recognise it) or XLSX
 * (row by row, {@see XlsxStreamWriter}).
 *
 * Protection against formula injection (docs/ROADMAP.md, "Sicherheit"): text that starts with "=", "+", "-", "@", a
 * tab or a line break gets a leading apostrophe ({@see TableValues::protect()}); in XLSX every text is also stored
 * as text, never as a formula. Numbers are written as numbers.
 */
final class TableWriter
{
    /**
     * @param list<string>                          $header
     * @param iterable<list<string|int|float|null>> $rows
     */
    public static function write(string $path, string $format, array $header, iterable $rows, string $delimiter, string $encoding, string $decimal, string $sheetName = 'Artikel'): void
    {
        if ($format === 'xlsx') {
            self::xlsx($path, $header, $rows, $sheetName);

            return;
        }
        self::csv($path, $header, $rows, $delimiter, $encoding, $decimal);
    }

    /**
     * @param list<string>                          $header
     * @param iterable<list<string|int|float|null>> $rows
     */
    public static function csv(string $path, array $header, iterable $rows, string $delimiter, string $encoding, string $decimal): void
    {
        if (!\in_array($delimiter, TableReader::DELIMITERS, true) || !\in_array($encoding, TableReader::ENCODINGS, true)) {
            throw new TableException('write', 'Unknown separator or character set.');
        }
        $handle = @fopen($path, 'wb');
        if ($handle === false) {
            throw new TableException('write', 'The file cannot be written.');
        }
        try {
            if ($encoding === 'UTF-8') {
                fwrite($handle, "\u{FEFF}");
            }
            self::csvLine($handle, $header, $delimiter, $encoding, $decimal);
            foreach ($rows as $row) {
                self::csvLine($handle, $row, $delimiter, $encoding, $decimal);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param list<string>                          $header
     * @param iterable<list<string|int|float|null>> $rows
     */
    public static function xlsx(string $path, array $header, iterable $rows, string $sheetName = 'Artikel'): void
    {
        $protected = (static function () use ($rows): Generator {
            foreach ($rows as $row) {
                yield array_map(static fn (string|int|float|null $value): string|int|float|null => \is_string($value) ? TableValues::protect($value) : $value, $row);
            }
        })();
        XlsxStreamWriter::write($path, $sheetName, array_map(TableValues::protect(...), $header), $protected);
    }

    /**
     * Value of a cell in a CSV file.
     */
    public static function csvCell(string|int|float|null $value, string $decimal): string
    {
        if ($value === null) {
            return '';
        }
        if (\is_int($value)) {
            return (string) $value;
        }
        if (\is_float($value)) {
            return TableValues::decimal($value, $decimal);
        }

        return TableValues::protect($value);
    }

    /**
     * Encloses a cell in quotes only where needed (delimiter, quote, line break, as Excel writes); quotes inside are
     * doubled. fputcsv() would also enclose every cell with a space.
     */
    public static function csvQuote(string $cell, string $delimiter): string
    {
        if (strpbrk($cell, $delimiter . "\"\r\n") === false) {
            return $cell;
        }

        return '"' . str_replace('"', '""', $cell) . '"';
    }

    /**
     * @param resource                    $handle
     * @param list<string|int|float|null> $row
     */
    private static function csvLine($handle, array $row, string $delimiter, string $encoding, string $decimal): void
    {
        $cells = [];
        foreach ($row as $value) {
            $cells[] = self::csvQuote(self::csvCell($value, $decimal), $delimiter);
        }
        $line = implode($delimiter, $cells) . "\r\n";
        if ($encoding !== 'UTF-8') {
            $line = (string) mb_convert_encoding($line, $encoding, 'UTF-8');
        }
        if (fwrite($handle, $line) === false) {
            throw new TableException('write', 'The file cannot be written.');
        }
    }
}
