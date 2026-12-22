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

use Doctrine\DBAL\Connection;

/**
 * Units of measure in the import and export of articles (field "unit"): a cell names the unit by its short form ("l")
 * or its name ("Liter"), as in "Einkauf und Grundpreis" of the article page. Units are never created by the import.
 *
 * Same spelling comes first ("g" and "G" can be different units), then the comparison without regard to case. More
 * than one unit for a text is an error ("unit_ambiguous"), none as well ("unit_unknown"). The export writes the text
 * that leads back to the same unit: the short form, or the name if the short form is used more than once.
 *
 * Also the check of the base price, which needs unit, content and reference unit ({@see self::missing()}).
 *
 * @phpstan-type UnitRow array{id: int, unit: string, name: string}
 */
final class ImportUnits
{
    /**
     * Fields that together make the base price.
     */
    public const BASE_PRICE_FIELDS = ['unit', 'purchaseUnit', 'referenceUnit'];

    /**
     * @var list<UnitRow>|null
     */
    private ?array $units = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Forgets the units that were read; they are read again when needed.
     */
    public function reset(): void
    {
        $this->units = null;
    }

    /**
     * Unit of a cell. $currentId: the unit the variant has; it stays when the text fits several units and this is one
     * of them, so that an unchanged export changes nothing.
     *
     * @return array{id: int}|array{error: string}
     */
    public function find(string $text, ?int $currentId = null): array
    {
        $ids = self::match($this->units(), $text);
        if (\count($ids) === 1) {
            return ['id' => $ids[0]];
        }
        if ($ids === []) {
            return ['error' => 'unit_unknown'];
        }

        return $currentId !== null && \in_array($currentId, $ids, true) ? ['id' => $currentId] : ['error' => 'unit_ambiguous'];
    }

    /**
     * Text of a unit for a file and for the list of changes, or null without a unit.
     */
    public function text(?int $id): ?string
    {
        return $id === null ? null : self::textOf($this->units(), $id);
    }

    /**
     * Text of the first unit, for the example file; null if the shop has no units.
     */
    public function first(): ?string
    {
        $units = $this->units();

        return $units === [] ? null : self::textOf($units, $units[0]['id']);
    }

    /**
     * Ids of the units a text can mean.
     *
     * @param list<UnitRow> $units
     *
     * @return list<int>
     */
    public static function match(array $units, string $text): array
    {
        $text = self::normalize($text);
        if ($text === '') {
            return [];
        }
        $exact = [];
        $similar = [];
        foreach ($units as $unit) {
            foreach ([$unit['unit'], $unit['name']] as $candidate) {
                $candidate = self::normalize($candidate);
                if ($candidate === $text) {
                    $exact[$unit['id']] = $unit['id'];
                }
                if (mb_strtolower($candidate) === mb_strtolower($text)) {
                    $similar[$unit['id']] = $unit['id'];
                }
            }
        }

        return array_values($exact !== [] ? $exact : $similar);
    }

    /**
     * The short form or the name of a unit, whichever leads back to it alone; otherwise the first of them.
     *
     * @param list<UnitRow> $units
     */
    public static function textOf(array $units, int $id): ?string
    {
        foreach ($units as $unit) {
            if ($unit['id'] !== $id) {
                continue;
            }
            $texts = array_values(array_filter([self::normalize($unit['unit']), self::normalize($unit['name'])], static fn (string $text): bool => $text !== ''));
            foreach ($texts as $text) {
                if (self::match($units, $text) === [$id]) {
                    return $text;
                }
            }

            return $texts[0] ?? null;
        }

        return null;
    }

    /**
     * Fields missing for a base price: none if nothing or everything is given. Zero counts as not given: the
     * shop calculates no base price with it.
     *
     * @return list<string>
     */
    public static function missing(bool $unit, ?float $purchaseUnit, ?float $referenceUnit): array
    {
        // Rounded like the columns (decimal(11,4) and decimal(10,3))
        $given = [
            'unit' => $unit,
            'purchaseUnit' => round($purchaseUnit ?? 0.0, 4) > 0.0,
            'referenceUnit' => round($referenceUnit ?? 0.0, 3) > 0.0,
        ];
        $missing = array_keys($given, false, true);

        return \count($missing) === \count($given) ? [] : $missing;
    }

    /**
     * @return list<UnitRow>
     */
    private function units(): array
    {
        return $this->units ??= array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'unit' => (string) $row['unit'], 'name' => (string) $row['description']],
            $this->connection->fetchAllAssociative('SELECT id, unit, description FROM s_core_units ORDER BY id')
        );
    }

    private static function normalize(string $text): string
    {
        return trim(preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $text) ?? $text);
    }
}
