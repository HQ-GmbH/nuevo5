// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Grid of the shopping worlds. The numbers in the names are those of the agreed list of cases.
import { describe, expect, it } from 'vitest';
import {
  add, addRows, baseFromDesktop, cellHeightOf, changedPlaces, check, conflicts, copyView, duplicate, firstFreeSpot, hide, lastRowOf, move, normalize, place, readingOrder,
  remove, removeRow, resize, sameLayout, setColumns, setMode, show,
} from '../src/features/emotion-designer/layout';
import { VIEWS, type Alias, type Layout, type ModeRules, type Rect, type Result } from '../src/features/emotion-designer/types';
import { grid, layoutOf, placeOf, placesOf, rect, text, view } from './fixtures/emotionLayout';

const XL: Alias[] = ['xl'];
const ALL = [...VIEWS];
const SECTIONS: ModeRules = { sections: 2, maxElementRows: null, resizeRow: true };
const FULL = { a: '1/1–4/4' };

describe('moving and resizing', () => {
  it('1: moves an element and keeps its size', () => {
    expect(placeOf(layoutOf(move(grid({ a: '1/1–1/2' }), 'a', XL, { row: 2, col: 3 })), 'a')).toBe('2/3–2/4');
  });

  it('2: refuses a place beyond the columns and changes nothing', () => {
    const layout = grid({ a: '1/1–1/2' });
    const before = structuredClone(layout);
    expect(move(layout, 'a', XL, { row: 1, col: 4 })).toEqual({ ok: false, problem: 'outside', views: ['xl'], with: [] });
    expect(move(layout, 'a', XL, { row: 0, col: 1 })).toMatchObject({ problem: 'outside' });
    expect(layout).toEqual(before);
  });

  it('3 and 4: names the element in the way, hidden ones are not in the way', () => {
    expect(move(grid({ a: '1/1–1/2', b: '1/3–1/4' }), 'a', XL, { row: 1, col: 2 })).toEqual({ ok: false, problem: 'overlap', views: ['xl'], with: ['b'] });
    const hidden = grid({ a: '1/1–1/2', b: '!1/3–1/4' });
    const moved = layoutOf(move(hidden, 'a', XL, { row: 1, col: 2 }));
    expect([placeOf(moved, 'a'), placeOf(moved, 'b')]).toEqual(['1/2–1/3', '!1/3–1/4']);
  });

  it('5: adds rows for a place that only exceeds the last one', () => {
    const moved = layoutOf(move(grid({ a: '1/1–2/1' }), 'a', XL, { row: 4, col: 1 }));
    expect([placeOf(moved, 'a'), moved.rows]).toEqual(['4/1–5/1', 5]);
    expect(move(grid({ a: '1/1–2/1' }), 'a', XL, { row: 1000, col: 1 })).toMatchObject({ problem: 'outside' });
  });

  it('6: changes all connected views or none', () => {
    const layout = grid({ a: '1/1–1/1', b: { m: '2/1–2/1' } });
    expect(move(layout, 'a', ['m', 'xl'], { row: 2, col: 1 })).toEqual({ ok: false, problem: 'overlap', views: ['m'], with: ['b'] });
    expect(placesOf(layout, 'a')).toEqual(Array(5).fill('1/1–1/1'));
    expect(placesOf(layoutOf(move(layout, 'a', ['s', 'xl'], { row: 2, col: 1 })), 'a')).toEqual(['1/1–1/1', '2/1–2/1', '1/1–1/1', '1/1–1/1', '2/1–2/1']);
  });

  it('7 to 9: changes the size within the limits of element and mode', () => {
    expect(placeOf(layoutOf(resize(grid({ a: '1/1–1/1' }), 'a', XL, { rows: 2, cols: 3 })), 'a')).toBe('1/1–2/3');
    const limited = grid({ a: '1/1–1/2' }, { limits: { a: { minCols: 2, maxCols: 3, maxRows: 2 } } });
    for (const size of [{ rows: 1, cols: 1 }, { rows: 1, cols: 4 }, { rows: 3, cols: 2 }]) {
      expect(resize(limited, 'a', XL, size)).toMatchObject({ problem: 'size', views: ['xl'] });
    }
    expect(resize(grid({ a: '1/1–1/1' }, { mode: 'rows' }), 'a', XL, { rows: 2, cols: 1 })).toMatchObject({ problem: 'rowMode' });
  });

  it('moves an old element outside its limits as long as its size stays', () => {
    const old = grid({ a: '1/1–3/1' }, { limits: { a: { minCols: 2, maxRows: 2 } } });
    expect(check(old, 'xl', 'a', { startRow: 2, startCol: 3, endRow: 4, endCol: 3 })).toBeNull();
    expect(check(old, 'xl', 'a', { startRow: 1, startCol: 1, endRow: 4, endCol: 1 })).toMatchObject({ problem: 'size' });
    expect(check(old, 'xl', 'a', { startRow: 1, startCol: 1, endRow: 2, endCol: 2 })).toBeNull();
    expect(conflicts(old).filter(({ view }) => view === 'xl')).toHaveLength(1);
  });

  it('sets position and size in one step and refuses numbers that are none', () => {
    const layout = grid({ a: '1/1–1/1', b: '1/2–1/2' });
    expect(placeOf(layoutOf(place(layout, 'a', XL, rect('2/2–3/4'))), 'a')).toBe('2/2–3/4');
    for (const wrong of ['2/2–1/4', '1.5/1–2/1', 'x/1–1/1']) {
      expect(place(layout, 'a', XL, rect(wrong))).toMatchObject({ problem: 'range' });
    }
    expect(check(layout, 'xl', 'a', rect('1/1–5/1'))).toEqual({ problem: 'outside', with: [] });
    expect(() => move(layout, 'c', XL, { row: 1, col: 1 })).toThrow('Unknown element "c"');
  });

  it('shows a hidden element that is moved, with the size of its largest visible view', () => {
    const moved = layoutOf(move(grid({ a: { m: '1/1–1/1', l: '1/1–2/3' } }), 'a', ['l', 'xl'], { row: 3, col: 1 }));
    expect(placesOf(moved, 'a')).toEqual(['!1/1–1/1', '!1/1–1/1', '1/1–1/1', '3/1–4/3', '3/1–4/3']);
  });

  it('26: does not cross the border of a section', () => {
    const layout = grid({ a: '1/1–2/1' }, { mode: 'sections', rules: SECTIONS });
    expect(move(layout, 'a', XL, { row: 2, col: 1 })).toMatchObject({ problem: 'section' });
    const moved = layoutOf(move(layout, 'a', XL, { row: 5, col: 1 }));
    expect([placeOf(moved, 'a'), moved.rows]).toEqual(['5/1–6/1', 6]);
  });
});

