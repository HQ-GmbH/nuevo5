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

namespace Nuevo5\Components\PropertySlider;

use Nuevo5\Math\Rounding;

/**
 * Number of each value of a property for the slider in the filter (docs/backend/properties.md). A number entered by
 * hand counts first. Otherwise the text has to be exactly one number, optionally followed by a unit. Everything that
 * can be read in more than one way has no number but a reason, so nobody finds an article at a wrong place.
 *
 * @phpstan-type NumberOfValue array{number: float|null, source: 'manual'|'text'|null, reason: 'none'|'ambiguous'|'unit'|null, suggestion: float|null}
 */
final class PropertyNumbers
{
    /**
     * Decimals and largest number of the column s_filter_values.numeric_value
     */
    public const DECIMALS = 4;
    public const MAX = 999999999999.0;

    /**
     * Not exactly one number, e.g. "10-20 cm", "M8" or "red"
     */
    public const REASON_NONE = 'none';

    /**
     * "1.500" is 1500 or 1.5
     */
    public const REASON_AMBIGUOUS = 'ambiguous';

    /**
     * Another unit than the property or, if the property has none, than other values
     */
    public const REASON_UNIT = 'unit';

    private const UNIT_NAMES = ['zoll' => '"', 'inch' => '"', 'liter' => 'l', 'litre' => 'l', 'gramm' => 'g', 'meter' => 'm'];

    /**
     * Units that differ only in "m" (milli) and "M" (mega)
     */
    private const MILLI_OR_MEGA = ['mw', 'mwh', 'mv', 'mva', 'mj', 'mn', 'mpa'];

    /**
     * Units that can be converted into each other, for suggestions only
     */
    private const CONVERSIONS = [
        ['mm' => 1.0, 'cm' => 10.0, 'dm' => 100.0, 'm' => 1000.0, 'km' => 1000000.0, '"' => 25.4],
        ['mg' => 0.001, 'g' => 1.0, 'kg' => 1000.0, 't' => 1000000.0],
        ['ml' => 1.0, 'cl' => 10.0, 'dl' => 100.0, 'l' => 1000.0],
    ];

    /**
     * @param list<array{id: int, value: string, number: float|null}> $values all values of one property; "number" is the one entered by hand
     * @param string                                                  $unit   unit of the property in the language of the values
     *
     * @return array<int, NumberOfValue> by the id of the value
     */
    public static function of(array $values, string $unit): array
    {
        $texts = [];
        $units = [];
        foreach ($values as $value) {
            if ($value['number'] === null) {
                $texts[$value['id']] = $text = self::read($value['value']);
                if ($text !== null && $text['unit'] !== '') {
                    $units[$text['unit']] = true;
                }
            }
        }
        $expected = self::unitKey($unit);

        $numbers = [];
        foreach ($values as $value) {
            if ($value['number'] !== null) {
                $numbers[$value['id']] = ['number' => $value['number'], 'source' => 'manual', 'reason' => null, 'suggestion' => null];
                continue;
            }
            $text = $texts[$value['id']] ?? null;
            if ($text === null) {
                $numbers[$value['id']] = self::without(self::REASON_NONE, null);
            } elseif ($text['unit'] !== '' && ($expected !== '' ? $text['unit'] !== $expected : \count($units) > 1)) {
                $numbers[$value['id']] = self::without(self::REASON_UNIT, $text['ambiguous'] ? null : self::convert($text['number'], $text['unit'], $expected));
            } elseif ($text['ambiguous']) {
                $numbers[$value['id']] = self::without(self::REASON_AMBIGUOUS, $text['number']);
            } else {
                $numbers[$value['id']] = ['number' => $text['number'], 'source' => 'text', 'reason' => null, 'suggestion' => null];
            }
        }

        return $numbers;
    }

