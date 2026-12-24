// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Grid of a shopping world: pure functions without Vue, DOM or API. The input is never changed. A function with a list of
// views changes all of them or none. The rules follow the output of the shop, see docs/backend/emotion-designer.md.
import {
  VIEWS, type Alias, type Effect, type Layout, type LayoutElement, type Limits, type ModeRules, type Problem, type RawLayout, type RawLayoutElement, type Rect,
  type Refusal, type Result, type View,
} from './types';

/** The theme has styles for 1 to 12 columns. */
export const MAX_COLUMNS = 12;
/** Most rows the server accepts. */
export const MAX_ROWS = 1000;

export const NO_LIMITS: Limits = { minCols: 1, minRows: 1, maxCols: null, maxRows: null };

/** Hidden elements count for the height in the shop, so they always lie in the first cell. */
const HIDDEN: View = { startRow: 1, startCol: 1, endRow: 1, endCol: 1, visible: false };
const FIRST_CELL: Rect = { startRow: 1, startCol: 1, endRow: 1, endCol: 1 };
const FREE_RULES: ModeRules = { sections: null, maxElementRows: null, resizeRow: true };

/** Modes of the core. Others are shown only, unless a plugin registers its rules (registry.ts). */
export const CORE_MODES: Readonly<Record<string, ModeRules>> = {
  fluid: FREE_RULES,
  resize: FREE_RULES,
  rows: { sections: null, maxElementRows: 1, resizeRow: false },
};

/** Cell height a change of the mode sets, as in the classic module; null: keep the height. */
export function cellHeightOf(mode: string): number | null {
  if (mode === 'rows') {
    return 240;
  }
  return mode === 'fluid' || mode === 'resize' ? 185 : null;
}

export interface Size {
  rows: number;
  cols: number;
}

export function sizeOf(rect: Rect): Size {
  return { rows: rect.endRow - rect.startRow + 1, cols: rect.endCol - rect.startCol + 1 };
}

function rectAt(row: number, col: number, size: Size): Rect {
  return { startRow: row, startCol: col, endRow: row + size.rows - 1, endCol: col + size.cols - 1 };
}

function overlaps(a: Rect, b: Rect): boolean {
  return a.startRow <= b.endRow && b.startRow <= a.endRow && a.startCol <= b.endCol && b.startCol <= a.endCol;
}

function sameRect(a: Rect, b: Rect): boolean {
  return a.startRow === b.startRow && a.startCol === b.startCol && a.endRow === b.endRow && a.endCol === b.endCol;
}

function sameView(a: View, b: View): boolean {
  return a.visible === b.visible && sameRect(a, b);
}

/** Visible elements at the same place; the position of hidden ones means nothing. */
function looksSame(a: View, b: View): boolean {
  return a.visible === b.visible && (!a.visible || sameRect(a, b));
}

function toSections(rows: number, rules: ModeRules): number {
  return rules.sections === null ? rows : Math.ceil(rows / rules.sections) * rules.sections;
}

/** Height of the world in a view of the shop: the last row of all elements, hidden ones included. */
export function lastRowOf(layout: Layout, view: Alias): number {
  return layout.elements.reduce((last, element) => Math.max(last, element.views[view].endRow), 0);
}

function lastRow(elements: readonly LayoutElement[]): number {
  return elements.reduce((last, element) => VIEWS.reduce((row, view) => Math.max(row, element.views[view].endRow), last), 0);
}

export function elementOf(layout: Layout, key: string): LayoutElement {
  const element = layout.elements.find((entry) => entry.key === key);
  if (element === undefined) {
    throw new Error(`Unknown element "${key}"`);
  }
  return element;
}

function refuse(problem: Problem, views: Alias[] = [], keys: string[] = []): Refusal {
  return { ok: false, problem, views, with: keys };
}

function done(layout: Layout, effects: Effect[] = []): Result {
  return { ok: true, layout, effects };
}

