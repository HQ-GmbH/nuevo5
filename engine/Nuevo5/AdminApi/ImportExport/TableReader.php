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
use ZipArchive;

/**
 * Reads the rows of a CSV or XLSX file for the article import. The first row is the header (names of the columns).
 *
 * CSV: separator ";", ",", tab or "|", quotes '"', character set UTF-8 (a byte order mark is removed), Windows-1252
 * or ISO-8859-15. Without options both are detected from the start of the file.
 *
 * XLSX: only the first worksheet, values only (no formats, no formulas calculated; a formula cell becomes a
 * {@see TableFormula}), read row by row ({@see XlsxStreamReader}), so that large files need neither all cells in
 * memory nor much time. Before reading, the unpacked size of the file is checked (protection against packed files
 * that unpack to a huge size).
 *
 * Completely empty rows are skipped. Cells are strings for CSV; for XLSX strings, numbers or yes/no.
 */
final class TableReader
{
    public const FORMATS = ['csv', 'xlsx'];

    public const DELIMITERS = [';', ',', "\t", '|'];

    public const ENCODINGS = ['UTF-8', 'Windows-1252', 'ISO-8859-15'];

    public const MAX_COLUMNS = 200;

    /**
     * The unpacked content of an XLSX file may be this many times larger than the limit for files.
     */
    public const UNPACKED_FACTOR = 20;

    /**
     * Upper limit of the unpacked content of an XLSX file, whatever the limit for files.
     */
    public const MAX_UNPACKED = 1024 * 1024 * 1024;

    /**
     * Format by the extension of a file name, or null.
     */
    public static function formatOf(string $fileName): ?string
    {
        $extension = strtolower(pathinfo($fileName, \PATHINFO_EXTENSION));

        return match ($extension) {
            'csv', 'txt' => 'csv',
            'xlsx' => 'xlsx',
            default => null,
        };
    }

    /**
     * Separator and character set of a CSV file, from its first 64 KB.
     *
     * @return array{delimiter: string, encoding: string}
     */
    public static function detect(string $path): array
    {
        $start = (string) @file_get_contents($path, false, null, 0, 65536);
        $firstLine = strtok(str_replace("\r", "\n", $start), "\n");
        $firstLine = \is_string($firstLine) ? $firstLine : '';
        $best = ';';
        $bestCount = 0;
        foreach (self::DELIMITERS as $delimiter) {
            $count = substr_count($firstLine, $delimiter);
            if ($count > $bestCount) {
                $best = $delimiter;
                $bestCount = $count;
            }
        }
        // A cut multi-byte character at the end of the 64 KB is not an error
        $encoding = mb_check_encoding(\strlen($start) === 65536 ? substr($start, 0, -4) : $start, 'UTF-8') ? 'UTF-8' : 'Windows-1252';

        return ['delimiter' => $best, 'encoding' => $encoding];
    }

    /**
     * Rows of a file, the header first; at most $maxRows rows after the header (more: "rows").
     *
     * @return Generator<int, list<string|int|float|bool|TableFormula|null>> line number (1 = header) => cells
     */
    public static function rows(string $path, string $format, string $delimiter, string $encoding, int $maxRows, int $maxFileSize): Generator
    {
        $size = @filesize($path);
        if ($size === false) {
            throw new TableException('format', 'The file cannot be read.');
        }
        if ($size > $maxFileSize) {
            throw new TableException('size', 'The file is too large.', $maxFileSize);
        }

        return $format === 'xlsx' ? self::xlsxRows($path, $maxRows, $maxFileSize) : self::csvRows($path, $delimiter, $encoding, $maxRows);
    }

    /**
     * @return Generator<int, list<string|int|float|bool|TableFormula|null>>
     */
    private static function csvRows(string $path, string $delimiter, string $encoding, int $maxRows): Generator
    {
        if (!\in_array($delimiter, self::DELIMITERS, true) || !\in_array($encoding, self::ENCODINGS, true)) {
            throw new TableException('format', 'Unknown separator or character set.');
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new TableException('format', 'The file cannot be read.');
        }
        try {
            $line = 0;
            $rows = 0;
            while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                ++$line;
                if ($cells === [null] || array_filter($cells, static fn (?string $cell): bool => $cell !== null && trim($cell) !== '') === []) {
                    if ($line === 1) {
                        throw new TableException('empty', 'The first row must name the columns.');
                    }
                    continue;
                }
                if (\count($cells) > self::MAX_COLUMNS) {
                    throw new TableException('columns', 'The file has too many columns.', self::MAX_COLUMNS);
                }
                $converted = [];
                foreach ($cells as $index => $cell) {
                    $cell ??= '';
                    if ($line === 1 && $index === 0 && str_starts_with($cell, "\u{FEFF}")) {
                        $cell = substr($cell, 3);
                    }
                    if ($encoding === 'UTF-8') {
                        if (!mb_check_encoding($cell, 'UTF-8')) {
                            throw new TableException('encoding', \sprintf('Row %d is not valid UTF-8; choose the character set of the file.', $line));
                        }
                    } else {
                        $cell = mb_convert_encoding($cell, 'UTF-8', $encoding);
                    }
                    $converted[] = $cell;
                }
                if ($line > 1 && ++$rows > $maxRows) {
                    throw new TableException('rows', 'The file has too many rows.', $maxRows);
                }
                yield $line => $converted;
            }
            if ($line === 0) {
                throw new TableException('empty', 'The file is empty.');
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return Generator<int, list<string|int|float|bool|TableFormula|null>>
     */
    private static function xlsxRows(string $path, int $maxRows, int $maxFileSize): Generator
    {
        self::checkUnpackedSize($path, min(self::MAX_UNPACKED, $maxFileSize * self::UNPACKED_FACTOR));
        $rows = 0;
        $header = false;
        foreach (XlsxStreamReader::rows($path, self::MAX_COLUMNS) as $row => $cells) {
            $filled = false;
            foreach ($cells as $value) {
                if ($value !== null && $value !== '') {
                    $filled = true;
                    break;
                }
            }
            if (!$filled) {
                if (!$header) {
                    throw new TableException('empty', 'The first row must name the columns.');
                }
                continue;
            }
            if ($header && ++$rows > $maxRows) {
                throw new TableException('rows', 'The file has too many rows.', $maxRows);
            }
            $header = true;
            yield $row => $cells;
        }
        if (!$header) {
            throw new TableException('empty', 'The first worksheet is empty.');
        }
    }

    private static function checkUnpackedSize(string $path, int $max): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new TableException('format', 'The file is not a valid XLSX file.');
        }
        try {
            $total = 0;
            for ($index = 0; $index < $zip->numFiles; ++$index) {
                $stat = $zip->statIndex($index);
                $total += $stat === false ? 0 : (int) $stat['size'];
                if ($total > $max) {
                    throw new TableException('size', 'The unpacked content of the file is too large.', $max);
                }
            }
        } finally {
            $zip->close();
        }
    }
}