    /**
     * @param self::REASON_* $reason
     *
     * @return NumberOfValue
     */
    private static function without(string $reason, ?float $suggestion): array
    {
        return ['number' => null, 'source' => null, 'reason' => $reason, 'suggestion' => $suggestion];
    }

    /**
     * @return array{number: float, ambiguous: bool, unit: string}|null null if the text is not one number with an optional unit
     */
    private static function read(string $text): ?array
    {
        $text = trim((string) preg_replace('/[\s\x{00A0}\x{2007}\x{2009}\x{202F}]+/u', ' ', $text));
        $text = str_replace(["\u{2212}", "\u{2019}"], ['-', "'"], $text);
        if (preg_match('/^([+-]?) ?(\d{1,3}(?:[ \']\d{3})+(?:[.,]\d+)?|[\d.,]*\d)(?!\d)(.*)$/uD', $text, $parts) !== 1) {
            return null;
        }
        $rest = trim($parts[3]);
        if ($rest !== '') {
            // m2 and m³ are units; any other digit or fraction means that there is a second number
            $letters = (string) preg_replace('/(?<=\p{L})[23\x{00B2}\x{00B3}]/u', '', $rest);
            if (preg_match('/[\d\p{No}]/u', $letters) === 1 || preg_match('/^[.,:;\/*+–-]/u', $rest) === 1 || preg_match('/[\p{L}\p{Sc}%°"\'\x{2030}\x{2032}\x{2033}]/u', $rest) !== 1) {
                return null;
            }
        }

        $digits = $parts[2];
        $ambiguous = false;
        if (preg_match('/[ \']/', $digits) === 1) {
            $digits = str_replace([' ', "'", ','], ['', '', '.'], $digits);
        } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+,\d+$/D', $digits) === 1) {
            $digits = str_replace(['.', ','], ['', '.'], $digits);
        } elseif (preg_match('/^\d{1,3}(?:,\d{3})+\.\d+$/D', $digits) === 1) {
            $digits = str_replace(',', '', $digits);
        } elseif (preg_match('/^\d{1,3}(?:(?:\.\d{3}){2,}|(?:,\d{3}){2,})$/D', $digits) === 1) {
            $digits = str_replace(['.', ','], '', $digits);
        } elseif (preg_match('/^[1-9]\d{0,2}[.,]\d{3}$/D', $digits) === 1) {
            // The suggestion follows the German notation
            $ambiguous = true;
            $digits = str_replace(['.', ','], ['', '.'], $digits);
        } elseif (preg_match('/^\d*[.,]?\d+$/D', $digits) === 1) {
            $digits = str_replace(',', '.', $digits);
        } else {
            return null;
        }
        $number = Rounding::round((float) $digits, self::DECIMALS);
        if ($number > self::MAX) {
            return null;
        }

        return ['number' => $parts[1] === '-' && $number > 0 ? -$number : $number, 'ambiguous' => $ambiguous, 'unit' => self::unitKey($rest)];
    }

    /**
     * Same key for the same unit: "MM", "mm." and "mm", "m²" and "m2", "Zoll" and the inch sign.
     */
    private static function unitKey(string $unit): string
    {
        $key = str_replace([' ', "\u{00A0}", '.', "\u{2033}", "''", "\u{2032}", "\u{00B2}", "\u{00B3}"], ['', '', '', '"', '"', "'", '2', '3'], mb_strtolower($unit));
        if (\in_array($key, self::MILLI_OR_MEGA, true) && str_starts_with(trim($unit), 'M')) {
            return 'M' . substr($key, 1);
        }

        return self::UNIT_NAMES[$key] ?? $key;
    }

    private static function convert(float $number, string $from, string $to): ?float
    {
        foreach (self::CONVERSIONS as $factors) {
            if (isset($factors[$from], $factors[$to])) {
                $converted = Rounding::round($number * $factors[$from] / $factors[$to], self::DECIMALS);

                return abs($converted) <= self::MAX ? $converted : null;
            }
        }

        return null;
    }
}