describe('adding, copying, hiding', () => {
  it('10 to 12: takes the first free place, else a new row, and hides the element elsewhere', () => {
    expect(placeOf(layoutOf(add(grid({ a: '1/1–1/4' }), { key: 'n' }, ALL)), 'n')).toBe('2/1–2/1');
    const full = layoutOf(add(grid(FULL), { key: 'n', size: { rows: 1, cols: 2 } }, ALL));
    expect([placeOf(full, 'n'), full.rows]).toEqual(['5/1–5/2', 5]);
    expect(placesOf(layoutOf(add(grid({}), { key: 'n' }, XL)), 'n')).toEqual([...Array(4).fill('!1/1–1/1'), '1/1–1/1']);
  });

  it('uses one place that is free in all connected views', () => {
    const layout = grid({ a: { m: '1/1–1/2' }, b: { xl: '1/3–1/4' } });
    expect(placesOf(layoutOf(add(layout, { key: 'n' }, ['m', 'xl'])), 'n')).toEqual(['!1/1–1/1', '!1/1–1/1', '2/1–2/1', '!1/1–1/1', '2/1–2/1']);
    expect(add(layout, { key: 'n' }, ['m', 'xl'], rect('1/3–1/3'))).toEqual({ ok: false, problem: 'overlap', views: ['xl'], with: ['b'] });
    expect(placeOf(layoutOf(add(layout, { key: 'n' }, XL, rect('4/4–4/4'))), 'n')).toBe('4/4–4/4');
  });

  it('starts with the smallest size of the type, at most as wide as the grid', () => {
    expect(placeOf(layoutOf(add(grid({}), { key: 'n', limits: { minCols: 2, minRows: 2, maxCols: null, maxRows: null } }, XL)), 'n')).toBe('1/1–2/2');
    expect(placeOf(layoutOf(add(grid({}, { cols: 2 }), { key: 'n', size: { rows: 1, cols: 3 } }, XL)), 'n')).toBe('1/1–1/2');
    expect(add(grid({}, { cols: 1 }), { key: 'n', limits: { minCols: 2, minRows: 1, maxCols: null, maxRows: null } }, XL)).toMatchObject({ problem: 'size' });
  });

  it('finds gaps and says when the world cannot grow any more', () => {
    const layout = grid({ a: '1/1–2/2', b: '1/4–1/4' });
    expect(text(firstFreeSpot(layout, 'xl', { rows: 2, cols: 1 }) ?? rect('0/0–0/0'))).toBe('1/3–2/3');
    expect(text(firstFreeSpot(layout, 'xl', { rows: 1, cols: 3 }) ?? rect('0/0–0/0'))).toBe('3/1–3/3');
    const huge = grid({ a: '1/1–1000/4' }, { rows: 1000 });
    expect(firstFreeSpot(huge, 'xl', { rows: 1, cols: 1 })).toBeNull();
    expect(add(huge, { key: 'n' }, XL)).toMatchObject({ problem: 'full', views: ['xl'] });
    expect(duplicate(huge, 'a', 'n')).toMatchObject({ problem: 'full' });
    const sections = grid({ a: '1/1–1/4', b: '2/1–2/3' }, { mode: 'sections', rules: SECTIONS });
    expect(text(firstFreeSpot(sections, 'xl', { rows: 2, cols: 1 }) ?? rect('0/0–0/0'))).toBe('3/1–4/1');
  });

  it('23: copies the size of each view to its first free place, hidden stays hidden', () => {
    const layout = grid({ a: { xl: '1/1–1/2', l: '2/1–2/1' } });
    const copied = layoutOf(duplicate(layout, 'a', 'n'));
    expect(placesOf(copied, 'n')).toEqual(['!1/1–1/1', '!1/1–1/1', '!1/1–1/1', '1/1–1/1', '1/3–1/4']);
    expect(placesOf(copied, 'a')).toEqual(placesOf(layout, 'a'));
    expect(copied.elements.map((element) => element.key)).toEqual(['a', 'n']);
  });

  it('copies by dragging to a chosen place in the connected views', () => {
    const layout = grid({ a: '1/1–1/2' });
    const copied = layoutOf(duplicate(layout, 'a', 'n', { views: ['l', 'xl'], row: 3, col: 2 }));
    expect(placesOf(copied, 'n')).toEqual(['1/3–1/4', '1/3–1/4', '1/3–1/4', '3/2–3/3', '3/2–3/3']);
    expect(duplicate(layout, 'a', 'n', { views: XL, row: 1, col: 2 })).toMatchObject({ problem: 'overlap', with: ['a'] });
  });

  it('hides in the first cell and shows again at the first free place', () => {
    const layout = grid({ a: '1/1–4/4', b: '5/1–6/2' }, { rows: 6 });
    const hidden = hide(layout, 'b', ['m', 'xl']);
    expect(hidden).toMatchObject({ ok: true, effects: [{ type: 'hidden', key: 'b', view: 'm' }, { type: 'hidden', key: 'b', view: 'xl' }] });
    expect(placesOf(layoutOf(hidden), 'b')).toEqual(['5/1–6/2', '5/1–6/2', '!1/1–1/1', '5/1–6/2', '!1/1–1/1']);
    expect(placesOf(layoutOf(show(layoutOf(hidden), 'b', ALL)), 'b')).toEqual(Array(5).fill('5/1–6/2'));
    const nowhere = grid({ a: '1/1–1/1', b: {} }, { limits: { b: { minCols: 2 } } });
    expect(placeOf(layoutOf(show(nowhere, 'b', XL)), 'b')).toBe('1/2–1/3');
  });

  it('removes an element from all views and keeps the rows', () => {
    const removed = layoutOf(remove(grid({ a: '1/1–1/1', b: '4/1–4/1' }), 'b'));
    expect([removed.elements.length, removed.rows]).toEqual([1, 4]);
  });
});

