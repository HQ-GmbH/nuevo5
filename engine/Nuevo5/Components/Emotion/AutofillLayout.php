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

namespace Nuevo5\Components\Emotion;

/**
 * Free areas of the grid of a shopping world and the positions of the article tiles in them. Calculates only, for the
 * shop and for the editor.
 *
 * Tiles are set row by row from the top left, only where the whole tile is free. The widest active view decides on the
 * number of articles: its free places in the rows to fill. All other views show the same articles in the same order and
 * grow downwards if their tiles need more room.
 *
 * @phpstan-import-type Tile from AutofillConfig
 *
 * @phpstan-type Area array{startRow: int, startCol: int, endRow: int, endCol: int}
 */
final class AutofillLayout
{
    private readonly int $cols;

    private readonly string $reference;

    /**
     * Occupied cells: view => row => column
     *
     * @var array<string, array<int, array<int, true>>>
     */
    private array $occupied = [];

    /**
     * @var array<string, Tile>
     */
    private array $tiles = [];

    /**
     * @param list<int>                 $devices  numbers of the active devices, see AutofillConfig::VIEWS
     * @param array<string, Tile>       $tiles    size per view
     * @param list<array<string, Area>> $elements fixed elements: area per view in which the element is visible
     */
    public function __construct(int $cols, string $mode, array $devices, private readonly int $rows, array $tiles, array $elements = [])
    {
        $this->cols = max(1, $cols);
        $active = array_values(array_filter($devices, static fn (int $device): bool => isset(AutofillConfig::VIEWS[$device])));
        $this->reference = AutofillConfig::VIEWS[$active === [] ? 0 : min($active)];

        foreach (AutofillConfig::VIEWS as $view) {
            $this->tiles[$view] = [
                'cols' => max(1, min($this->cols, $tiles[$view]['cols'] ?? 1)),
                // Elements of the mode "rows" cannot span several rows
                'rows' => $mode === 'rows' ? 1 : max(1, $tiles[$view]['rows'] ?? 1),
            ];
            $this->occupied[$view] = [];
            foreach ($elements as $areas) {
                if (isset($areas[$view])) {
                    $this->occupy($this->occupied[$view], $areas[$view]);
                }
            }
        }
    }

    /**
     * @param list<int>                 $devices
     * @param list<array<string, Area>> $elements
     */
    public static function fromConfig(AutofillConfig $config, int $cols, string $mode, array $devices, array $elements = []): self
    {
        return new self($cols, $mode, $devices, $config->rows, $config->tiles, $elements);
    }

    /**
     * An entry for every view. One that is missing goes on with the next narrower view, as the style sheet of the shop
     * works from small to large; without a narrower one the basic position applies. The editor follows the same rule.
     *
     * @template T
     *
     * @param array<string, T> $stored by view
     * @param T                $base
     *
     * @return array<string, T>
     */
    public static function allViews(array $stored, mixed $base): array
    {
        $views = [];
        foreach (array_reverse(AutofillConfig::VIEWS) as $view) {
            $base = \array_key_exists($view, $stored) ? $stored[$view] : $base;
            $views[$view] = $base;
        }

        return array_reverse($views);
    }

    /**
     * View whose free places decide on the number of articles
     */
    public function referenceView(): string
    {
        return $this->reference;
    }

    /**
     * Free places in the rows to fill, at most AutofillConfig::MAX_PER_PART
     */
    public function slots(): int
    {
        return min(AutofillConfig::MAX_PER_PART, $this->countSlots());
    }

    /**
     * Free places in the rows to fill, without the limit per part
     */
    public function countSlots(): int
    {
        return \count($this->place($this->reference, null));
    }

    /**
     * Positions of the articles in a view, in the order of the articles; in the reference view at most slots().
     *
     * @return list<Area>
     */
    public function positions(string $view, int $count): array
    {
        return $count < 1 ? [] : $this->place($view, $count);
    }

    /**
     * Free cells down to the last occupied row, if this number of articles is shown
     */
    public function freeCells(string $view, int $count): int
    {
        $occupied = $this->occupied[$view];
        foreach ($this->positions($view, $count) as $area) {
            $this->occupy($occupied, $area);
        }
        if ($occupied === []) {
            return 0;
        }

        return max(array_keys($occupied)) * $this->cols - array_sum(array_map('\count', $occupied));
    }

    /**
     * @param int|null $count null: as many as fit into the rows to fill
     *
     * @return list<Area>
     */
    private function place(string $view, ?int $count): array
    {
        $occupied = $this->occupied[$view];
        $tile = $this->tiles[$view];
        $lastRow = $view === $this->reference ? $this->rows - $tile['rows'] + 1 : \PHP_INT_MAX;
        $areas = [];
        for ($row = 1; $row <= $lastRow; ++$row) {
            for ($col = 1; $col <= $this->cols - $tile['cols'] + 1; ++$col) {
                if ($count !== null && \count($areas) >= $count) {
                    return $areas;
                }
                $area = ['startRow' => $row, 'startCol' => $col, 'endRow' => $row + $tile['rows'] - 1, 'endCol' => $col + $tile['cols'] - 1];
                if ($this->isFree($occupied, $area)) {
                    $this->occupy($occupied, $area);
                    $areas[] = $area;
                }
            }
        }

        return $areas;
    }

    /**
     * @param array<int, array<int, true>> $occupied
     * @param Area                         $area
     */
    private function isFree(array $occupied, array $area): bool
    {
        for ($row = $area['startRow']; $row <= $area['endRow']; ++$row) {
            for ($col = $area['startCol']; $col <= $area['endCol']; ++$col) {
                if (isset($occupied[$row][$col])) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param array<int, array<int, true>> $occupied
     * @param Area                         $area
     */
    private function occupy(array &$occupied, array $area): void
    {
        for ($row = max(1, $area['startRow']); $row <= $area['endRow']; ++$row) {
            for ($col = max(1, $area['startCol']); $col <= min($this->cols, $area['endCol']); ++$col) {
                $occupied[$row][$col] = true;
            }
        }
    }
}
