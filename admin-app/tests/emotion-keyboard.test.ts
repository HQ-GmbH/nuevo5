// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Keyboard of the designer: actions, next element and target of a move.
import { describe, expect, it } from 'vitest';
import { focusAfterRemoval, keyAction, neighbour, stepTarget, visibleOrder, type Direction, type KeyInput, type KeyState } from '../src/features/emotion-designer/keyboard';
import type { ModeRules } from '../src/features/emotion-designer/types';
import { grid, rect, text } from './fixtures/emotionLayout';

/** "Ctrl+Shift+z" in a state */
function press(keys: string, focus: KeyState['focus'], readonly = false): string | null {
  const parts = keys.split('+');
  const input: KeyInput = {
    key: parts.at(-1) === 'Space' ? ' ' : parts.at(-1) ?? '', ctrlKey: parts.includes('Ctrl'), metaKey: parts.includes('Cmd'), shiftKey: parts.includes('Shift'), altKey: parts.includes('Alt'),
  };
  const action = keyAction(input, { focus, readonly });
  return action === null ? null : 'direction' in action ? `${action.type} ${action.direction}` : action.type;
}

describe('keys', () => {
  it.each([
    ['ArrowUp', 'focus up'], ['ArrowDown', 'focus down'], ['ArrowLeft', 'focus left'], ['ArrowRight', 'focus right'], ['Home', 'first'], ['End', 'last'],
    ['Enter', 'edit'], ['Space', 'pickUp'], ['Delete', 'remove'], ['Ctrl+d', 'duplicate'], ['Cmd+d', 'duplicate'], ['Escape', null], ['Tab', null], ['a', null],
    ['Shift+ArrowUp', null], ['Alt+ArrowLeft', null], ['Ctrl+ArrowLeft', null], ['Shift+Tab', null],
  ])('in the grid: %s', (keys, action) => {
    expect(press(keys, 'grid')).toBe(action);
  });

  it.each([
    ['ArrowUp', 'shift up'], ['ArrowRight', 'shift right'], ['Shift+ArrowDown', 'resize down'], ['Shift+ArrowLeft', 'resize left'], ['Enter', 'drop'], ['Space', 'drop'],
    ['Escape', 'cancel'], ['Delete', null], ['Home', null], ['Tab', null], ['Ctrl+z', null], ['Ctrl+d', null], ['Ctrl+s', 'save'],
  ])('with an element picked up: %s', (keys, action) => {
    expect(press(keys, 'moving')).toBe(action);
  });

  it('on the page: undo, redo and save, but not in fields', () => {
    for (const focus of ['page', 'grid'] as const) {
      expect(['Ctrl+z', 'Cmd+z', 'Ctrl+Shift+Z', 'Cmd+Shift+Z', 'Ctrl+y', 'Cmd+y', 'Ctrl+s', 'Cmd+s'].map((keys) => press(keys, focus))).toEqual(['undo', 'undo', 'redo', 'redo', 'redo', null, 'save', 'save']);
    }
    expect(['Ctrl+z', 'Ctrl+Shift+Z', 'Ctrl+y', 'Delete', 'ArrowUp', 'Space', 'Enter', 'Ctrl+d', 'Ctrl+s'].map((keys) => press(keys, 'field'))).toEqual([...Array(8).fill(null), 'save']);
    expect(['Delete', 'ArrowUp', 'Ctrl+d', 'Ctrl+Alt+z'].map((keys) => press(keys, 'page'))).toEqual([null, null, null, null]);
  });

  it('changes nothing without the right', () => {
    expect(['ArrowUp', 'End', 'Enter', 'Space', 'Delete', 'Ctrl+d', 'Ctrl+z', 'Ctrl+s'].map((keys) => press(keys, 'grid', true))).toEqual(['focus up', 'last', 'edit', null, null, null, null, null]);
  });
});

