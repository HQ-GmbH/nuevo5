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

use Throwable;
use XMLWriter;
use ZipArchive;

/**
 * Writes an XLSX file with one worksheet row by row (XMLWriter into a temporary file, then packed), for the article
 * export and the example file of the import.
 *
 * PhpSpreadsheet keeps every cell of a workbook in memory while writing: measured on 20.12.2026 (10,000 rows x 40
 * columns, PHP 8.3) 334 MB and 12 s, more than the usual memory limit of PHP. Written row by row the memory stays
 * small whatever the number of rows.
 *
 * Text is stored as inline text (never as a formula; the caller protects against formula injection), numbers as
 * numbers; the first row is frozen. Characters that XML does not allow are removed, text is cut to the 32,767
 * characters a cell of Excel holds.
 */
final class XlsxStreamWriter
{
    public const MAX_CELL_LENGTH = 32767;

    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /**
     * @param list<string>                          $header
     * @param iterable<list<string|int|float|null>> $rows
     */
    public static function write(string $path, string $sheetName, array $header, iterable $rows): void
    {
        $sheetFile = tempnam(\dirname($path), 'xlsx');
        if ($sheetFile === false) {
            throw new TableException('write', 'The file cannot be written.');
        }
        try {
            self::sheet($sheetFile, $header, $rows);
            self::pack($path, $sheetFile, $sheetName);
        } finally {
            if (is_file($sheetFile)) {
                unlink($sheetFile);
            }
        }
    }

    /**
     * @param list<string>                          $header
     * @param iterable<list<string|int|float|null>> $rows
     */
    private static function sheet(string $file, array $header, iterable $rows): void
    {
        $writer = new XMLWriter();
        if (!$writer->openUri($file)) {
            throw new TableException('write', 'The file cannot be written.');
        }
        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $writer->startElement('worksheet');
        $writer->writeAttribute('xmlns', self::NS_MAIN);
        $writer->startElement('sheetViews');
        $writer->startElement('sheetView');
        $writer->writeAttribute('workbookViewId', '0');
        $writer->startElement('pane');
        $writer->writeAttribute('ySplit', '1');
        $writer->writeAttribute('topLeftCell', 'A2');
        $writer->writeAttribute('activePane', 'bottomLeft');
        $writer->writeAttribute('state', 'frozen');
        $writer->endElement();
        $writer->endElement();
        $writer->endElement();
        $writer->startElement('sheetData');
        $line = 0;
        foreach ([$header] as $row) {
            self::row($writer, ++$line, $row);
        }
        foreach ($rows as $row) {
            self::row($writer, ++$line, $row);
            if ($line % 1000 === 0) {
                $writer->flush();
            }
        }
        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();
        $writer->flush();
        if (!is_file($file) || filesize($file) === 0) {
            throw new TableException('write', 'The file cannot be written.');
        }
    }

    /**
     * @param list<string|int|float|null> $cells
     */
    private static function row(XMLWriter $writer, int $line, array $cells): void
    {
        $writer->startElement('row');
        $writer->writeAttribute('r', (string) $line);
        foreach (array_values($cells) as $index => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $writer->startElement('c');
            $writer->writeAttribute('r', self::columnName($index + 1) . $line);
            if ((\is_int($value) || \is_float($value)) && is_finite((float) $value)) {
                $writer->writeElement('v', \is_int($value) ? (string) $value : self::float($value));
            } else {
                $writer->writeAttribute('t', 'inlineStr');
                $writer->startElement('is');
                $writer->startElement('t');
                $text = self::text((string) $value);
                if ($text !== trim($text)) {
                    $writer->writeAttribute('xml:space', 'preserve');
                }
                $writer->text($text);
                $writer->endElement();
                $writer->endElement();
            }
            $writer->endElement();
        }
        $writer->endElement();
    }

    private static function pack(string $path, string $sheetFile, string $sheetName): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new TableException('write', 'The file cannot be written.');
        }
        try {
            $name = htmlspecialchars(mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], '', $sheetName), 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $added = $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>')
                && $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>')
                && $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="' . self::NS_MAIN . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="' . ($name !== '' ? $name : 'Sheet1') . '" sheetId="1" r:id="rId1"/></sheets>'
                . '</workbook>')
                && $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>')
                && $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="' . self::NS_MAIN . '">'
                . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                . '</styleSheet>')
                && $zip->addFile($sheetFile, 'xl/worksheets/sheet1.xml');
            if (!$added) {
                throw new TableException('write', 'The file cannot be written.');
            }
        } catch (TableException $exception) {
            $zip->close();
            throw $exception;
        } catch (Throwable) {
            $zip->close();
            throw new TableException('write', 'The file cannot be written.');
        }
        // The temporary sheet is read when the archive is closed
        if (!$zip->close()) {
            throw new TableException('write', 'The file cannot be written.');
        }
    }

    /**
     * Text without the characters XML 1.0 does not allow, at most {@see self::MAX_CELL_LENGTH} characters.
     */
    private static function text(string $value): string
    {
        $value = mb_scrub($value, 'UTF-8');
        $value = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);

        return mb_strlen($value) > self::MAX_CELL_LENGTH ? mb_substr($value, 0, self::MAX_CELL_LENGTH) : $value;
    }

    private static function float(float $value): string
    {
        return var_export($value, true);
    }

    /**
     * 1 => "A", 27 => "AA".
     */
    private static function columnName(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $modulo = ($index - 1) % 26;
            $name = \chr(65 + $modulo) . $name;
            $index = intdiv($index - $modulo, 26);
        }

        return $name;
    }
}