/** Element with other views; the same object if nothing changes. */
function withViews(element: LayoutElement, changes: Partial<Record<Alias, View>>): LayoutElement {
  const changed = VIEWS.filter((view) => {
    const next = changes[view];
    return next !== undefined && !sameView(next, element.views[view]);
  });
  if (changed.length === 0) {
    return element;
  }
  const views = { ...element.views };
  for (const view of changed) {
    views[view] = changes[view] ?? views[view];
  }

  return { ...element, views, filled: element.filled.filter((view) => !changed.includes(view)) };
}

function withElement(layout: Layout, element: LayoutElement): Layout {
  return { ...layout, elements: layout.elements.map((entry) => (entry.key === element.key ? element : entry)) };
}

/** Grid grown so far that its rows reach the last element. */
function grown(layout: Layout): Layout {
  const rows = toSections(Math.max(layout.rows, lastRow(layout.elements)), layout.rules);

  return rows === layout.rows ? layout : { ...layout, rows };
}

/**
 * View without a stored row. The style sheet of the shop works from small to large, so the next smaller view goes on;
 * without a smaller one only the classes of the base position apply, not those of a larger view.
 */
function missingView(raw: RawLayoutElement, view: Alias): View {
  for (let index = VIEWS.indexOf(view) - 1; index >= 0; index--) {
    const smaller = raw.viewports[VIEWS[index] ?? view];
    if (smaller !== undefined) {
      return { ...smaller };
    }
  }
  return { ...raw.position, visible: true };
}

/** State for the designer. Nothing is repaired: conflicts() names what does not fit. */
export function normalize(raw: RawLayout): Layout {
  const elements = raw.elements.map((element): LayoutElement => {
    const view = (alias: Alias): View => {
      const stored = element.viewports[alias];
      return stored === undefined ? missingView(element, alias) : { ...stored };
    };

    return {
      key: element.key,
      base: { ...element.position },
      views: { xs: view('xs'), s: view('s'), m: view('m'), l: view('l'), xl: view('xl') },
      limits: element.limits ?? NO_LIMITS,
      filled: VIEWS.filter((alias) => element.viewports[alias] === undefined),
    };
  });

  return grown({ mode: raw.mode, rules: raw.rules ?? CORE_MODES[raw.mode] ?? FREE_RULES, cols: raw.cols, rows: raw.rows, elements });
}

export interface Conflict {
  problem: Problem;
  /** Elements in the way, for "overlap" */
  with: string[];
}

/**
 * Whether a visible element may have this place in the view, null if so. An element of an old world that is outside its
 * limits can be moved as long as its size stays; the server has the same rule.
 */
export function check(layout: Layout, view: Alias, key: string, rect: Rect): Conflict | null {
  const element = layout.elements.find((item) => item.key === key);
  const current = element?.views[view];
  const isMoved = current?.visible === true && sizeOf(current).rows === sizeOf(rect).rows && sizeOf(current).cols === sizeOf(rect).cols;

  return checkRect(layout, view, key, isMoved ? NO_LIMITS : element?.limits ?? NO_LIMITS, rect);
}

function checkRect(layout: Layout, view: Alias, key: string, limits: Limits, rect: Rect): Conflict | null {
  const { sections, maxElementRows } = layout.rules;
  const { rows, cols } = sizeOf(rect);
  const alone = (problem: Problem): Conflict => ({ problem, with: [] });
  if (![rect.startRow, rect.startCol, rect.endRow, rect.endCol].every(Number.isInteger) || rows < 1 || cols < 1) {
    return alone('range');
  }
  if (maxElementRows !== null && rows > maxElementRows) {
    return alone('rowMode');
  }
  if (cols < limits.minCols || rows < limits.minRows || cols > (limits.maxCols ?? cols) || rows > (limits.maxRows ?? rows)) {
    return alone('size');
  }
  if (rect.startRow < 1 || rect.startCol < 1 || rect.endCol > layout.cols || rect.endRow > layout.rows) {
    return alone('outside');
  }
  if (sections !== null && Math.ceil(rect.startRow / sections) !== Math.ceil(rect.endRow / sections)) {
    return alone('section');
  }
  const taken = layout.elements.filter((element) => element.key !== key && element.views[view].visible && overlaps(rect, element.views[view]));

  return taken.length > 0 ? { problem: 'overlap', with: taken.map((element) => element.key) } : null;
}