describe('next element', () => {
  const layout = grid({ banner: '1/1–2/4', left: '3/1–3/2', right: '3/3–5/4', low: '5/1–5/1', gone: '!4/1–4/1' });
  const next = (key: string, direction: Direction) => neighbour(layout, 'xl', key, direction);

  it('is the nearest one beside the focused element', () => {
    expect([next('banner', 'down'), next('left', 'down'), next('left', 'right'), next('right', 'left'), next('low', 'up'), next('low', 'right'), next('right', 'up')])
      .toEqual(['left', 'low', 'right', 'left', 'left', 'right', 'banner']);
    expect([next('banner', 'up'), next('banner', 'left'), next('low', 'left'), next('right', 'down')]).toEqual([null, null, null, null]);
    expect(visibleOrder(layout, 'xl')).toEqual(['banner', 'left', 'right', 'low']);
  });

  it('is found across gaps', () => {
    const wide = grid({ a: '1/1–1/1', b: '3/3–3/3', c: '4/2–4/2' });
    expect([neighbour(wide, 'xl', 'a', 'right'), neighbour(wide, 'xl', 'a', 'down'), neighbour(wide, 'xl', 'b', 'left')]).toEqual(['b', 'c', 'c']);
  });

  it('reaches elements lying on others in old worlds', () => {
    const old = grid({ a: '1/1–2/2', b: '1/1–1/1', c: '1/3–1/3' });
    expect([neighbour(old, 'xl', 'a', 'right'), neighbour(old, 'xl', 'b', 'left'), neighbour(old, 'xl', 'b', 'right')]).toEqual(['b', 'a', 'c']);
  });

  it('reaches every element of an ordinary grid', () => {
    const grids = [layout, grid({ a: '1/1–2/1', b: '1/2–1/4', c: '2/2–2/3', d: '2/4–4/4', e: '3/1–3/3', f: '4/1–4/1', g: '4/2–4/3' }), grid({ a: '1/4–1/4', b: '2/1–2/1', c: '4/3–4/3', d: '3/2–3/2' })];
    for (const entry of grids) {
      const order = visibleOrder(entry, 'xl');
      const reached = new Set(order.slice(0, 1));
      for (const key of reached) {
        for (const direction of ['up', 'down', 'left', 'right'] as const) {
          const found = neighbour(entry, 'xl', key, direction);
          if (found !== null) {
            reached.add(found);
          }
        }
      }
      expect([...reached].sort()).toEqual([...order].sort());
    }
  });

  it('after removing is the following one, else the one before', () => {
    expect([focusAfterRemoval(['a', 'b', 'c'], 'b'), focusAfterRemoval(['a', 'b'], 'b'), focusAfterRemoval(['a'], 'a')]).toEqual(['c', 'a', null]);
  });
});

describe('target of a move', () => {
  const layout = grid({ a: '1/1–1/2', b: '1/3–1/4' }, { limits: { a: { minCols: 2, maxRows: 2 } } });
  const go = (from: string, type: 'shift' | 'resize', direction: Direction, of = layout) => text(stepTarget(of, 'a', rect(from), type, direction));

  it('passes other elements and stops at the edges, except below', () => {
    expect([go('1/1–1/2', 'shift', 'right'), go('1/3–1/4', 'shift', 'right'), go('1/1–1/2', 'shift', 'left'), go('1/1–1/2', 'shift', 'up'), go('4/1–4/2', 'shift', 'down')])
      .toEqual(['1/2–1/3', '1/3–1/4', '1/1–1/2', '1/1–1/2', '5/1–5/2']);
  });

  it('keeps the limits of the element and of the mode', () => {
    expect([go('1/1–1/2', 'resize', 'left'), go('1/1–1/2', 'resize', 'right'), go('1/3–1/4', 'resize', 'right'), go('1/1–1/2', 'resize', 'up'), go('1/1–1/2', 'resize', 'down'), go('1/1–2/2', 'resize', 'down')])
      .toEqual(['1/1–1/2', '1/1–1/3', '1/3–1/4', '1/1–1/2', '1/1–2/2', '1/1–2/2']);
    const rows: ModeRules = { sections: null, maxElementRows: 1, resizeRow: false };
    expect(go('1/1–1/2', 'resize', 'down', { ...layout, rules: rows })).toBe('1/1–1/2');
  });

  it('makes an old element that is larger than allowed smaller step by step', () => {
    const rows: ModeRules = { sections: null, maxElementRows: 1, resizeRow: false };
    expect([go('1/1–3/2', 'resize', 'up', { ...layout, rules: rows }), go('1/1–4/2', 'resize', 'up'), go('1/1–4/2', 'resize', 'right'), go('1/1–4/2', 'resize', 'down')])
      .toEqual(['1/1–2/2', '1/1–3/2', '1/1–4/3', '1/1–4/2']);
  });

  it('brings an old place beyond the columns back inside', () => {
    expect([go('1/4–1/6', 'shift', 'left'), go('1/4–1/6', 'shift', 'right'), go('1/4–1/6', 'shift', 'down')]).toEqual(['1/3–1/5', '1/4–1/6', '2/4–2/6']);
  });
});