describe('rows', () => {
  it('13 and 14: moves what lies below, elements across the place do not grow', () => {
    const added = addRows(grid({ a: '1/1–1/1', b: '3/1–3/1', c: '!3/4–3/4' }), 2, 2, ALL);
    const layout = layoutOf(added);
    expect([placeOf(layout, 'a'), placeOf(layout, 'b'), placeOf(layout, 'c'), layout.rows]).toEqual(['1/1–1/1', '5/1–5/1', '!3/4–3/4', 6]);
    expect(added.ok && added.effects).toHaveLength(5);
    expect(placeOf(layoutOf(addRows(grid({ a: '1/1–3/1' }), 2, 1, ALL)), 'a')).toBe('1/1–3/1');
    expect(layoutOf(addRows(grid({ a: '4/1–4/1' }), 5, 1, ALL)).rows).toBe(5);
  });

  it('refuses rows that are not possible', () => {
    const layout = grid({ a: '1/1–1/1' });
    expect([addRows(layout, 0, 1, ALL), addRows(layout, 6, 1, ALL), addRows(layout, 1, 0, ALL), removeRow(layout, 5, ALL)].map((result) => !result.ok && result.problem))
      .toEqual(Array(4).fill('range'));
    expect(addRows(layout, 1, 997, ALL)).toMatchObject({ problem: 'full' });
  });

  it('15: removes a row, hides, shortens and moves up', () => {
    const removed = removeRow(grid({ a: '2/1–2/1', b: '1/2–3/2', c: '3/3–3/3' }), 2, ALL);
    const layout = layoutOf(removed);
    expect([placeOf(layout, 'a'), placeOf(layout, 'b'), placeOf(layout, 'c'), layout.rows]).toEqual(['!1/1–1/1', '1/2–2/2', '2/3–2/3', 3]);
    expect(removed.ok && removed.effects.filter((effect) => effect.view === 'xl')).toEqual([
      { type: 'hidden', key: 'a', view: 'xl' }, { type: 'shortened', key: 'b', view: 'xl' }, { type: 'moved', key: 'c', view: 'xl' },
    ]);
  });

  it('16: keeps rows another view needs', () => {
    const removed = removeRow(grid({ a: '2/1–2/1', b: { xl: '1/2–3/2', m: '1/2–4/2' } }), 2, XL);
    const layout = layoutOf(removed);
    expect([placeOf(layout, 'b', 'm'), placeOf(layout, 'b'), placeOf(layout, 'a', 'm'), layout.rows]).toEqual(['1/2–4/2', '1/2–2/2', '2/1–2/1', 4]);
    expect(removed.ok && removed.effects).toContainEqual({ type: 'rowsKept', view: 'm' });
  });

  it('hides instead of shortening below the smallest height, also for the first and last row of an element', () => {
    const limited = grid({ a: '1/1–2/1' }, { limits: { a: { minRows: 2 } } });
    expect(placeOf(layoutOf(removeRow(limited, 2, ALL)), 'a')).toBe('!1/1–1/1');
    expect(placeOf(layoutOf(removeRow(grid({ a: '2/1–4/1' }), 2, ALL)), 'a')).toBe('2/1–3/1');
    expect(placeOf(layoutOf(removeRow(grid({ a: '2/1–4/1' }), 4, ALL)), 'a')).toBe('2/1–3/1');
  });

  it('19: keeps the last row', () => {
    expect(removeRow(grid({}, { rows: 1 }), 1, ALL)).toMatchObject({ problem: 'lastRow' });
  });

  it('adds and removes whole sections', () => {
    const layout = grid({ a: '1/1–2/1', b: '3/1–4/1', c: '5/1–5/1' }, { rows: 5, mode: 'sections', rules: SECTIONS });
    expect(layout.rows).toBe(6);
    expect([addRows(layout, 2, 2, ALL), addRows(layout, 3, 1, ALL)].map((result) => !result.ok && result.problem)).toEqual(['section', 'section']);
    expect(placeOf(layoutOf(addRows(layout, 3, 2, ALL)), 'b')).toBe('5/1–6/1');
    const removed = layoutOf(removeRow(layout, 4, ALL));
    expect([placeOf(removed, 'a'), placeOf(removed, 'b'), placeOf(removed, 'c'), removed.rows]).toEqual(['1/1–2/1', '!1/1–1/1', '3/1–3/1', 4]);
    expect(removeRow(grid({}, { rows: 2, mode: 'sections', rules: SECTIONS }), 1, ALL)).toMatchObject({ problem: 'lastRow' });
  });
});

