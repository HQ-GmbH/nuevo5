// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Undo and redo of the designer and what saving changes in the steps.
import { describe, expect, it } from 'vitest';
import { afterSaving, currentState, mapStates, record, redo, redoText, startHistory, undo, undoText, type DesignerState, type ElementData, type History } from '../src/features/emotion-designer/history';
import { add, changedPlaces, normalize, remove } from '../src/features/emotion-designer/layout';
import { VIEWS } from '../src/features/emotion-designer/types';
import { grid, layoutOf, rect, text, view } from './fixtures/emotionLayout';

const step = (key: string) => ({ key });
const states = (history: History<unknown>): unknown[] => history.entries.map((entry) => entry.state);

describe('steps', () => {
  it('goes back and forward and names the steps', () => {
    const history = record(record(startHistory('a'), 'b', step('moved'), 0), 'c', { key: 'added', values: { name: 'Banner' } }, 1);
    expect([currentState(history), undoText(history), redoText(history)]).toEqual(['c', { key: 'added', values: { name: 'Banner' } }, null]);
    const back = undo(history);
    expect([currentState(back), undoText(back)?.key, redoText(back)?.key]).toEqual(['b', 'moved', 'added']);
    expect(currentState(redo(back))).toBe('c');
    const first = undo(undo(back));
    expect([currentState(first), undoText(first), currentState(undo(first))]).toEqual(['a', null, 'a']);
    expect(redo(history)).toBe(history);
  });

  it('drops undone steps with the next one and ignores steps without a change', () => {
    const history = undo(record(record(startHistory('a'), 'b', step('1'), 0), 'c', step('2'), 1));
    expect(states(record(history, 'd', step('3'), 2))).toEqual(['a', 'b', 'd']);
    expect(record(history, 'b', step('3'), 2)).toBe(history);
  });

  it('keeps 100 steps', () => {
    let history = startHistory(0);
    for (let value = 1; value <= 150; value++) {
      history = record(history, value, step('n'), value);
    }
    expect([history.entries.length, history.index, currentState(history)]).toEqual([101, 100, 150]);
    for (let count = 0; count < 200; count++) {
      history = undo(history);
    }
    expect(currentState(history)).toBe(50);
  });
});

describe('typing', () => {
  it('joins input in one field up to a break of one second', () => {
    let history = record(startHistory(''), 'a', step('text'), 1000, '1.title');
    history = record(history, 'ab', step('text'), 1900, '1.title');
    history = record(history, 'abc', step('text'), 2900, '1.title');
    expect(states(history)).toEqual(['', 'abc']);
    expect(states(record(history, 'abcd', step('text'), 3901, '1.title'))).toEqual(['', 'abc', 'abcd']);
    expect(states(record(history, 'x', step('text'), 3000, '1.link'))).toEqual(['', 'abc', 'x']);
    expect(states(record(record(history, 'moved', step('move'), 3000), 'y', step('text'), 3100, '1.title'))).toEqual(['', 'abc', 'moved', 'y']);
  });

  it('starts a new step after undo and after saving', () => {
    const history = record(record(startHistory('a'), 'b', step('text'), 0, 'f'), 'c', step('other'), 1);
    expect(states(record(undo(history), 'd', step('text'), 2, 'f'))).toEqual(['a', 'b', 'd']);
    const saved = mapStates(record(startHistory('a'), 'b', step('text'), 0, 'f'), (state) => `${state}!`);
    expect(states(record(saved, 'c', step('text'), 1, 'f'))).toEqual(['a!', 'b!', 'c']);
  });
});

describe('after saving', () => {
  const data = (id: number | null, more: Partial<ElementData> = {}): ElementData => ({ id, componentId: 3, xType: 'emotion-components-banner', cssClass: null, values: { 5: 'media/image/a.jpg' }, copyOf: null, ...more });
  const base: DesignerState = { layout: grid({ a: '1/1–1/1', b: '2/1–2/1' }), cellSpacing: 10, cellHeight: 185, elements: { a: data(1), b: data(2) } };

  it('gives new elements their ID and base position in every step', () => {
    const added: DesignerState = { ...base, layout: layoutOf(add(base.layout, { key: 'n' }, VIEWS)), elements: { ...base.elements, n: data(null, { copyOf: 1 }) } };
    const later: DesignerState = { ...added, elements: { ...added.elements, n: data(null, { copyOf: 1, cssClass: 'wide' }) } };
    const saved = { created: { n: { id: 9, base: rect('1/2–1/2') } }, deleted: [], placesSent: true };
    const history = mapStates(record(record(startHistory(base), added, step('added'), 0), later, step('class'), 1), (state) => afterSaving(state, saved));
    for (const state of [currentState(history), currentState(undo(history))]) {
      expect(state.elements.n).toMatchObject({ id: 9, copyOf: null });
      expect(text(state.layout.elements[2]?.base ?? rect('0/0–0/0'))).toBe('1/2–1/2');
    }
    expect(changedPlaces(currentState(history).layout, currentState(undo(history)).layout)).toEqual([]);
    expect(currentState(undo(undo(history)))).toEqual(base);
  });

  it('makes a removed element a new one, with all values and a mark for the lost translations', () => {
    const removed: DesignerState = { ...base, layout: layoutOf(remove(base.layout, 'a')), elements: { b: data(2, { copyOf: 1 }) } };
    const history = mapStates(record(startHistory(base), removed, step('removed'), 0), (state) => afterSaving(state, { created: {}, deleted: [1], placesSent: false }));
    expect(currentState(history).elements.b).toMatchObject({ id: 2, copyOf: null });
    const back = currentState(undo(history));
    expect(back.elements.a).toEqual(data(null, { restored: true }));
    const again = afterSaving(back, { created: { a: { id: 11, base: rect('1/1–1/1') } }, deleted: [], placesSent: true });
    expect(again.elements.a).toEqual(data(11));
  });

  it('knows that all views are stored once places were sent', () => {
    const layout = normalize({ mode: 'fluid', cols: 4, rows: 4, elements: [{ key: 'a', position: rect('1/1–1/1'), viewports: { xl: view('1/1–1/1') } }] });
    const state: DesignerState = { ...base, layout, elements: { a: data(1) } };
    const filled = (placesSent: boolean) => afterSaving(state, { created: {}, deleted: [], placesSent }).layout.elements[0]?.filled;
    expect([filled(false), filled(true)]).toEqual([['xs', 's', 'm', 'l'], []]);
  });
});