/** Everything in the world that would be refused today, for the warnings at the elements. */
export function conflicts(layout: Layout): Array<Conflict & { view: Alias; key: string }> {
  return VIEWS.flatMap((view) => layout.elements.flatMap((element) => {
    const conflict = element.views[view].visible ? checkRect(layout, view, element.key, element.limits, element.views[view]) : null;
    return conflict === null ? [] : [{ ...conflict, view, key: element.key }];
  }));
}

/** Refusal for the first problem found, with all views that have the same one. */
function firstRefusal(found: ReadonlyArray<{ view: Alias; conflict: Conflict | null }>): Refusal | null {
  const problem = found.find((entry) => entry.conflict !== null)?.conflict?.problem;
  if (problem === undefined) {
    return null;
  }
  const same = found.filter((entry) => entry.conflict?.problem === problem);

  return refuse(problem, same.map((entry) => entry.view), [...new Set(same.flatMap((entry) => entry.conflict?.with ?? []))]);
}

/** Puts an element to a place per view and makes it visible there. A place that only exceeds the last row adds rows. */
function placeEach(layout: Layout, key: string, rects: Partial<Record<Alias, Rect>>): Result {
  const element = elementOf(layout, key);
  const views = VIEWS.filter((view) => rects[view] !== undefined);
  const rectOf = (view: Alias): Rect => rects[view] ?? element.views[view];
  const needed = views.reduce((rows, view) => (Number.isInteger(rectOf(view).endRow) ? Math.max(rows, rectOf(view).endRow) : rows), layout.rows);
  const larger = needed > layout.rows && needed <= MAX_ROWS ? { ...layout, rows: toSections(needed, layout.rules) } : layout;
  const refusal = firstRefusal(views.map((view) => ({ view, conflict: check(larger, view, key, rectOf(view)) })));
  if (refusal !== null) {
    return refusal;
  }
  const changes = Object.fromEntries(views.map((view) => {
    const { startRow, startCol, endRow, endCol } = rectOf(view);
    return [view, { startRow, startCol, endRow, endCol, visible: true }];
  }));

  return done(withElement(larger, withViews(element, changes)));
}

/** Position and size in one step, for the dialog with four numbers. */
export function place(layout: Layout, key: string, views: readonly Alias[], rect: Rect): Result {
  return placeEach(layout, key, Object.fromEntries(views.map((view) => [view, rect])));
}

/** Largest view first: the size an element has where it is visible. */
function preferredSize(layout: Layout, element: LayoutElement): Size {
  const shown = [...VIEWS].reverse().find((view) => element.views[view].visible);
  const { minCols, minRows } = element.limits;
  const size = shown === undefined ? { rows: minRows, cols: minCols } : sizeOf(element.views[shown]);

  return { rows: Math.min(size.rows, layout.rules.maxElementRows ?? size.rows), cols: Math.min(size.cols, layout.cols) };
}

/** Moves the upper left corner; the size of each view stays. */
export function move(layout: Layout, key: string, views: readonly Alias[], to: { row: number; col: number }): Result {
  const element = elementOf(layout, key);

  return placeEach(layout, key, Object.fromEntries(views.map((view) => {
    const current = element.views[view];
    return [view, rectAt(to.row, to.col, current.visible ? sizeOf(current) : preferredSize(layout, element))];
  })));
}

/** Changes the size; the upper left corner of each view stays. */
export function resize(layout: Layout, key: string, views: readonly Alias[], size: Size): Result {
  const element = elementOf(layout, key);

  return placeEach(layout, key, Object.fromEntries(views.map((view) => [view, rectAt(element.views[view].startRow, element.views[view].startCol, size)])));
}