describe('columns and mode', () => {
  it('17: shortens and hides in all views', () => {
    const changed = setColumns(grid({ a: '1/2–1/4', b: '2/4–2/4' }), 3);
    const layout = layoutOf(changed);
    expect([placesOf(layout, 'a'), placesOf(layout, 'b'), layout.cols]).toEqual([Array(5).fill('1/2–1/3'), Array(5).fill('!1/1–1/1'), 3]);
    expect(changed.ok && changed.effects).toHaveLength(10);
    expect(placeOf(layoutOf(setColumns(grid({ a: '1/2–1/4' }, { limits: { a: { minCols: 3 } } }), 3)), 'a')).toBe('!1/1–1/1');
  });

  it('takes hidden elements out of columns that no longer exist, without calling it a change', () => {
    const changed = setColumns(grid({ a: '!2/3–2/4', b: '!2/1–2/2' }), 3);
    expect([placeOf(layoutOf(changed), 'a'), placeOf(layoutOf(changed), 'b')]).toEqual(['!1/1–1/1', '!2/1–2/2']);
    expect(changed.ok && changed.effects).toEqual([]);
  });

  it('25: allows 1 to 12 columns', () => {
    expect([0, 13, 2.5].map((cols) => setColumns(grid({}), cols)).map((result) => !result.ok && result.problem)).toEqual(['range', 'range', 'range']);
    expect([1, 12].map((cols) => layoutOf(setColumns(grid({}), cols)).cols)).toEqual([1, 12]);
  });

  it('18: shortens elements to one row for the mode "rows"', () => {
    const changed = setMode(grid({ a: '1/1–2/1', b: '3/1–4/1' }, { limits: { b: { minRows: 2 } } }), 'rows');
    const layout = layoutOf(changed);
    expect([placeOf(layout, 'a'), placeOf(layout, 'b'), layout.mode, layout.rules.maxElementRows]).toEqual(['1/1–1/1', '!1/1–1/1', 'rows', 1]);
    expect(changed.ok && changed.effects).toContainEqual({ type: 'shortened', key: 'a', view: 'xl' });
    expect(changed.ok && changed.effects).toContainEqual({ type: 'hidden', key: 'b', view: 'xl' });
    expect(placeOf(layoutOf(setMode(grid({ a: '1/1–2/1' }), 'resize')), 'a')).toBe('1/1–2/1');
  });

  it('knows modes of plugins only with their rules', () => {
    expect(setMode(grid({}), 'sections')).toMatchObject({ problem: 'range' });
    const layout = layoutOf(setMode(grid({ a: '2/1–3/1' }, { rows: 3 }), 'sections', SECTIONS));
    expect([placeOf(layout, 'a'), layout.rows]).toEqual(['2/1–2/1', 4]);
    expect(['rows', 'fluid', 'resize', 'masonry'].map(cellHeightOf)).toEqual([240, 185, 185, null]);
  });
});

