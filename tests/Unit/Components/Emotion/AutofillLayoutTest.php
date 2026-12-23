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

namespace Shopware\Tests\Unit\Components\Emotion;

use Nuevo5\Components\Emotion\AutofillConfig;
use Nuevo5\Components\Emotion\AutofillLayout;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class AutofillLayoutTest extends TestCase
{
    private const ALL = [0, 1, 2, 3, 4];

    public function testBannerAndTilesBelow(): void
    {
        $layout = new AutofillLayout(4, 'fluid', self::ALL, 3, ['xs' => ['cols' => 2, 'rows' => 1]] + self::tiles(1, 1), [self::everywhere(1, 1, 1, 4)]);

        static::assertSame('xl', $layout->referenceView());
        static::assertSame(8, $layout->slots());
        static::assertSame(['2/1', '2/2', '2/3', '2/4', '3/1', '3/2', '3/3', '3/4'], self::starts($layout->positions('xl', 8)));
        static::assertSame(['2/1', '2/3', '3/1', '3/3', '4/1', '4/3', '5/1', '5/3'], self::starts($layout->positions('xs', 8)));
        static::assertSame(0, $layout->freeCells('xl', 8));
        static::assertSame(2, $layout->freeCells('xl', 6));
        static::assertSame(2, $layout->freeCells('xs', 7));
    }

    public function testMissingViewsFollowTheNextNarrowerOne(): void
    {
        static::assertSame(['xl' => 2, 'l' => null, 'm' => null, 's' => 1, 'xs' => 0], AutofillLayout::allViews(['xl' => 2, 'm' => null, 's' => 1, 'other' => 9], 0));
        static::assertSame(array_fill_keys(AutofillConfig::VIEWS, 5), AutofillLayout::allViews([], 5));
    }

    public function testEmptyWorld(): void
    {
        $layout = new AutofillLayout(4, 'fluid', self::ALL, 8, self::tiles(1, 2));

        static::assertSame(16, $layout->slots());
        static::assertSame(['startRow' => 3, 'startCol' => 2, 'endRow' => 4, 'endCol' => 2], $layout->positions('xl', 16)[5]);
        static::assertSame(0, $layout->freeCells('xl', 0));
        static::assertSame([], $layout->positions('xl', 0));
    }

    public function testFullGridAndTileHigherThanTheRows(): void
    {
        static::assertSame(0, (new AutofillLayout(4, 'fluid', self::ALL, 2, self::tiles(1, 1), [self::everywhere(1, 1, 2, 4)]))->slots());
        static::assertSame(0, (new AutofillLayout(4, 'fluid', self::ALL, 2, self::tiles(1, 3)))->slots());
    }

    public function testLargeTileOnlyWhereItFits(): void
    {
        $layout = new AutofillLayout(4, 'fluid', self::ALL, 4, self::tiles(2, 2), [self::everywhere(1, 2, 1, 2)]);

        static::assertSame(['1/3', '2/1', '3/3'], self::starts($layout->positions('xl', $layout->slots())));
        // Beside the element and below the tile on the left
        static::assertSame(3, $layout->freeCells('xl', 3));
    }

    public function testHiddenElementOccupiesNothing(): void
    {
        $element = self::everywhere(1, 1, 1, 4);
        unset($element['s']);
        $layout = new AutofillLayout(4, 'fluid', self::ALL, 2, self::tiles(1, 1), [$element]);

        static::assertSame(4, $layout->slots());
        static::assertSame('2/1', self::starts($layout->positions('xl', 1))[0]);
        static::assertSame('1/1', self::starts($layout->positions('s', 1))[0]);
    }

    public function testTileWiderThanTheGrid(): void
    {
        $layout = new AutofillLayout(3, 'fluid', self::ALL, 2, self::tiles(9, 1));

        static::assertSame(2, $layout->slots());
        static::assertSame(3, $layout->positions('xl', 1)[0]['endCol']);
    }

    public function testModeRowsHasFlatTiles(): void
    {
        $layout = new AutofillLayout(4, 'rows', self::ALL, 2, self::tiles(1, 2));

        static::assertSame(8, $layout->slots());
        static::assertSame(1, $layout->positions('m', 1)[0]['endRow']);
    }

    public function testReferenceIsTheWidestActiveView(): void
    {
        $tiles = ['xl' => ['cols' => 4, 'rows' => 1], 'm' => ['cols' => 1, 'rows' => 1]] + self::tiles(2, 1);
        $layout = new AutofillLayout(4, 'fluid', [4, 2, 9], 2, $tiles);

        static::assertSame('m', $layout->referenceView());
        static::assertSame(8, $layout->slots());
        // The position in the widest view is the basic one of the element, so it exists without the device
        static::assertCount(8, $layout->positions('xl', 8));
        static::assertSame('xl', (new AutofillLayout(4, 'fluid', [], 2, $tiles))->referenceView());
    }

    public function testLimitPerPart(): void
    {
        $layout = new AutofillLayout(12, 'fluid', self::ALL, 50, self::tiles(1, 1));

        static::assertSame(600, $layout->countSlots());
        static::assertSame(AutofillConfig::MAX_PER_PART, $layout->slots());
    }

    public function testRandomGridsNeverOverlapAndShowTheSameNumber(): void
    {
        $random = new Randomizer(new Mt19937(20261222));
        for ($run = 0; $run < 300; ++$run) {
            $cols = $random->getInt(1, 8);
            $tiles = [];
            foreach (AutofillConfig::VIEWS as $view) {
                $tiles[$view] = ['cols' => $random->getInt(1, 8), 'rows' => $random->getInt(1, 4)];
            }
            $elements = [];
            for ($i = $random->getInt(0, 6); $i > 0; --$i) {
                $areas = [];
                foreach (AutofillConfig::VIEWS as $view) {
                    if ($random->getInt(0, 4) === 0) {
                        continue;
                    }
                    $row = $random->getInt(1, 10);
                    $col = $random->getInt(1, $cols);
                    $areas[$view] = ['startRow' => $row, 'startCol' => $col, 'endRow' => $row + $random->getInt(0, 3), 'endCol' => $random->getInt($col, $cols)];
                }
                $elements[] = $areas;
            }
            $rows = $random->getInt(1, 12);
            $layout = new AutofillLayout($cols, 'fluid', [$random->getInt(0, 4)], $rows, $tiles, $elements);
            $slots = $layout->slots();

            foreach (AutofillConfig::VIEWS as $view) {
                $positions = $layout->positions($view, $slots);
                static::assertCount($slots, $positions);
                $fixed = [];
                foreach ($elements as $areas) {
                    $fixed += isset($areas[$view]) ? self::cells($areas[$view]) : [];
                }
                $seen = [];
                foreach ($positions as $area) {
                    static::assertLessThanOrEqual($cols, $area['endCol']);
                    if ($view === $layout->referenceView()) {
                        static::assertLessThanOrEqual($rows, $area['endRow']);
                    }
                    $cells = self::cells($area);
                    static::assertSame([], array_intersect_key($cells, $fixed + $seen));
                    $seen += $cells;
                }
            }
        }
    }

    /**
     * @return array<string, array{cols: int, rows: int}>
     */
    private static function tiles(int $cols, int $rows): array
    {
        return array_fill_keys(AutofillConfig::VIEWS, ['cols' => $cols, 'rows' => $rows]);
    }

    /**
     * @return array<string, array{startRow: int, startCol: int, endRow: int, endCol: int}>
     */
    private static function everywhere(int $startRow, int $startCol, int $endRow, int $endCol): array
    {
        return array_fill_keys(AutofillConfig::VIEWS, ['startRow' => $startRow, 'startCol' => $startCol, 'endRow' => $endRow, 'endCol' => $endCol]);
    }

    /**
     * @param list<array{startRow: int, startCol: int, endRow: int, endCol: int}> $positions
     *
     * @return list<string>
     */
    private static function starts(array $positions): array
    {
        return array_map(static fn (array $area): string => $area['startRow'] . '/' . $area['startCol'], $positions);
    }

    /**
     * @param array{startRow: int, startCol: int, endRow: int, endCol: int} $area
     *
     * @return array<string, true>
     */
    private static function cells(array $area): array
    {
        $cells = [];
        for ($row = $area['startRow']; $row <= $area['endRow']; ++$row) {
            for ($col = $area['startCol']; $col <= $area['endCol']; ++$col) {
                $cells[$row . '/' . $col] = true;
            }
        }

        return $cells;
    }
}
