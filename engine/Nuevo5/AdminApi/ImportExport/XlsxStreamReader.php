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
use XMLReader;
use ZipArchive;

/**
 * Reads the first worksheet of an XLSX file row by row (XMLReader on the packed XML), for the article import.
 *
 * PhpSpreadsheet loads a worksheet as a whole; read in parts with a read filter, every part parses the whole sheet
 * again. Measured on 20.12.2026 (10,000 rows x 40 columns, PHP 8.3): 68 s and 60 MB with parts of 500 rows, so an
 * upload ran into the time limit of a request. Streaming needs about one pass: values only, no formats, no formulas
 * calculated (a cell with a formula becomes a {@see TableFormula}); shared strings are kept in memory (bounded by
 * the checked unpacked size). Network access and external entities are off (LIBXML_NONET, no entity substitution).
 *
 * Cells: shared and inline strings and formula results as strings, numbers as int or float (dates are numbers, as
 * PhpSpreadsheet reads them without formats), "b" as bool, errors as their text ("#N/A").
 */
final class XlsxStreamReader
{
    private const NS_RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Rows of the first worksheet: row number => cells (index 0 = column A; missing cells null). Columns beyond
     * $maxColumns are an error ("columns").
     *
     * @return Generator<int, list<string|int|float|bool|TableFormula|null>>
     */
    public static function rows(string $path, int $maxColumns): Generator
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new TableException('format', 'The file is not a valid XLSX file.');
        }
        try {
            [$sheetPath, $stringsPath] = self::parts($zip);
            $strings = $stringsPath !== null ? self::sharedStrings($zip, $stringsPath) : [];
            if ($zip->locateName($sheetPath) === false) {
                throw new TableException('format', 'The file is not a valid XLSX file.');
            }
        } finally {
            $zip->close();
        }

        $reader = new XMLReader();
        if (!@$reader->open('zip://' . $path . '#' . $sheetPath, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new TableException('format', 'The file is not a valid XLSX file.');
        }
        try {
            $rowNumber = 0;
            while (self::read($reader)) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }
                $attribute = $reader->getAttribute('r');
                $rowNumber = $attribute !== null && ctype_digit($attribute) ? (int) $attribute : $rowNumber + 1;
                if ($reader->isEmptyElement) {
                    yield $rowNumber => [];
                    continue;
                }
                yield $rowNumber => self::row($reader, $strings, $maxColumns);
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * Cells of the row the reader is on, until its end tag.
     *
     * @param list<string> $strings
     *
     * @return list<string|int|float|bool|TableFormula|null>
     */
    private static function row(XMLReader $reader, array $strings, int $maxColumns): array
    {
        $cells = [];
        $column = 0;
        $depth = $reader->depth;
        while (self::read($reader)) {
            if (self::isEnd($reader, $depth)) {
                break;
            }
            if (!self::isElement($reader, 'c')) {
                continue;
            }
            $reference = $reader->getAttribute('r');
            $column = $reference !== null && preg_match('/^([A-Z]{1,3})\d*$/', $reference, $match) === 1 ? self::columnIndex($match[1]) : $column + 1;
            if ($column > $maxColumns) {
                throw new TableException('columns', 'The file has too many columns.', $maxColumns);
            }
            $type = $reader->getAttribute('t') ?? 'n';
            $value = null;
            $formula = null;
            $inline = '';
            if (!$reader->isEmptyElement) {
                $cellDepth = $reader->depth;
                while (self::read($reader)) {
                    if (self::isEnd($reader, $cellDepth)) {
                        break;
                    }
                    if (self::isElement($reader, 'v')) {
                        $value = $reader->readString();
                    } elseif (self::isElement($reader, 'f')) {
                        $formula = $reader->readString();
                    } elseif ($type === 'inlineStr' && self::isElement($reader, 't')) {
                        $inline .= $reader->readString();
                    }
                }
            }
            for ($index = \count($cells); $index < $column - 1; ++$index) {
                $cells[] = null;
            }
            $cells[$column - 1] = $formula !== null ? new TableFormula('=' . $formula) : self::value($type, $value, $inline, $strings);
        }

        return array_values($cells);
    }

    /**
     * @param list<string> $strings
     */
    private static function value(string $type, ?string $value, string $inline, array $strings): string|int|float|bool|null
    {
        switch ($type) {
            case 'inlineStr':
                return $inline;
            case 's':
                return $value !== null && ctype_digit($value) ? ($strings[(int) $value] ?? null) : null;
            case 'b':
                return $value === null ? null : $value === '1';
            case 'str':
            case 'e':
            case 'd':
                return $value;
            default:
                if ($value === null || $value === '') {
                    return null;
                }
                if (preg_match('/^-?\d{1,18}$/', $value) === 1) {
                    return (int) $value;
                }

                return is_numeric($value) ? (float) $value : $value;
        }
    }

    /**
     * Paths of the first worksheet and of the shared strings, from the relationships of the package.
     *
     * @return array{0: string, 1: string|null}
     */
    private static function parts(ZipArchive $zip): array
    {
        $workbook = 'xl/workbook.xml';
        foreach (self::relationships($zip, '_rels/.rels', '') as $relationship) {
            if (str_ends_with($relationship['type'], '/officeDocument')) {
                $workbook = $relationship['target'];
                break;
            }
        }
        $directory = str_contains($workbook, '/') ? substr($workbook, 0, (int) strrpos($workbook, '/') + 1) : '';
        $relationships = self::relationships($zip, $directory . '_rels/' . basename($workbook) . '.rels', $directory);

        $content = $zip->getFromName($workbook);
        if ($content === false) {
            throw new TableException('format', 'The file is not a valid XLSX file.');
        }
        $sheetId = null;
        $reader = self::xml($content);
        while (self::read($reader)) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'sheet') {
                $sheetId = $reader->getAttributeNs('id', self::NS_RELATIONSHIPS);
                break;
            }
        }
        $reader->close();

        $sheet = null;
        $strings = null;
        foreach ($relationships as $id => $relationship) {
            if ($id === $sheetId) {
                $sheet = $relationship['target'];
            }
            if (str_ends_with($relationship['type'], '/sharedStrings')) {
                $strings = $relationship['target'];
            }
        }
        if ($sheet === null) {
            throw new TableException('empty', 'The file has no worksheet.');
        }

        return [$sheet, $strings !== null && $zip->locateName($strings) !== false ? $strings : null];
    }

    /**
     * Relationships of a part: id => type and target (path in the package).
     *
     * @return array<string, array{type: string, target: string}>
     */
    private static function relationships(ZipArchive $zip, string $path, string $directory): array
    {
        $content = $zip->getFromName($path);
        if ($content === false) {
            return [];
        }
        $relationships = [];
        $reader = self::xml($content);
        while (self::read($reader)) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'Relationship') {
                continue;
            }
            $target = (string) $reader->getAttribute('Target');
            $target = str_starts_with($target, '/') ? ltrim($target, '/') : $directory . $target;
            $relationships[(string) $reader->getAttribute('Id')] = ['type' => (string) $reader->getAttribute('Type'), 'target' => self::normalize($target)];
        }
        $reader->close();

        return $relationships;
    }

    /**
     * Shared strings: the text of each entry ("t" elements, without phonetic hints "rPh").
     *
     * @return list<string>
     */
    private static function sharedStrings(ZipArchive $zip, string $path): array
    {
        $content = $zip->getFromName($path);
        if ($content === false) {
            return [];
        }
        $strings = [];
        $reader = self::xml($content);
        $current = null;
        $phonetic = 0;
        while (self::read($reader)) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->localName === 'si') {
                    $current = '';
                    if ($reader->isEmptyElement) {
                        $strings[] = '';
                        $current = null;
                    }
                } elseif ($reader->localName === 'rPh' && !$reader->isEmptyElement) {
                    ++$phonetic;
                } elseif ($reader->localName === 't' && $current !== null && $phonetic === 0) {
                    $current .= $reader->readString();
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'rPh') {
                    $phonetic = max(0, $phonetic - 1);
                } elseif ($reader->localName === 'si' && $current !== null) {
                    $strings[] = $current;
                    $current = null;
                }
            }
        }
        $reader->close();

        return $strings;
    }

    private static function xml(string $content): XMLReader
    {
        $reader = XMLReader::XML($content, null, LIBXML_NONET | LIBXML_COMPACT);
        if (!$reader instanceof XMLReader) {
            throw new TableException('format', 'The file is not a valid XLSX file.');
        }

        return $reader;
    }

    /**
     * Next node; a damaged file is an error ("format").
     */
    private static function read(XMLReader $reader): bool
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $read = $reader->read();
            $error = libxml_get_last_error();
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($previous);
        }
        if ($error !== false && $error->level >= LIBXML_ERR_ERROR) {
            throw new TableException('format', 'The file is not a valid XLSX file.');
        }

        return $read;
    }

    /**
     * The reader is on a start tag with this name (a method, so that static analysis does not assume the node of an
     * earlier check after read()).
     */
    private static function isElement(XMLReader $reader, string $name): bool
    {
        return $reader->nodeType === XMLReader::ELEMENT && $reader->localName === $name;
    }

    /**
     * The reader is on the end tag of the element at $depth.
     */
    private static function isEnd(XMLReader $reader, int $depth): bool
    {
        return $reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === $depth;
    }

    /**
     * "B" => 2, "AA" => 27.
     */
    private static function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (\ord($letter) - 64);
        }

        return $index;
    }

    /**
     * Removes "./" and "dir/../" from a path in the package.
     */
    private static function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }
}
