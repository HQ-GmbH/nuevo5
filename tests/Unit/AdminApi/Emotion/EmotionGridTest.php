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

namespace Shopware\Tests\Unit\AdminApi\Emotion;

use Nuevo5\AdminApi\Emotion\EmotionGrid;
use PHPUnit\Framework\TestCase;

/**
 * Places in the grid: what a change may not do, and what was wrong before and stays allowed.
 *
 * @phpstan-import-type Place from EmotionGrid
 * @phpstan-import-type Grid from EmotionGrid
 * @phpstan-import-type View from EmotionGrid
 */
class EmotionGridTest extends TestCase
{
    /**
     * The templates build the sizes of the pictures from the views in the order of the rows.
     */
    public function testAddedViewsKeepTheOrderOfTheRows(): void
    {
        $view = static fn (int $row): array => ['startRow' => $row, 'startCol' => 1, 'endRow' => $row, 'endCol' => 4, 'visible' => true];
        $stored = [
            ['id' => 11, 'alias' => 'xs', 'view' => $view(1)],
            ['id' => 12, 'alias' => 'n5-wide', 'view' => $view(9)],
            ['id' => 13, 'alias' => 'm', 'view' => $view(3)],
            ['id' => 14, 'alias' => 'xl', 'view' => $view(5)],
        ];
        $rows = static fn (array $sent, array $before): array => array_map(static fn (array $row): array => [$row['id'], $row['alias'], $row['view']['startRow']], EmotionGrid::viewRows($before, $sent));
        static::assertSame([], $rows([], $stored));
        static::assertSame([[13, 'm', 7], [12, 'n5-wide', 8]], $rows(['n5-wide' => $view(8), 'm' => $view(7)], $stored));
        static::assertSame(
            [[11, 'xs', 1], [13, 's', 2], [14, 'm', 3], [null, 'l', 4], [null, 'xl', 6], [12, 'n5-wide', 8]],
            $rows(['xl' => $view(6), 'l' => $view(4), 'n5-wide' => $view(8), 's' => $view(2)], $stored)
        );
        static::assertSame([[null, 'xs', 1], [null, 'xl', 5]], $rows(['xl' => $view(5), 'xs' => $view(1)], []));
        // A view stored twice: nothing moves, so that the shop keeps reading the same row
        $twice = [...$stored, ['id' => 15, 'alias' => 'xl', 'view' => $view(9)]];
        static::assertSame([[null, 's', 2], [14, 'xl', 6]], $rows(['xl' => $view(6), 's' => $view(2)], $twice));
    }

    public function testChangedPlacesMustLieInTheGrid(): void
    {
        $before = self::grid(['a' => self::place([1, 1, 1, 2]), 'b' => self::place([2, 1, 2, 2])]);
        static::assertSame([], EmotionGrid::check($before, $before));

        $after = self::grid(['a' => self::place([1, 4, 1, 5], 'elements.0'), 'b' => self::place([2, 1, 1, 2], 'elements.1')]);
        static::assertSame([
            ['field' => 'elements.0.position', 'code' => 'outside'],
            ['field' => 'elements.1.position', 'code' => 'outside'],
        ], EmotionGrid::check($after, $before));

        $after = self::grid(['a' => self::place([1, 1, 1, 2], 'elements.0', ['xl' => [1, 1, 21, 1, false]])]);
        static::assertSame([['field' => 'elements.0.viewports.xl', 'code' => 'outside']], EmotionGrid::check($after, $before), 'hidden elements count for the height');
    }

    public function testOldMistakesStay(): void
    {
        $places = ['a' => self::place([1, 1, 1, 9], 'elements.0'), 'b' => self::place([1, 1, 2, 2], 'elements.1')];
        static::assertSame([], EmotionGrid::check(self::grid($places), self::grid($places)));
        static::assertSame(['a'], EmotionGrid::outside(self::grid($places)));
        // Fewer rows: the first one was outside before, the second one is now
        static::assertSame([['field' => 'elements.1.position', 'code' => 'outside']], EmotionGrid::check(self::grid($places, 'fluid', 4, 1), self::grid($places)));
    }