describe('views', () => {
  it('20: fills missing views with the next smaller one and marks them', () => {
    const position = rect('1/1–1/4');
    const layout = normalize({ mode: 'fluid', cols: 4, rows: 4, elements: [{ key: 'a', position, viewports: { xs: view('1/1–1/2'), xl: view('1/1–1/4') } }] });
    expect(placesOf(layout, 'a')).toEqual(['1/1–1/2', '1/1–1/2', '1/1–1/2', '1/1–1/2', '1/1–1/4']);
    expect(layout.elements[0]?.filled).toEqual(['s', 'm', 'l']);
    const moved = layoutOf(move(layout, 'a', ['s'], { row: 2, col: 1 }));
    expect(moved.elements[0]?.filled).toEqual(['m', 'l']);
  });

  it('fills views without a smaller one with the base position, as the shop does', () => {
    const layout = normalize({ mode: 'fluid', cols: 4, rows: 1, elements: [{ key: 'a', position: rect('2/1–2/2'), viewports: { l: view('1/1–1/4') } }] });
    expect(placesOf(layout, 'a')).toEqual(['2/1–2/2', '2/1–2/2', '2/1–2/2', '1/1–1/4', '1/1–1/4']);
    expect(layout.rows).toBe(2);
  });

  it('21 and 22: reports old overlaps without repairing them, other elements can still move', () => {
    const layout = grid({ a: '1/1–1/2', b: '1/2–1/3', c: '3/1–3/1' });
    expect([placeOf(layout, 'a'), placeOf(layout, 'b')]).toEqual(['1/1–1/2', '1/2–1/3']);
    expect(conflicts(layout).filter((conflict) => conflict.view === 'xl')).toEqual([
      { problem: 'overlap', with: ['b'], view: 'xl', key: 'a' }, { problem: 'overlap', with: ['a'], view: 'xl', key: 'b' },
    ]);
    expect(placeOf(layoutOf(move(layout, 'c', ALL, { row: 4, col: 4 })), 'c')).toBe('4/4–4/4');
  });

  it('24: copies a view with its hidden elements', () => {
    const layout = grid({ a: { xl: '1/1–1/2', m: '3/1–3/1' }, b: { m: '1/1–1/1' }, c: '4/1–4/1' });
    expect(sameLayout(layout, 'xl', 'm')).toBe(false);
    const copied = copyView(layout, 'xl', ['m', 'xl']);
    expect(sameLayout(layoutOf(copied), 'xl', 'm')).toBe(true);
    expect(copied.ok && copied.effects).toEqual([{ type: 'moved', key: 'a', view: 'm' }, { type: 'hidden', key: 'b', view: 'm' }]);
    expect(sameLayout(grid({ a: { xl: '!1/1–1/1', m: '!3/2–3/3' } }), 'xl', 'm')).toBe(true);
  });

  it('counts hidden elements for the height of a view, as the shop does', () => {
    expect(lastRowOf(grid({ a: '1/1–1/1', b: '!3/1–4/1' }), 'xl')).toBe(4);
    expect(grid({ a: '!6/1–6/1' }).rows).toBe(6);
  });
});

