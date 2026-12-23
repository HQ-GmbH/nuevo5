// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Keyboard of the designer: key and state give an action, without DOM. Every action also has a button.
import { MAX_ROWS, elementOf, sizeOf } from './layout';
import type { Alias, Layout, Rect } from './types';

export type Direction = 'up' | 'down' | 'left' | 'right';

/** The parts of a KeyboardEvent that count. */
export interface KeyInput {
  key: string;
  ctrlKey: boolean;
  metaKey: boolean;
  shiftKey: boolean;
  altKey: boolean;
}

export interface KeyState {
  /** page: outside the grid; field: input, select or text editor; grid: element focused; moving: element picked up */
  focus: 'page' | 'field' | 'grid' | 'moving';
  /** No right to change something, or a mode that is shown only */
  readonly: boolean;
}

export type KeyAction =
  | { type: 'focus'; direction: Direction }
  | { type: 'first' | 'last' | 'edit' | 'pickUp' | 'remove' | 'duplicate' | 'drop' | 'cancel' | 'undo' | 'redo' | 'save' }
  | { type: 'shift' | 'resize'; direction: Direction };

const ARROWS: Readonly<Record<string, Direction>> = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'left', ArrowRight: 'right' };

/** Action of a key press; null leaves the key to the browser. */
export function keyAction(input: KeyInput, state: KeyState): KeyAction | null {
  const action = findAction(input, state.focus);
  const reading = action !== null && ['focus', 'first', 'last', 'edit', 'cancel'].includes(action.type);

  return state.readonly && !reading ? null : action;
}

function findAction(input: KeyInput, focus: KeyState['focus']): KeyAction | null {
  const { key, ctrlKey, metaKey, shiftKey, altKey } = input;
  if (altKey) {
    // Also AltGr, which Windows reports as Ctrl and Alt
    return null;
  }
  if (ctrlKey || metaKey) {
    return shortcut(key.toLowerCase(), ctrlKey, shiftKey, focus);
  }
  const direction = ARROWS[key];
  if (focus === 'moving') {
    if (direction !== undefined) {
      return { type: shiftKey ? 'resize' : 'shift', direction };
    }
    if (key === 'Enter' || key === ' ') {
      return { type: 'drop' };
    }
    return key === 'Escape' ? { type: 'cancel' } : null;
  }
  if (focus !== 'grid' || shiftKey) {
    return null;
  }
  if (direction !== undefined) {
    return { type: 'focus', direction };
  }
  switch (key) {
    case 'Home': return { type: 'first' };
    case 'End': return { type: 'last' };
    case 'Enter': return { type: 'edit' };
    case ' ': return { type: 'pickUp' };
    case 'Delete': return { type: 'remove' };
    default: return null;
  }
}

/** Shortcuts with Ctrl or Cmd. While an element is picked up, only saving is possible, so nothing changes under it. */
function shortcut(key: string, ctrlKey: boolean, shiftKey: boolean, focus: KeyState['focus']): KeyAction | null {
  if (key === 's' && !shiftKey) {
    return { type: 'save' };
  }
  if (focus === 'field' || focus === 'moving') {
    return null;
  }
  if (key === 'z') {
    return { type: shiftKey ? 'redo' : 'undo' };
  }
  if (key === 'y' && ctrlKey && !shiftKey) {
    return { type: 'redo' };
  }
  return key === 'd' && !shiftKey && focus === 'grid' ? { type: 'duplicate' } : null;
}

/** Keys of the elements visible in the view, row by row: order of the options and of Home and End. */
export function visibleOrder(layout: Layout, view: Alias): string[] {
  return layout.elements
    .filter((element) => element.views[view].visible)
    .sort((a, b) => a.views[view].startRow - b.views[view].startRow || a.views[view].startCol - b.views[view].startCol)
    .map((element) => element.key);
}

/**
 * Next visible element that lies completely in a direction, null if there is none. Elements beside the focused one come
 * first, then the nearest. Elements lying on the focused one (old worlds) follow in their order, so none is out of reach.
 */
export function neighbour(layout: Layout, view: Alias, key: string, direction: Direction): string | null {
  const vertical = direction === 'up' || direction === 'down';
  const forward = direction === 'down' || direction === 'right';
  const along = (rect: Rect): [number, number] => (vertical ? [rect.startRow, rect.endRow] : [rect.startCol, rect.endCol]);
  const across = (rect: Rect): [number, number] => (vertical ? [rect.startCol, rect.endCol] : [rect.startRow, rect.endRow]);
  /** Cells between two ranges, below 1 if they overlap */
  const gap = (a: [number, number], b: [number, number]): number => Math.max(b[0] - a[1], a[0] - b[1]);
  const from = elementOf(layout, key).views[view];
  const order = visibleOrder(layout, view);
  const position = order.indexOf(key);
  const found = order.flatMap((entry, index) => {
    const rect = elementOf(layout, entry).views[view];
    const aside = Math.max(0, gap(across(from), across(rect)));
    const distance = forward ? along(rect)[0] - along(from)[1] : along(from)[0] - along(rect)[1];
    if (distance > 0) {
      return [{ entry, aside, distance, start: across(rect)[0] }];
    }
    const covers = aside === 0 && gap(along(from), along(rect)) <= 0;
    return covers && (forward ? index > position : index < position) ? [{ entry, aside, distance: 0, start: across(rect)[0] }] : [];
  }).sort((a, b) => a.aside - b.aside || a.distance - b.distance || a.start - b.start);

  return found[0]?.entry ?? null;
}

/** Element that gets the focus after $key is gone: the next one, at the end the one before; null: the library. */
export function focusAfterRemoval(order: readonly string[], key: string): string | null {
  const index = order.indexOf(key);

  return index < 0 ? order[0] ?? null : order[index + 1] ?? order[index - 1] ?? null;
}

/**
 * Next target while an element is picked up. It may lie on other elements, so they can be passed, but not beyond the
 * columns; downwards the grid grows. Resizing stays within the limits of the element and the mode; an element of an old
 * world that is larger than allowed can get smaller step by step.
 */
export function stepTarget(layout: Layout, key: string, target: Rect, type: 'shift' | 'resize', direction: Direction): Rect {
  const down = direction === 'down' ? 1 : direction === 'up' ? -1 : 0;
  const right = direction === 'right' ? 1 : direction === 'left' ? -1 : 0;
  const next = type === 'shift'
    ? { startRow: target.startRow + down, startCol: target.startCol + right, endRow: target.endRow + down, endCol: target.endCol + right }
    : { ...target, endRow: target.endRow + down, endCol: target.endCol + right };
  const { rows, cols } = sizeOf(next);
  const { minRows, minCols, maxRows, maxCols } = elementOf(layout, key).limits;
  const most = Math.min(maxRows ?? MAX_ROWS, layout.rules.maxElementRows ?? MAX_ROWS);
  const inside = next.startRow >= 1 && next.startCol >= 1 && (next.endCol <= layout.cols || right <= 0) && next.endRow <= MAX_ROWS;
  const allowed = type === 'shift'
    || (down < 0 && rows >= Math.max(minRows, 1)) || (down > 0 && rows <= most)
    || (right < 0 && cols >= Math.max(minCols, 1)) || (right > 0 && cols <= (maxCols ?? cols));

  return inside && allowed ? next : target;
}
