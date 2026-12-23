// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Undo and redo of the designer: a list of unchangeable states. What is selected and which view is open do not belong to it.
import type { Layout, Rect } from './types';

/** Most steps that can be undone. */
export const MAX_STEPS = 100;
/** Typing in the same field with shorter breaks is one step (milliseconds). */
export const TYPING_BREAK = 1000;

/** Text of a step as i18n key with its values, so it follows a change of the language. */
export interface StepText {
  key: string;
  values?: Readonly<Record<string, string | number>>;
}

interface Entry<T> {
  state: T;
  /** Step that led to this state; null for the first one */
  text: StepText | null;
  /** Field whose input the step holds, null for everything else */
  field: string | null;
  time: number;
}

export interface History<T> {
  readonly entries: ReadonlyArray<Entry<T>>;
  readonly index: number;
}

export function startHistory<T>(state: T): History<T> {
  return { entries: [{ state, text: null, field: null, time: 0 }], index: 0 };
}

function entryAt<T>(history: History<T>, index: number): Entry<T> {
  const entry = history.entries[index];
  if (entry === undefined) {
    throw new RangeError('No such step');
  }
  return entry;
}

export function currentState<T>(history: History<T>): T {
  return entryAt(history, history.index).state;
}

/**
 * Adds a step and drops the steps that were undone. $field (element and field) joins the input into one step until there
 * is a break or something else happens.
 */
export function record<T>(history: History<T>, state: T, text: StepText, now: number, field: string | null = null): History<T> {
  const last = entryAt(history, history.index);
  if (state === last.state) {
    return history;
  }
  const typing = field !== null && field === last.field && history.index === history.entries.length - 1 && now - last.time <= TYPING_BREAK;
  const kept = history.entries.slice(0, typing ? history.index : history.index + 1);
  const entries = [...kept, { state, text, field, time: now }].slice(-(MAX_STEPS + 1));

  return { entries, index: entries.length - 1 };
}

export function undo<T>(history: History<T>): History<T> {
  return history.index === 0 ? history : { ...history, index: history.index - 1 };
}

export function redo<T>(history: History<T>): History<T> {
  return history.index === history.entries.length - 1 ? history : { ...history, index: history.index + 1 };
}

/** Text of the step that undo() takes back, null if there is none. */
export function undoText<T>(history: History<T>): StepText | null {
  return entryAt(history, history.index).text;
}

/** Text of the step that redo() repeats, null if there is none. */
export function redoText<T>(history: History<T>): StepText | null {
  return history.entries[history.index + 1]?.text ?? null;
}

/** Changes every state, for what saving returns. The next input starts a new step. */
export function mapStates<T>(history: History<T>, change: (state: T) => T): History<T> {
  return { ...history, entries: history.entries.map((entry) => ({ ...entry, state: change(entry.state), field: null })) };
}

/** Content of an element, next to its place in the layout. */
export interface ElementData {
  /** null: not saved yet */
  id: number | null;
  componentId: number;
  xType: string;
  cssClass: string | null;
  /** Raw values by field ID as the server sent them (values.ts) */
  values: Readonly<Record<number, unknown>>;
  /** Saved element whose translations a new copy takes over */
  copyOf: number | null;
  /** Was saved, then deleted and brought back: it is saved as a new element without its translations and unknown values */
  restored?: true;
}

/** One state of the history. */
export interface DesignerState {
  layout: Layout;
  cellSpacing: number;
  cellHeight: number;
  /** By key of the element */
  elements: Readonly<Record<string, ElementData>>;
}

export interface SavedChanges {
  /** New elements by key, with the ID of the answer and the base position that was sent */
  created: Readonly<Record<string, { id: number; base: Rect }>>;
  /** IDs of the elements that were deleted by saving */
  deleted: readonly number[];
  /** Whether places were sent (changedPlaces() was not empty): then all views are stored */
  placesSent: boolean;
}

/**
 * State after saving, for every step of the history: new elements get their ID, elements that no longer exist on the
 * server become new ones, so undoing a removal after saving creates them again.
 */
export function afterSaving(state: DesignerState, saved: SavedChanges): DesignerState {
  const elements = Object.fromEntries(Object.entries(state.elements).map(([key, element]) => {
    const created = saved.created[key];
    if (created !== undefined) {
      const { restored: _restored, ...rest } = element;
      return [key, { ...rest, id: created.id, copyOf: null }];
    }
    if (element.id !== null && saved.deleted.includes(element.id)) {
      return [key, { ...element, id: null, copyOf: null, restored: true as const }];
    }
    return [key, element.copyOf !== null && saved.deleted.includes(element.copyOf) ? { ...element, copyOf: null } : element];
  }));
  const places = state.layout.elements.map((element) => {
    const base = saved.created[element.key]?.base ?? element.base;
    return { ...element, base, filled: saved.placesSent ? [] : element.filled };
  });

  return { ...state, layout: { ...state.layout, elements: places }, elements };
}