describe('base position', () => {
  const raw = (key: string, position: string, place: string) => ({ key, position: rect(position), viewports: Object.fromEntries(VIEWS.map((alias) => [alias, view(place)])) });

  it('gives the reading order; equal places keep the order of the database', () => {
    const layout = normalize({ mode: 'fluid', cols: 4, rows: 4, elements: [raw('a', '2/1–2/1', '1/1–1/1'), raw('b', '1/2–1/2', '3/1–3/1'), raw('c', '1/1–1/1', '2/1–2/1'), raw('d', '1/2–1/4', '4/1–4/1')] });
    expect(readingOrder(layout)).toEqual(['c', 'b', 'd', 'a']);
    expect(readingOrder(baseFromDesktop(layout))).toEqual(['a', 'c', 'b', 'd']);
    expect(readingOrder(baseFromDesktop(layout, ['a']))).toEqual(['a', 'c', 'b', 'd']);
  });

  it('comes from the largest visible view and stays when elements move', () => {
    const layout = grid({ a: { m: '2/1–2/2', s: '3/1–3/1' }, b: {} });
    expect(baseFromDesktop(layout).elements.map((element) => text(element.base))).toEqual(['2/1–2/2', '1/1–1/1']);
    expect(text(layoutOf(move(layout, 'a', ['m'], { row: 4, col: 1 })).elements[0]?.base ?? rect('0/0–0/0'))).toBe('1/1–1/1');
  });

  it('is sent with all views for changed and new elements only', () => {
    const layout = grid({ a: '1/1–1/1', b: '2/1–2/1' });
    expect(changedPlaces(layout, layout)).toEqual([]);
    expect(changedPlaces(layout, layoutOf(move(layoutOf(move(layout, 'a', XL, { row: 3, col: 1 })), 'a', XL, { row: 1, col: 1 })))).toEqual([]);
    expect(changedPlaces(layout, layoutOf(move(layout, 'b', XL, { row: 3, col: 1 })))).toEqual(['b']);
    expect(changedPlaces(layout, layoutOf(add(layout, { key: 'n' }, XL)))).toEqual(['n']);
    expect(changedPlaces(layout, layoutOf(remove(layout, 'a')))).toEqual([]);
  });
});

/** Repeatable random numbers (mulberry32). */
function randomFrom(seed: number): (max: number) => number {
  let state = seed;
  return (max) => {
    state = (state + 0x6d2b79f5) | 0;
    let value = Math.imul(state ^ (state >>> 15), 1 | state);
    value = (value + Math.imul(value ^ (value >>> 7), 61 | value)) ^ value;
    return ((value ^ (value >>> 14)) >>> 0) % max;
  };
}

