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

namespace Nuevo5\Components\Pdf;

/**
 * Checks what the shop itself can tell about the accessibility of a document. Only without findings its metadata
 * announce PDF/UA-1. This covers what templates and plugins can get wrong, not the whole standard.
 *
 * Not an interface for plugins.
 */
final class StructureCheck
{
    /**
     * @return list<string> findings in English, for the log
     */
    public static function findings(StructureTree $tree, TaggedCpdf $pdf, ?string $language, string $title): array
    {
        $findings = [];
        if ($language === null) {
            $findings[] = 'The language of the document is unknown (lang attribute of <html>).';
        }
        if ($title === '') {
            $findings[] = 'The document has neither a title nor a heading.';
        }
        if ($tree->lost !== []) {
            $findings[] = 'Text without a place in the structure: ' . mb_substr(implode(' | ', $tree->lost), 0, 200);
        }
        foreach ($tree->document->all() as $element) {
            if ($element->role === 'Figure' && (string) $element->alt === '') {
                $findings[] = 'An image has no alternative text (alt attribute).';
            } elseif ($element->role === 'Table') {
                array_push($findings, ...self::tableFindings($element));
            }
        }
        $missing = $pdf->missingGlyphs();
        if ($missing['fonts'] !== []) {
            $findings[] = 'Fonts that are not embedded: ' . implode(', ', $missing['fonts']);
        }
        if ($missing['characters'] !== []) {
            $findings[] = 'Characters missing in the font: ' . implode(' ', $missing['characters']);
        }
        if ($pdf->hasForm()) {
            $findings[] = 'The document contains form fields.';
        }

        return array_values(array_unique($findings));
    }

    /**
     * Every row has the same number of columns, and every filled data cell has a header in its column or row.
     *
     * @return list<string>
     */
    private static function tableFindings(StructureElement $table): array
    {
        $grid = [];
        foreach ($table->elements('TR') as $row => $element) {
            $column = 0;
            $grid[$row] ??= [];
            foreach ($element->elements() as $cell) {
                while (isset($grid[$row][$column])) {
                    ++$column;
                }
                for ($y = $row; $y < $row + $cell->rowSpan; ++$y) {
                    for ($x = $column; $x < $column + $cell->columnSpan; ++$x) {
                        if (isset($grid[$y][$x])) {
                            return ['Cells of a table overlap.'];
                        }
                        $grid[$y][$x] = $cell;
                    }
                }
            }
        }
        if (\count($grid) !== \count($table->elements('TR')) || \count(array_unique(array_map('count', $grid))) > 1) {
            return ['The rows of a table have different numbers of columns.'];
        }

        $headers = [];
        foreach ($grid as $row => $cells) {
            foreach ($cells as $column => $cell) {
                if ($cell->scope === 'Column') {
                    $headers['column'][$column] = true;
                } elseif ($cell->scope === 'Row') {
                    $headers['row'][$row] = true;
                }
            }
        }
        foreach ($grid as $row => $cells) {
            foreach ($cells as $column => $cell) {
                if ($cell->role === 'TD' && $cell->children !== [] && !isset($headers['column'][$column]) && !isset($headers['row'][$row])) {
                    return ['A table has cells without a header (role="columnheader" or role="rowheader").'];
                }
            }
        }

        return [];
    }
}
