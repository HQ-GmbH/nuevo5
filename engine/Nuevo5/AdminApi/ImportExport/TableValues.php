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

use DateTimeImmutable;
use Nuevo5\AdminApi\Form\ArticlePriceInput;
use PhpOffice\PhpSpreadsheet\Shared\Date as SpreadsheetDate;
use Throwable;

/**
 * Cells of the import and export of articles: reading a cell for a field type ({@see self::parse()}) and writing a
 * value ({@see self::format()}), with the options of the file.
 *
 * - Numbers: from XLSX as numbers; as text with the decimal separator of the options ("," or "."), thousands
 *   separators only in groups of three ("1.234,56").
 * - Yes/no: 1/0, ja/nein, yes/no, true/false, wahr/falsch, x (case does not matter).
 * - Dates: "YYYY-MM-DD", "DD.MM.YYYY" or a date of a spreadsheet (XLSX); with time "YYYY-MM-DD HH:MM[:SS]" or
 *   "DD.MM.YYYY HH:MM[:SS]".
 * - Price lists: "19,99" (from quantity 1) or graduated "1:19,99|10:17,99" (quantity:price, separated by "|").
 * - Category ids: "3|5|7" (also separated by "," or ";").
 *
 * Text that starts with "=", "+", "-", "@", a tab or a line break is written with a leading apostrophe, so that
 * spreadsheet programs do not run it as a formula (formula injection); reading removes that apostrophe again.
 */
final class TableValues
{
    public const EMPTY = 'empty';

    public const MAX_IDS = 50;

    private const TRUE = ['1', 'ja', 'yes', 'true', 'wahr', 'x', 'j', 'y'];

    private const FALSE = ['0', 'nein', 'no', 'false', 'falsch', 'n'];

    private const FORMULA_START = ['=', '+', '-', '@', "\t", "\r", "\n"];

    /**
     * Value of a cell for a field type: ['value' => …], ['error' => code] or ['empty' => true] for an empty cell.
     *
     * Error codes: "formula", "type", "number", "integer", "boolean", "date", "prices", "ids", "length".
     *
     * @return array{value: mixed}|array{error: string}|array{empty: true}
     */
    public static function parse(string $type, mixed $cell, string $decimal): array
    {
        if ($cell instanceof TableFormula) {
            return ['error' => 'formula'];
        }
        if ($cell === null || (\is_string($cell) && trim($cell) === '')) {
            return ['empty' => true];
        }
        if (\is_string($cell)) {
            $cell = self::unprotect($cell);
        }

        switch ($type) {
            case 'text':
            case 'html':
            case 'supplier':
            case 'select':
            case 'options':
            case 'properties':
            case 'images':
            case 'unit':
                return ['value' => self::text($cell)];
            case 'boolean':
                if (\is_bool($cell)) {
                    return ['value' => $cell];
                }
                $text = mb_strtolower(trim(self::text($cell)));
                if (\in_array($text, self::TRUE, true)) {
                    return ['value' => true];
                }

                return \in_array($text, self::FALSE, true) ? ['value' => false] : ['error' => 'boolean'];
            case 'integer':
                $number = self::number($cell, $decimal);
                if ($number === null || floor($number) !== $number || abs($number) > 2147483647) {
                    return ['error' => 'integer'];
                }

                return ['value' => (int) $number];
            case 'number':
            case 'tax':
                $number = self::number($cell, $decimal);

                return $number === null ? ['error' => 'number'] : ['value' => $number];
            case 'date':
                $date = self::date($cell, false);

                return $date === null ? ['error' => 'date'] : ['value' => $date];
            case 'datetime':
                $date = self::date($cell, true);

                return $date === null ? ['error' => 'date'] : ['value' => $date];
            case 'ids':
                $ids = self::ids($cell);

                return $ids === null ? ['error' => 'ids'] : ['value' => $ids];
            case 'prices':
                $prices = self::prices($cell, $decimal);

                return $prices === null ? ['error' => 'prices'] : ['value' => $prices];
        }

        return ['error' => 'type'];
    }

    /**
     * A value for a file: numbers stay numbers (the writer formats them), yes/no as 1/0, price lists and id lists as
     * text; null stays empty.
     */
    public static function format(string $type, mixed $value, string $decimal): string|int|float|null
    {
        if ($value === null) {
            return null;
        }
        if ($type === 'boolean' || \is_bool($value)) {
            return $value === true || $value === 1 || $value === '1' ? 1 : 0;
        }
        if ($type === 'prices' && \is_array($value)) {
            return self::formatPrices($value, $decimal);
        }
        if ($type === 'ids' && \is_array($value)) {
            return implode('|', array_map(static fn (mixed $id): string => \is_scalar($id) ? (string) $id : '', $value));
        }
        if (\is_int($value) || \is_float($value)) {
            return $value;
        }

        return \is_scalar($value) ? (string) $value : null;
    }

    /**
     * Price list as text: "19,99" for one row from quantity 1, otherwise "1:19,99|10:17,99".
     *
     * @param array<mixed> $rows
     */
    public static function formatPrices(array $rows, string $decimal): ?string
    {
        $parts = [];
        foreach ($rows as $row) {
            if (\is_array($row) && \is_int($row['from'] ?? null) && (\is_float($row['price'] ?? null) || \is_int($row['price'] ?? null))) {
                $parts[] = [$row['from'], self::decimal((float) $row['price'], $decimal)];
            }
        }
        if ($parts === []) {
            return null;
        }
        if (\count($parts) === 1 && $parts[0][0] === 1) {
            return $parts[0][1];
        }

        return implode('|', array_map(static fn (array $part): string => $part[0] . ':' . $part[1], $parts));
    }