/** Pairs "view:a:b" of visible elements that share a cell, and "view:a" for cells outside; counted without the tested code. */
function faults(layout: Layout): Set<string> {
  const found = new Set<string>();
  for (const alias of VIEWS) {
    const cells = new Map<string, string[]>();
    for (const { key, views: { [alias]: place } } of layout.elements) {
      for (let row = place.startRow; place.visible && row <= place.endRow; row++) {
        for (let col = place.startCol; col <= place.endCol; col++) {
          if (row < 1 || col < 1 || row > layout.rows || col > layout.cols) {
            found.add(`${alias}:${key}`);
          }
          const others = cells.get(`${row}/${col}`) ?? [];
          others.forEach((other) => found.add(`${alias}:${other}:${key}`));
          cells.set(`${row}/${col}`, [...others, key]);
        }
      }
    }
  }
  return found;
}

describe('any sequence of actions', () => {
  it('causes no new overlap, nothing outside and no change in other views', () => {
    const random = randomFrom(20261222);
    const count = { done: 0, refused: 0 };
    // Collected and compared once: thousands of single expectations would take seconds
    const mistakes: string[] = [];
    for (let round = 0; round < 500; round++) {
      let layout = grid(
        { a: '1/1–2/2', b: { xl: '1/3–1/4', m: '3/1–4/4', xs: '3/1–3/1' }, c: '!3/3–4/4', ...(round % 5 === 0 ? { d: '2/2–2/3' } : {}) },
        { limits: { b: { minCols: 1 + (round % 2), minRows: 1, maxCols: 4 } }, mode: ['fluid', 'resize', 'rows'][round % 3] ?? 'fluid', rows: 4 + (round % 3) },
      );
      for (let step = 0; step < 12; step++) {
        const before = JSON.stringify(layout);
        const views = VIEWS.filter(() => random(2) === 0);
        const key = layout.elements[random(Math.max(layout.elements.length, 1))]?.key;
        const cell: Rect = { startRow: random(8), startCol: random(6), endRow: random(8) + 1, endCol: random(6) + 1 };
        const actions: Array<() => Result> = [
          () => add(layout, { key: `n${step}`, size: { rows: 1 + random(2), cols: 1 + random(3) } }, views),
          () => addRows(layout, 1 + random(layout.rows + 1), 1 + random(2), views),
          () => removeRow(layout, 1 + random(layout.rows), views),
          () => setColumns(layout, 1 + random(6)),
          () => setMode(layout, ['fluid', 'resize', 'rows'][random(3)] ?? 'fluid'),
          ...(key === undefined ? [] : [
            () => move(layout, key, views, { row: cell.startRow, col: cell.startCol }),
            () => resize(layout, key, views, { rows: cell.endRow - 1, cols: cell.endCol - 1 }),
            () => place(layout, key, views, cell),
            () => hide(layout, key, views),
            () => show(layout, key, views),
            () => duplicate(layout, key, `d${step}`),
            () => remove(layout, key),
          ]),
        ];
        const index = random(actions.length);
        const result = (actions[index] as () => Result)();
        const name = `round ${round}, step ${step}, action ${index}`;
        if (JSON.stringify(layout) !== before) {
          mistakes.push(`${name}: input changed`);
        }
        if (!result.ok) {
          count.refused++;
          continue;
        }
        count.done++;
        const next = result.layout;
        const old = faults(layout);
        mistakes.push(...[...faults(next)].filter((fault) => !old.has(fault)).map((fault) => `${name}: ${fault}`));
        if (VIEWS.some((alias) => lastRowOf(next, alias) > next.rows)) {
          mistakes.push(`${name}: too few rows`);
        }
        const all = index === 3 || index === 4 || index === 10;
        for (const alias of all ? [] : VIEWS.filter((entry) => !views.includes(entry))) {
          for (const element of layout.elements.filter((entry) => next.elements.some((other) => other.key === entry.key))) {
            if (placeOf(next, element.key, alias) !== placeOf(layout, element.key, alias)) {
              mistakes.push(`${name}: ${element.key} changed in ${alias}`);
            }
          }
        }
        layout = next;
      }
    }
    expect(mistakes).toEqual([]);
    expect(count.done).toBeGreaterThan(2000);
    expect(count.refused).toBeGreaterThan(500);
  });
});
