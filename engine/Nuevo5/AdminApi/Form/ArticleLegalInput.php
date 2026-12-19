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

namespace Nuevo5\AdminApi\Form;

/**
 * Legal information of an article (step C3c9, docs/BACKEND-ARCHITEKTUR.md): the attributes of migration 3030 at the
 * main variant (s_articles_attributes), with names for the Admin API and checks that the free text fields of the
 * Ext JS backend do not have.
 *
 * - "identifier" (nuevo5_gpsr_identifier): product identifier, GPSR Art. 19 (c)
 * - "warnings" (nuevo5_gpsr_warnings): warnings and safety information, GPSR Art. 19 (d), plain text
 * - "guaranteeYears" (nuevo5_guarantee_years): durability guarantee of the manufacturer in years, more than two
 * - "guaranteeLabel" (nuevo5_guarantee_label): path of the label image (Implementing Regulation (EU) 2025/1960)
 */
final class ArticleLegalInput
{
    public const COLUMNS = [
        'identifier' => 'nuevo5_gpsr_identifier',
        'warnings' => 'nuevo5_gpsr_warnings',
        'guaranteeYears' => 'nuevo5_guarantee_years',
        'guaranteeLabel' => 'nuevo5_guarantee_label',
    ];

    public const MAX_LENGTH = ['identifier' => 255, 'warnings' => 10000, 'guaranteeYears' => 20, 'guaranteeLabel' => 255];

    /**
     * Checks the fields sent; fields not sent keep their value, null or "" empties a field.
     *
     * @param array<string, mixed> $body
     *
     * @return array{values: array<string, string|null>, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body): array
    {
        $values = [];
        $errors = [];
        foreach ($body as $name => $value) {
            $name = (string) $name;
            if (!isset(self::COLUMNS[$name])) {
                $errors[] = ['field' => $name, 'code' => 'unknown'];
                continue;
            }
            if ($value !== null && !\is_string($value)) {
                $errors[] = ['field' => $name, 'code' => 'type'];
                continue;
            }
            // Line breaks of the warnings stay; the shop prints them escaped
            $value = $value === null ? '' : ($name === 'warnings' ? trim(str_replace("\r\n", "\n", $value)) : trim($value));
            if (mb_strlen($value) > self::MAX_LENGTH[$name]) {
                $errors[] = ['field' => $name, 'code' => 'too_long'];
                continue;
            }
            if ($name === 'guaranteeYears' && $value !== '') {
                $years = self::years($value);
                if ($years === null) {
                    $errors[] = ['field' => $name, 'code' => 'years_format'];
                    continue;
                }
                if ($years <= 2) {
                    // The label is required only for guarantees of more than two years
                    $errors[] = ['field' => $name, 'code' => 'years_min'];
                    continue;
                }
            }
            $values[$name] = $value !== '' ? $value : null;
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Years as entered, e.g. "5", "3,5" or "3.5"; null if not such a number.
     */
    public static function years(string $value): ?float
    {
        if (preg_match('/^\d{1,2}(?:[.,]\d{1,2})?$/', $value) !== 1) {
            return null;
        }

        return (float) str_replace(',', '.', $value);
    }

    /**
     * Hints on the durability guarantee (not errors): the shop needs the years for the text alternative of the
     * label, and a guarantee of more than two years needs the label.
     *
     * @param array<string, string|null> $values all four fields
     *
     * @return list<string> some of "label_without_years", "years_without_label"
     */
    public static function hints(array $values): array
    {
        $years = ($values['guaranteeYears'] ?? null) !== null;
        $label = ($values['guaranteeLabel'] ?? null) !== null;
        if ($label && !$years) {
            return ['label_without_years'];
        }
        if ($years && !$label) {
            return ['years_without_label'];
        }

        return [];
    }
}