    public function testAnElementOutsideItsLimitsCanMoveAsLongAsItsSizeStays(): void
    {
        $limits = ['minCols' => 2, 'minRows' => 1, 'maxCols' => null, 'maxRows' => 2];
        $grid = static fn (array $rect): array => self::grid(['a' => ['limits' => $limits] + self::place($rect, 'elements.0')]);
        $error = [['field' => 'elements.0.position', 'code' => 'size']];
        static::assertSame([], EmotionGrid::check($grid([2, 3, 4, 3]), $grid([1, 1, 3, 1])));
        static::assertSame($error, EmotionGrid::check($grid([1, 1, 4, 1]), $grid([1, 1, 3, 1])));
        static::assertSame([], EmotionGrid::check($grid([1, 1, 2, 2]), $grid([1, 1, 3, 1])));
        static::assertSame($error, EmotionGrid::check($grid([1, 1, 1, 1]), null));
    }

    public function testOnlyChangedElementsMayNotOverlap(): void
    {
        $places = ['a' => self::place([1, 1, 2, 2], 'elements.0'), 'b' => self::place([1, 1, 2, 2], 'elements.1'), 'c' => self::place([3, 1, 3, 1], 'elements.2')];
        $before = self::grid($places);
        $after = self::grid(['c' => self::place([2, 2, 2, 2], 'elements.2')] + $places);
        static::assertSame([['field' => 'elements.2.position', 'code' => 'overlap']], EmotionGrid::check($after, $before));
        $hidden = self::grid(['c' => self::place([3, 1, 3, 1], 'elements.2', ['xs' => [2, 2, 2, 2, false]])] + $places);
        static::assertSame([], EmotionGrid::check($hidden, $before));
    }

    /**
     * A view without a row shows the next narrower one, so a change there counts for it as well.
     */
    public function testViewsWithoutARowFollowTheNarrowerOne(): void
    {
        $places = ['a' => self::place([1, 1, 1, 1], 'elements.0'), 'b' => self::place([1, 2, 1, 2], 'elements.1', ['xl' => [5, 1, 5, 1, true]])];
        $after = self::grid(['a' => self::place([1, 1, 1, 1], 'elements.0', ['m' => [5, 1, 5, 1, true]])] + $places);
        static::assertSame([['field' => 'elements.0.viewports.m', 'code' => 'overlap']], EmotionGrid::check($after, self::grid($places)));
    }

    public function testRowsAndLimits(): void
    {
        $limits = ['minCols' => 2, 'minRows' => 1, 'maxCols' => null, 'maxRows' => 2];
        $place = self::place([1, 1, 3, 1], 'elements.0');
        $place['limits'] = $limits;
        static::assertSame([['field' => 'elements.0.position', 'code' => 'size']], EmotionGrid::check(self::grid(['n0' => $place]), null));
        static::assertSame([['field' => 'elements.0.position', 'code' => 'row_mode'], ['field' => 'elements.0.position', 'code' => 'size']], EmotionGrid::check(self::grid(['n0' => $place], 'rows'), null));
    }

    public function testElementsThatWereNotSentBelongToTheSetting(): void
    {
        $places = ['a' => self::place([1, 1, 3, 4])];
        $before = self::grid($places);
        static::assertSame([['field' => 'settings.cols', 'code' => 'outside']], EmotionGrid::check(self::grid($places, 'fluid', 3), $before));
        static::assertSame([['field' => 'settings.rows', 'code' => 'outside']], EmotionGrid::check(self::grid($places, 'fluid', 4, 2), $before));
        static::assertSame([['field' => 'settings.mode', 'code' => 'row_mode']], EmotionGrid::check(self::grid($places, 'rows'), $before));
    }

    /**
     * @param array<array-key, Place> $places
     *
     * @return Grid
     */
    private static function grid(array $places, string $mode = 'fluid', int $cols = 4, int $rows = 20): array
    {
        return ['mode' => $mode, 'cols' => $cols, 'rows' => $rows, 'places' => $places];
    }

    /**
     * @param array{int, int, int, int}                      $position
     * @param array<string, array{int, int, int, int, bool}> $views
     *
     * @return Place
     */
    private static function place(array $position, ?string $field = null, array $views = []): array
    {
        [$startRow, $startCol, $endRow, $endCol] = $position;

        return [
            'position' => ['startRow' => $startRow, 'startCol' => $startCol, 'endRow' => $endRow, 'endCol' => $endCol],
            'viewports' => array_map(static fn (array $view): array => ['startRow' => $view[0], 'startCol' => $view[1], 'endRow' => $view[2], 'endCol' => $view[3], 'visible' => $view[4]], $views),
            'limits' => null,
            'field' => $field,
        ];
    }
}