/** First place that is free in all views, row by row from the left; null if the existing rows have none. */
function freeSpot(layout: Layout, views: readonly Alias[], size: Size): Rect | null {
  const { cols, rows, rules } = layout;
  const taken = new Uint8Array(cols * rows);
  for (const element of layout.elements) {
    for (const view of views) {
      const { visible, startRow, startCol, endRow, endCol } = element.views[view];
      for (let row = Math.max(startRow, 1); visible && row <= Math.min(endRow, rows); row++) {
        taken.fill(1, (row - 1) * cols + Math.max(startCol, 1) - 1, (row - 1) * cols + Math.min(endCol, cols));
      }
    }
  }
  for (let row = 1; row + size.rows - 1 <= rows; row++) {
    if (rules.sections !== null && Math.ceil(row / rules.sections) !== Math.ceil((row + size.rows - 1) / rules.sections)) {
      continue;
    }
    for (let col = 1; col + size.cols - 1 <= cols; col++) {
      const rect = rectAt(row, col, size);
      let free = true;
      for (let line = rect.startRow; free && line <= rect.endRow; line++) {
        free = !taken.subarray((line - 1) * cols + col - 1, (line - 1) * cols + rect.endCol).includes(1);
      }
      if (free) {
        return rect;
      }
    }
  }
  return null;
}

/** First free place in all the views, else a new row at the end; null if the world cannot grow so far. */
function spotIn(layout: Layout, views: readonly Alias[], size: Size): Rect | null {
  const fitting = { rows: size.rows, cols: Math.min(size.cols, layout.cols) };
  const spot = freeSpot(layout, views, fitting) ?? rectAt(layout.rows + 1, 1, fitting);

  return toSections(spot.endRow, layout.rules) > MAX_ROWS ? null : spot;
}

/** With several views: a place that is free in all of them. */
export function firstFreeSpot(layout: Layout, view: Alias | readonly Alias[], size: Size): Rect | null {
  return spotIn(layout, typeof view === 'string' ? [view] : view, size);
}

export interface NewElement {
  key: string;
  limits?: Limits;
  /** Smallest allowed size if missing */
  size?: Size;
}

/** New element, visible in the views and hidden in the others. Without a place: the first one free in all the views. */
export function add(layout: Layout, element: NewElement, views: readonly Alias[], rect?: Rect): Result {
  const limits = element.limits ?? NO_LIMITS;
  const entry: LayoutElement = {
    key: element.key,
    base: { ...FIRST_CELL },
    views: { xs: { ...HIDDEN }, s: { ...HIDDEN }, m: { ...HIDDEN }, l: { ...HIDDEN }, xl: { ...HIDDEN } },
    limits,
    filled: [],
  };
  const spot = rect ?? spotIn(layout, views, element.size ?? { rows: limits.minRows, cols: limits.minCols });
  if (spot === null) {
    return refuse('full', [...views]);
  }

  return place({ ...layout, elements: [...layout.elements, entry] }, element.key, views, spot);
}

/**
 * Copy with the size of the source at the first free place of each view; hidden stays hidden. With $target (copying by
 * dragging) the copy gets that place in the views of the target.
 */
export function duplicate(layout: Layout, key: string, newKey: string, target?: { views: readonly Alias[]; row: number; col: number }): Result {
  const source = elementOf(layout, key);
  const copy: LayoutElement = { ...source, key: newKey, base: { ...FIRST_CELL }, filled: [] };
  const rects: Partial<Record<Alias, Rect>> = {};
  const views = { ...source.views };
  for (const view of VIEWS) {
    const current = source.views[view];
    views[view] = { ...HIDDEN };
    if (target?.views.includes(view)) {
      rects[view] = rectAt(target.row, target.col, current.visible ? sizeOf(current) : preferredSize(layout, source));
    } else if (current.visible) {
      const spot = spotIn(layout, [view], sizeOf(current));
      if (spot === null) {
        return refuse('full', [view]);
      }
      rects[view] = spot;
    }
  }

  return placeEach({ ...layout, elements: [...layout.elements, { ...copy, views }] }, newKey, rects);
}

export function hide(layout: Layout, key: string, views: readonly Alias[]): Result {
  const element = elementOf(layout, key);
  const next = withViews(element, Object.fromEntries(views.map((view) => [view, HIDDEN])));

  return done(withElement(layout, next), views.filter((view) => element.views[view].visible).map((view) => ({ type: 'hidden', key, view })));
}

