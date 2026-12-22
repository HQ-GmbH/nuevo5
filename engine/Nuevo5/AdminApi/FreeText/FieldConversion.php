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

namespace Nuevo5\AdminApi\FreeText;

use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface as Type;

/**
 * What happens to stored values when the type of a field changes. MySQL and MariaDB convert a column without asking:
 * "red" becomes the number 0, "31.12.2026" becomes an empty date. Values that cannot be converted are therefore found
 * with SQL conditions before, shown to the user and emptied instead of being turned into wrong values.
 *
 * %s in the conditions is the quoted column.
 */
final class FieldConversion
{
    private const TEXTS = [Type::TYPE_STRING, Type::TYPE_TEXT, Type::TYPE_HTML, Type::TYPE_COMBOBOX, Type::TYPE_SINGLE_SELECTION, Type::TYPE_MULTI_SELECTION];

    /**
     * Columns up to 65,535 bytes (TEXT); the other texts have up to 16 MB (MEDIUMTEXT)
     */
    private const SHORT_TEXTS = [Type::TYPE_STRING, Type::TYPE_TEXT, Type::TYPE_SINGLE_SELECTION];

    private const EMPTY_VALUES = "('', '0000-00-00', '0000-00-00 00:00:00')";

    private const DATE = '[0-9]{4}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])';

    /**
     * @param string|null $emptied   condition: the value cannot be converted and is emptied
     * @param string|null $shortened condition: a part of the value gets lost (decimals, time, end of the text, further records)
     * @param string|null $unfit     condition: the value stays stored, but the new type cannot show it
     * @param string|null $rewrite   expression of the new value, for values that need another notation
     */
    private function __construct(
        public readonly ?string $emptied,
        public readonly ?string $shortened,
        public readonly ?string $unfit,
        public readonly ?string $rewrite,
        private readonly string $filled,
    ) {
    }

    /**
     * @param bool $sameRecords both types select the same kind of record
     */
    public static function between(string $from, string $to, bool $sameRecords = false): self
    {
        $filled = self::filled($from);
        if ($from === $to) {
            $changedRecords = \in_array($to, [Type::TYPE_SINGLE_SELECTION, Type::TYPE_MULTI_SELECTION], true) && !$sameRecords;

            return new self(null, null, $changedRecords ? $filled : null, null, $filled);
        }

        $text = 'CAST(%s AS CHAR)';
        $emptied = match ($to) {
            Type::TYPE_INTEGER => $from === Type::TYPE_FLOAT
                ? 'ROUND(%s) NOT BETWEEN -2147483648 AND 2147483647'
                : "IF({$text} REGEXP '^-?[0-9]{1,10}\$', CAST({$text} AS SIGNED) NOT BETWEEN -2147483648 AND 2147483647, 1)",
            Type::TYPE_FLOAT => \in_array($from, [Type::TYPE_INTEGER, Type::TYPE_BOOLEAN], true)
                ? null
                : "{$text} NOT REGEXP '^-?[0-9]{1,15}([.][0-9]{1,15})?\$'",
            Type::TYPE_BOOLEAN => "{$text} NOT IN ('0', '1')",
            Type::TYPE_DATE, Type::TYPE_DATETIME => \in_array($from, [Type::TYPE_DATE, Type::TYPE_DATETIME], true)
                ? null
                : "IF({$text} REGEXP '^" . self::DATE . "( ([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?)?\$', SUBSTRING({$text}, 9, 2) > DAY(LAST_DAY(CONCAT(LEFT({$text}, 8), '01'))), 1)",
            default => null,
        };

        $shortened = null;
        $rewrite = null;
        if ($from === Type::TYPE_FLOAT && $to === Type::TYPE_INTEGER) {
            $shortened = '%s <> ROUND(%s)';
        } elseif ($from === Type::TYPE_DATETIME && $to === Type::TYPE_DATE) {
            $shortened = "TIME(%s) <> '00:00:00'";
        } elseif (\in_array($from, self::TEXTS, true) && $to === Type::TYPE_DATE) {
            $shortened = "LENGTH({$text}) > 10 AND SUBSTRING({$text}, 12) NOT IN ('00:00', '00:00:00')";
            $rewrite = "LEFT({$text}, 10)";
        } elseif ($from === Type::TYPE_MULTI_SELECTION && $to === Type::TYPE_SINGLE_SELECTION && $sameRecords) {
            // "|17|21|": the first record stays
            $shortened = "TRIM(BOTH '|' FROM %s) LIKE '%%|%%'";
            $rewrite = "SUBSTRING_INDEX(TRIM(BOTH '|' FROM %s), '|', 1)";
        } elseif ($from === Type::TYPE_SINGLE_SELECTION && $to === Type::TYPE_MULTI_SELECTION && $sameRecords) {
            $rewrite = "CONCAT('|', TRIM(BOTH '|' FROM %s), '|')";
        } elseif (\in_array($from, self::TEXTS, true) && \in_array($to, self::SHORT_TEXTS, true)) {
            // Also from the short texts: columns of older plugins can be larger than their type says
            $shortened = 'LENGTH(%s) > 65535';
        }

        $unfit = match ($to) {
            Type::TYPE_COMBOBOX => $filled,
            Type::TYPE_SINGLE_SELECTION, Type::TYPE_MULTI_SELECTION => $sameRecords ? null : $filled,
            default => null,
        };

        return new self($emptied, $shortened, $unfit, $rewrite, $filled);
    }

    /**
     * Condition: the field has a value. "No" of a checkbox counts as empty, because it is what every record starts with.
     */
    public static function filled(string $type): string
    {
        return $type === Type::TYPE_BOOLEAN
            ? 'COALESCE(%s, 0) <> 0'
            : '(%s IS NOT NULL AND CAST(%s AS CHAR) NOT IN ' . self::EMPTY_VALUES . ')';
    }

    /**
     * Condition of the values that are not taken over at all.
     */
    public function lost(): string
    {
        return $this->emptied === null ? '0' : "({$this->filled} AND ({$this->emptied}))";
    }

    /**
     * Condition of the values of which only a part is taken over.
     */
    public function partlyLost(): string
    {
        return $this->shortened === null ? '0' : "({$this->filled} AND NOT {$this->lost()} AND ({$this->shortened}))";
    }

    /**
     * Assignment before the column is converted, null if MySQL converts all values correctly by itself.
     *
     * @return array{condition: string, value: string}|null
     */
    public function preparation(): ?array
    {
        if ($this->emptied === null && $this->rewrite === null) {
            return null;
        }
        $keep = $this->rewrite ?? '%s';
        $drop = $this->emptied === null ? '0' : "(NOT {$this->filled} OR ({$this->emptied}))";

        return [
            'condition' => $this->rewrite === null ? "(%s IS NOT NULL AND {$drop})" : '%s IS NOT NULL',
            'value' => "IF({$drop}, NULL, IF({$this->filled}, {$keep}, %s))",
        ];
    }

    /**
     * Puts the quoted column into a condition.
     */
    public static function on(string $expression, string $quotedColumn): string
    {
        return str_replace(['%s', '%%'], [$quotedColumn, '%'], $expression);
    }
}
