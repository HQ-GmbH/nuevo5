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

namespace Nuevo5\AdminApi\Emotion;

/**
 * Rules for the places of the elements in the grid of a shopping world. Without database.
 *
 * Old shopping worlds break these rules. What was wrong before may stay as it is; only a changed place or a changed
 * grid is refused.
 *
 * @phpstan-type Rect array{startRow: int, startCol: int, endRow: int, endCol: int}
 * @phpstan-type View array{startRow: int, startCol: int, endRow: int, endCol: int, visible: bool}
 * @phpstan-type Place array{position: Rect, viewports: array<string, View>, limits: array{minCols: int, minRows: int, maxCols: int|null, maxRows: int|null}|null, field: string|null}
 * @phpstan-type ViewRow array{id: int|null, alias: string, view: View}
 * @phpstan-type Grid array{mode: string, cols: int, rows: int, places: array<array-key, Place>}
 */
final class EmotionGrid
{
    public const OUTSIDE = 'outside';
    public const OVERLAP = 'overlap';
    public const ROW_MODE = 'row_mode';
    public const SIZE = 'size';

    /**
     * Views from narrow to wide, the order in which the style sheet of the shop applies them
     */
    public const VIEWS = ['xs', 's', 'm', 'l', 'xl'];

    /**
     * Setting that is wrong if the elements were not sent
     */
    private const SETTINGS = [self::ROW_MODE => 'settings.mode'];

    /**
     * Rows of an element to write for the views that change; id null: a new row. The templates of the shop read the
     * views in the order of the rows and build the sizes of the pictures from it. A view that is added therefore takes
     * the row at its place, and the wider ones move on, instead of standing behind them.
     *
     * @param list<ViewRow>       $stored in the order of the ids
     * @param array<string, View> $sent
     *
     * @return list<ViewRow>
     */
    public static function viewRows(array $stored, array $sent): array
    {
        $first = [];
        foreach ($stored as $row) {
            // The shop and the API read the first one if a view is stored twice
            $first[$row['alias']] ??= $row;
        }
        $own = array_values(array_filter($stored, static fn (array $row): bool => \in_array($row['alias'], self::VIEWS, true)));
        $known = array_intersect(self::VIEWS, array_keys($first + $sent));
        $isAdded = array_diff($known, array_keys($first)) !== [];
        $rows = [];
        if ($isAdded && \count($own) === \count(array_intersect($known, array_keys($first)))) {
            foreach (array_values($known) as $index => $alias) {
                $rows[] = ['id' => $own[$index]['id'] ?? null, 'alias' => $alias, 'view' => $sent[$alias] ?? $first[$alias]['view']];
            }
            $sent = array_diff_key($sent, array_flip($known));
        }
        foreach ([...array_intersect(self::VIEWS, array_keys($sent)), ...array_diff(array_keys($sent), self::VIEWS)] as $alias) {
            $rows[] = ['id' => $first[$alias]['id'] ?? null, 'alias' => $alias, 'view' => $sent[$alias]];
        }

        return $rows;
    }

    /**
     * Errors of the places in $after. "field" of a place is where the client sent the element; null if it did not.
     *
     * @param Grid      $after
     * @param Grid|null $before places by the same keys
     *
     * @return list<array{field: string, code: string}>
     */
    public static function check(array $after, ?array $before): array
    {
        $errors = [];
        $gridChanged = $before !== null && [$after['mode'], $after['cols'], $after['rows']] !== [$before['mode'], $before['cols'], $before['rows']];
        $views = [];
        $changed = [];
        foreach ($after['places'] as $key => $place) {
            $old = $before['places'][$key] ?? null;
            if ($place['position'] !== ($old['position'] ?? null) && self::problems(['visible' => false] + $place['position'], $after, null) !== []) {
                $errors[] = [self::field($place, null, self::OUTSIDE, $after), self::OUTSIDE];
            }
            $oldViews = $old !== null ? self::views($old) : [];
            foreach (self::views($place) as $alias => ['view' => $view, 'stored' => $stored]) {
                $oldView = $oldViews[$alias]['view'] ?? null;
                $isChanged = $view !== $oldView;
                $views[$alias][$key] = $view;
                $changed[$alias][$key] = $isChanged;
                if (!$isChanged && !$gridChanged) {
                    continue;
                }
                // An old element outside the limits can be moved as long as its size stays
                $limits = $oldView !== null && $oldView['visible'] && self::size($oldView) === self::size($view) ? null : $place['limits'];
                $known = $isChanged || $before === null ? [] : self::problems($oldView, $before, $limits);
                foreach (array_diff(self::problems($view, $after, $limits), $known) as $code) {
                    $errors[] = [self::field($place, $stored, $code, $after, $view), $code];
                }
            }
        }
        foreach ($views as $alias => $byKey) {
            foreach (self::overlaps($byKey, $changed[$alias]) as $key) {
                $place = $after['places'][$key];
                $errors[] = [self::field($place, self::views($place)[$alias]['stored'], self::OVERLAP, $after), self::OVERLAP];
            }
        }

        return array_map(
            static fn (array $error): array => ['field' => $error[0], 'code' => $error[1]],
            array_values(array_unique($errors, \SORT_REGULAR))
        );
    }