    /**
     * A number as text with the decimal separator, without thousands separators and without trailing zeros beyond
     * two decimals ("19,90", "0,125").
     */
    public static function decimal(float $value, string $decimal): string
    {
        $text = number_format($value, 6, '.', '');
        $text = rtrim(rtrim($text, '0'), '.');
        if (!str_contains($text, '.')) {
            $text .= '.00';
        } elseif (\strlen($text) - strpos($text, '.') - 1 === 1) {
            $text .= '0';
        }

        return $decimal === ',' ? str_replace('.', ',', $text) : $text;
    }

    /**
     * Text protected against formula injection (leading apostrophe).
     */
    public static function protect(string $value): string
    {
        return $value !== '' && \in_array($value[0], self::FORMULA_START, true) ? "'" . $value : $value;
    }

    /**
     * Value for a list of the shop: text is protected, numbers stay as they are.
     */
    public static function protectCell(mixed $value): mixed
    {
        return \is_string($value) && preg_match('/^[+-]?[\d.,]+$/', $value) !== 1 ? self::protect($value) : $value;
    }

    /**
     * Removes the apostrophe of {@see self::protect()}.
     */
    public static function unprotect(string $value): string
    {
        return \strlen($value) > 1 && $value[0] === "'" && \in_array($value[1], self::FORMULA_START, true) ? substr($value, 1) : $value;
    }

    /**
     * A number of a cell, or null.
     */
    public static function number(mixed $cell, string $decimal): ?float
    {
        if (\is_int($cell) || \is_float($cell)) {
            return is_finite((float) $cell) ? (float) $cell : null;
        }
        if (!\is_string($cell)) {
            return null;
        }
        $text = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($cell));
        if ($decimal === ',') {
            if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $text) === 1) {
                $text = str_replace('.', '', $text);
            }
            $text = str_replace(',', '.', $text);
        } elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $text) === 1) {
            $text = str_replace(',', '', $text);
        }
        if (preg_match('/^-?\d{1,15}(\.\d{1,10})?$/', $text) !== 1) {
            return null;
        }

        return (float) $text;
    }

    private static function text(mixed $cell): string
    {
        if (\is_float($cell) && floor($cell) === $cell && abs($cell) < 1e15) {
            // e.g. an EAN that a spreadsheet stored as a number
            return \sprintf('%.0f', $cell);
        }
        if (\is_bool($cell)) {
            return $cell ? '1' : '0';
        }

        return \is_scalar($cell) ? (string) $cell : '';
    }

    private static function date(mixed $cell, bool $withTime): ?string
    {
        if (\is_int($cell) || \is_float($cell)) {
            if ($cell < 1 || $cell > 2958465) {
                return null;
            }
            try {
                $date = DateTimeImmutable::createFromMutable(SpreadsheetDate::excelToDateTimeObject((float) $cell));
            } catch (Throwable) {
                return null;
            }

            return $date->format($withTime ? 'Y-m-d H:i:s' : 'Y-m-d');
        }
        if (!\is_string($cell)) {
            return null;
        }
        $text = trim($cell);
        $formats = $withTime
            ? ['!Y-m-d H:i:s', '!Y-m-d H:i', '!d.m.Y H:i:s', '!d.m.Y H:i', '!Y-m-d', '!d.m.Y']
            : ['!Y-m-d', '!d.m.Y', '!Y-m-d H:i:s', '!Y-m-d H:i'];
        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $text);
            if ($date !== false && $date->format(substr($format, 1)) === $text && (int) $date->format('Y') >= 1000) {
                return $date->format($withTime ? 'Y-m-d H:i:s' : 'Y-m-d');
            }
        }

        return null;
    }

    /**
     * @return list<int>|null
     */
    private static function ids(mixed $cell): ?array
    {
        $text = self::text($cell);
        $ids = [];
        foreach (preg_split('/\s*[|,;]\s*/', trim($text)) ?: [] as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('/^[1-9]\d{0,9}$/', $part) !== 1 || (int) $part > 2147483647) {
                return null;
            }
            $ids[(int) $part] = (int) $part;
        }

        return $ids === [] || \count($ids) > self::MAX_IDS ? null : array_values($ids);
    }

    /**
     * @return list<array{from: int, price: float}>|null
     */
    private static function prices(mixed $cell, string $decimal): ?array
    {
        $single = self::number($cell, $decimal);
        if ($single !== null) {
            return [['from' => 1, 'price' => $single]];
        }
        if (!\is_string($cell)) {
            return null;
        }
        $rows = [];
        foreach (explode('|', trim($cell)) as $part) {
            $pieces = explode(':', trim($part));
            if (\count($pieces) !== 2 || preg_match('/^[1-9]\d{0,9}$/', trim($pieces[0])) !== 1) {
                return null;
            }
            $price = self::number($pieces[1], $decimal);
            if ($price === null) {
                return null;
            }
            $rows[] = ['from' => (int) trim($pieces[0]), 'price' => $price];
        }

        return \count($rows) > ArticlePriceInput::MAX_ROWS ? null : $rows;
    }
}
