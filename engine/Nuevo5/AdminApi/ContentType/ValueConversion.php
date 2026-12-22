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

namespace Nuevo5\AdminApi\ContentType;

use Doctrine\DBAL\Types\Types;
use Nuevo5\AdminApi\FreeText\FieldConversion;
use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface as FreeText;

/**
 * What happens to the stored values when a field gets another kind of input. Plain values follow the rules of the free
 * text fields (FieldConversion): what cannot be converted is counted before and emptied, never turned into a wrong
 * value. Links to records only survive if the new field links to the same records.
 *
 * %s in the conditions is the quoted column, see FieldConversion::on().
 */
final class ValueConversion
{
    /**
     * Length of the columns for short texts, selections and lists of records
     */
    public const SHORT_TEXT = 255;

    private const FILLED_LINK = "(%s IS NOT NULL AND CAST(%s AS CHAR) NOT IN ('', '0', '|', '||'))";

    /**
     * @param string $filled    condition: the field has a value
     * @param string $lost      condition: the value cannot be taken over
     * @param string $shortened condition: only a part of the value is taken over
     * @param string $value     expression of the new value, "%s": the column can stay as it is
     * @param bool   $toText    the new field takes any text
     */
    private function __construct(
        public readonly string $filled,
        public readonly string $lost,
        public readonly string $shortened,
        public readonly string $value,
        private readonly bool $toText = false,
    ) {
    }

    public static function between(FieldType $from, FieldType $to): self
    {
        $filled = self::filled($from);
        if ($from->isLink() || $to->isLink()) {
            if ($from->source() !== $to->source()) {
                return new self($filled, $filled, '0', 'NULL');
            }
            if ($from->multiple === $to->multiple) {
                return new self($filled, '0', '0', '%s');
            }

            // "|17|21|" is a list, 17 a single record; a single one keeps the first
            return $to->multiple
                ? new self($filled, '0', '0', "IF({$filled}, CONCAT('|', CAST(%s AS CHAR), '|'), NULL)")
                : new self($filled, '0', "({$filled} AND TRIM(BOTH '|' FROM %s) LIKE '%%|%%')", "IF({$filled}, SUBSTRING_INDEX(TRIM(BOTH '|' FROM %s), '|', 1), NULL)");
        }

        $source = self::freeText($from->dbal);
        $target = self::freeText($to->dbal);
        if ($from->dbal === $to->dbal || ($source !== null && $source === $target)) {
            return new self($filled, '0', '0', '%s');
        }
        if ($source === null || $target === null) {
            // A column of a plugin nobody here knows how to convert
            return new self($filled, $filled, '0', 'NULL');
        }
        if ($target === FreeText::TYPE_STRING) {
            $length = self::SHORT_TEXT;

            return $source === FreeText::TYPE_HTML
                ? new self($filled, '0', "({$filled} AND CHAR_LENGTH(%s) > {$length})", "LEFT(%s, {$length})", true)
                : new self($filled, '0', '0', 'CAST(%s AS CHAR)', true);
        }
        $conversion = FieldConversion::between($source, $target);

        return new self($filled, $conversion->lost(), $conversion->partlyLost(), $conversion->preparation()['value'] ?? 'CAST(%s AS CHAR)', $target === FreeText::TYPE_HTML);
    }

    /**
     * Condition: the field has a value. "No" and the number 0 of a link count as empty.
     */
    public static function filled(FieldType $type): string
    {
        return $type->isLink() ? self::FILLED_LINK : FieldConversion::filled(self::freeText($type->dbal) ?? FreeText::TYPE_HTML);
    }

    public function keepsColumn(): bool
    {
        return $this->value === '%s';
    }

    /**
     * Translated values are stored outside of the table, without a limit of their length. Texts still fit as they are.
     */
    public function keepsTranslations(): bool
    {
        return $this->toText || $this->keepsColumn();
    }

    /**
     * The free text field with the same values.
     */
    private static function freeText(string $dbal): ?string
    {
        return match ($dbal) {
            Types::STRING => FreeText::TYPE_STRING,
            Types::TEXT => FreeText::TYPE_HTML,
            Types::INTEGER => FreeText::TYPE_INTEGER,
            Types::FLOAT => FreeText::TYPE_FLOAT,
            Types::BOOLEAN => FreeText::TYPE_BOOLEAN,
            Types::DATE_MUTABLE, Types::DATE_IMMUTABLE => FreeText::TYPE_DATE,
            Types::DATETIME_MUTABLE, Types::DATETIME_IMMUTABLE => FreeText::TYPE_DATETIME,
            default => null,
        };
    }
}