/** Shows a hidden element at the first free place of each view, with the size of its largest visible view. */
export function show(layout: Layout, key: string, views: readonly Alias[]): Result {
  const element = elementOf(layout, key);
  const size = preferredSize(layout, element);
  const rects: Partial<Record<Alias, Rect>> = {};
  const full: Alias[] = [];
  for (const view of views.filter((alias) => !element.views[alias].visible)) {
    const spot = spotIn(layout, [view], size);
    if (spot === null) {
      full.push(view);
    } else {
      rects[view] = spot;
    }
  }

  return full.length > 0 ? refuse('full', full) : placeEach(layout, key, rects);
}

/** Takes the element out of all views; the rows stay. */
export function remove(layout: Layout, key: string): Result {
  const element = elementOf(layout, key);

  return done({ ...layout, elements: layout.elements.filter((entry) => entry !== element) });
}

/** Adds rows before row $at ($at = rows + 1: at the end). Elements that reach over the place do not grow. */
export function addRows(layout: Layout, at: number, count: number, views: readonly Alias[]): Result {
  const { sections } = layout.rules;
  if (!Number.isInteger(at) || !Number.isInteger(count) || at < 1 || at > layout.rows + 1 || count < 1) {
    return refuse('range');
  }
  if (sections !== null && ((at - 1) % sections !== 0 || count % sections !== 0)) {
    return refuse('section');
  }
  if (layout.rows + count > MAX_ROWS) {
    return refuse('full');
  }
  const effects: Effect[] = [];
  const elements = layout.elements.map((element) => withViews(element, Object.fromEntries(views.map((view) => {
    const current = element.views[view];
    if (!current.visible || current.startRow < at) {
      return [view, current];
    }
    effects.push({ type: 'moved', key: element.key, view });
    return [view, { ...current, startRow: current.startRow + count, endRow: current.endRow + count }];
  }))));

  return done(grown({ ...layout, rows: layout.rows + count, elements }), effects);
}

/** Removes a row, or in a mode with sections the section of the row. Elements that reach over it get shorter. */
export function removeRow(layout: Layout, at: number, views: readonly Alias[]): Result {
  const count = layout.rules.sections ?? 1;
  if (!Number.isInteger(at) || at < 1 || at > layout.rows) {
    return refuse('range');
  }
  if (layout.rows <= count) {
    return refuse('lastRow');
  }
  const first = Math.floor((at - 1) / count) * count + 1;
  const last = first + count - 1;
  const effects: Effect[] = [];
  const elements = layout.elements.map((element) => withViews(element, Object.fromEntries(views.map((view) => {
    const current = element.views[view];
    if (!current.visible || current.endRow < first) {
      return [view, current];
    }
    if (current.startRow > last) {
      effects.push({ type: 'moved', key: element.key, view });
      return [view, { ...current, startRow: current.startRow - count, endRow: current.endRow - count }];
    }
    const lost = Math.min(current.endRow, last) - Math.max(current.startRow, first) + 1;
    const left = sizeOf(current).rows - lost;
    if (left < Math.max(element.limits.minRows, 1)) {
      effects.push({ type: 'hidden', key: element.key, view });
      return [view, HIDDEN];
    }
    effects.push({ type: 'shortened', key: element.key, view });
    const startRow = Math.min(current.startRow, first);
    return [view, { ...current, startRow, endRow: startRow + left - 1 }];
  }))));
  const next = grown({ ...layout, rows: layout.rows - count, elements });
  if (next.rows > layout.rows - count) {
    const keeping = VIEWS.filter((view) => lastRowOf(next, view) > layout.rows - count);
    effects.push(...keeping.map((view): Effect => ({ type: 'rowsKept', view })));
  }

  return done(next, effects);
}

/** Applies a rule to every element in every view, with "hidden" or "shortened" for each visible element it changes. */
function adjustAll(layout: Layout, adjust: (view: View, limits: Limits) => View): Result {
  const effects: Effect[] = [];
  const elements = layout.elements.map((element) => withViews(element, Object.fromEntries(VIEWS.map((view) => {
    const current = element.views[view];
    const next = adjust(current, element.limits);
    if (current.visible && !sameView(current, next)) {
      effects.push({ type: next.visible ? 'shortened' : 'hidden', key: element.key, view });
    }
    return [view, next];
  }))));

  return done(grown({ ...layout, elements }), effects);
}