    /**
     * Elements that lie outside the grid in a view, for warnings.
     *
     * @param Grid $grid
     *
     * @return list<array-key> keys of the places
     */
    public static function outside(array $grid): array
    {
        return array_keys(array_filter($grid['places'], static function (array $place) use ($grid): bool {
            foreach (self::views($place) as ['view' => $view]) {
                if (\in_array(self::OUTSIDE, self::problems($view, $grid, null), true)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * What the shop shows in each view: without a stored row the next narrower view goes on, without any the position of
     * the element applies.
     *
     * @param Place $place
     *
     * @return array<string, array{view: View, stored: string|null}> "stored": the view the place comes from
     */
    private static function views(array $place): array
    {
        $views = [];
        $current = ['view' => $place['position'] + ['visible' => true], 'stored' => null];
        foreach (self::VIEWS as $alias) {
            if (isset($place['viewports'][$alias])) {
                $current = ['view' => $place['viewports'][$alias], 'stored' => $alias];
            }
            $views[$alias] = $current;
        }

        return $views;
    }

    /**
     * @param View                                                                         $view
     * @param Grid                                                                         $grid
     * @param array{minCols: int, minRows: int, maxCols: int|null, maxRows: int|null}|null $limits
     *
     * @return list<string>
     */
    private static function problems(array $view, array $grid, ?array $limits): array
    {
        $codes = [];
        // Hidden elements count for the height of the shopping world, so they must lie inside as well
        if ($view['startRow'] < 1 || $view['startCol'] < 1 || $view['endRow'] < $view['startRow'] || $view['endCol'] < $view['startCol']
            || $view['endCol'] > $grid['cols'] || $view['endRow'] > $grid['rows']
        ) {
            $codes[] = self::OUTSIDE;
        }
        if (!$view['visible']) {
            return $codes;
        }
        [$rows, $cols] = self::size($view);
        if ($grid['mode'] === 'rows' && $rows > 1) {
            $codes[] = self::ROW_MODE;
        }
        if ($limits !== null && ($cols < $limits['minCols'] || $rows < $limits['minRows'] || $cols > ($limits['maxCols'] ?? $cols) || $rows > ($limits['maxRows'] ?? $rows))) {
            $codes[] = self::SIZE;
        }

        return $codes;
    }

    /**
     * @param View $view
     *
     * @return array{int, int} rows and columns
     */
    private static function size(array $view): array
    {
        return [$view['endRow'] - $view['startRow'] + 1, $view['endCol'] - $view['startCol'] + 1];
    }

    /**
     * Keys of the changed visible elements that lie on another one.
     *
     * @param array<array-key, View> $views
     * @param array<array-key, bool> $changed
     *
     * @return list<array-key>
     */
    private static function overlaps(array $views, array $changed): array
    {
        $views = array_filter($views, static fn (array $view): bool => $view['visible']);
        uasort($views, static fn (array $a, array $b): int => $a['startRow'] <=> $b['startRow']);
        $keys = array_keys($views);
        $found = [];
        foreach ($keys as $index => $key) {
            $view = $views[$key];
            for ($next = $index + 1; isset($keys[$next]) && $views[$keys[$next]]['startRow'] <= $view['endRow']; ++$next) {
                $other = $views[$keys[$next]];
                if ($other['startCol'] > $view['endCol'] || $view['startCol'] > $other['endCol']) {
                    continue;
                }
                foreach ([$key, $keys[$next]] as $candidate) {
                    if ($changed[$candidate]) {
                        $found[$candidate] = $candidate;
                    }
                }
            }
        }

        return array_values($found);
    }

    /**
     * @param Place     $place
     * @param Grid      $grid
     * @param View|null $view
     */
    private static function field(array $place, ?string $alias, string $code, array $grid, ?array $view = null): string
    {
        if ($place['field'] !== null) {
            return $place['field'] . ($alias !== null ? '.viewports.' . $alias : '.position');
        }

        return self::SETTINGS[$code] ?? ($view !== null && $view['endCol'] > $grid['cols'] ? 'settings.cols' : 'settings.rows');
    }
}