/** Applies to all five views, because the number of columns does. */
export function setColumns(layout: Layout, cols: number): Result {
  if (!Number.isInteger(cols) || cols < 1 || cols > MAX_COLUMNS) {
    return refuse('range');
  }

  return adjustAll({ ...layout, cols }, (view, limits) => {
    if (view.endCol <= cols) {
      return view;
    }
    // The server refuses positions outside the grid for hidden elements too
    return !view.visible || view.startCol > cols || cols - view.startCol + 1 < limits.minCols ? HIDDEN : { ...view, endCol: cols };
  });
}

/** Changes the mode, with the rules of a plugin for modes the core does not know. The cell height: cellHeightOf(). */
export function setMode(layout: Layout, mode: string, rules: ModeRules | undefined = CORE_MODES[mode]): Result {
  if (rules === undefined) {
    return refuse('range');
  }
  const { maxElementRows, sections } = rules;

  return adjustAll({ ...layout, mode, rules }, (view, limits) => {
    if (!view.visible) {
      return view;
    }
    const sectionEnd = sections === null ? view.endRow : Math.ceil(view.startRow / sections) * sections;
    const endRow = Math.min(view.endRow, sectionEnd, maxElementRows === null ? view.endRow : view.startRow + maxElementRows - 1);
    if (endRow === view.endRow) {
      return view;
    }
    return endRow - view.startRow + 1 < limits.minRows ? HIDDEN : { ...view, endRow };
  });
}

/** Whether two views look the same, so connecting them needs no question. */
export function sameLayout(layout: Layout, a: Alias, b: Alias): boolean {
  return layout.elements.every((element) => looksSame(element.views[a], element.views[b]));
}

/** Replaces views by another one, including what is visible. */
export function copyView(layout: Layout, from: Alias, to: readonly Alias[]): Result {
  const effects: Effect[] = [];
  const elements = layout.elements.map((element) => {
    const source = element.views[from];
    const next = source.visible ? source : HIDDEN;
    for (const view of to) {
      if (view !== from && !looksSame(element.views[view], next)) {
        effects.push({ type: next.visible ? 'moved' : 'hidden', key: element.key, view });
      }
    }
    return withViews(element, Object.fromEntries(to.filter((view) => view !== from).map((view) => [view, next])));
  });

  return done({ ...layout, elements }, effects);
}

/**
 * Keys in the order of the HTML of the shop, which screen readers and the tab key follow. New elements have no base
 * position before the first saving: pass baseFromDesktop(layout, newKeys) to show their later place.
 */
export function readingOrder(layout: Layout): string[] {
  return [...layout.elements]
    .sort((a, b) => a.base.startRow - b.base.startRow || a.base.startCol - b.base.startCol)
    .map((element) => element.key);
}

/** Base position from the largest visible view, for the given elements or all. */
export function baseFromDesktop(layout: Layout, keys?: readonly string[]): Layout {
  return {
    ...layout,
    elements: layout.elements.map((element) => {
      if (keys !== undefined && !keys.includes(element.key)) {
        return element;
      }
      const shown = [...VIEWS].reverse().find((view) => element.views[view].visible);
      const { startRow, startCol, endRow, endCol } = shown === undefined ? FIRST_CELL : element.views[shown];
      const base = { startRow, startCol, endRow, endCol };
      return sameRect(base, element.base) ? element : { ...element, base };
    }),
  };
}

/**
 * Elements whose place has to be sent, each with all five views: changed and new ones, and then also every element with
 * views that are not stored. As soon as one element has a row for a view, the shop places all elements by the rows of
 * that view; the others would lie on top of each other in the first row.
 */
export function changedPlaces(saved: Layout, current: Layout): string[] {
  const before = new Map(saved.elements.map((element) => [element.key, element]));
  const changed = current.elements.filter((element) => {
    const old = before.get(element.key);
    return old === undefined || !sameRect(old.base, element.base) || VIEWS.some((view) => !sameView(old.views[view], element.views[view]));
  });

  return changed.length === 0 ? [] : current.elements.filter((element) => changed.includes(element) || element.filled.length > 0).map((element) => element.key);
}
