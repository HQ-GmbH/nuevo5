// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Filter panels of a page and saved views for ResourceList (docs/backend/admin-app-components.md).
import { toRaw } from 'vue';
import type { ListFilterValue } from './lists';

/** View every user has, set by the page. */
export interface PresetView {
  id: string;
  name: string;
  /** Fields of the filter panel that differ from the empty one */
  panel?: Readonly<Record<string, unknown>>;
  /** Values of the filter bar (prop "filters") by key */
  filters?: Readonly<Record<string, ListFilterValue>>;
}

export type OperatorFilters = Record<string, Record<string, string | number | null>>;

/** Filled field of a filter panel; fields in an object of the state have the path "text.city". */
export interface PanelField {
  path: string;
  value: unknown;
}

const PREFIX = 'panel.';
const MAX_VALUE = 500;

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isBlank(value: unknown): boolean {
  return value === null || value === undefined || (typeof value === 'string' && value.trim() === '') || (Array.isArray(value) && value.length === 0);
}

/** Copy without reactivity; the states consist of texts, numbers, lists and plain objects. */
export function copyPanel<P extends object>(state: P): P {
  return JSON.parse(JSON.stringify(toRaw(state))) as P;
}

/** Fields of the panel that differ from the empty one. */
export function panelFields(state: object, empty: object): PanelField[] {
  return Object.entries(state).flatMap(([key, value]): PanelField[] => {
    const initial = (empty as Record<string, unknown>)[key];
    if (isObject(value)) {
      return Object.entries(value).filter(([part, item]) => !isBlank(item) && item !== (isObject(initial) ? initial[part] : undefined)).map(([part, item]) => ({ path: `${key}.${part}`, value: item }));
    }

    return (isBlank(value) && isBlank(initial)) || JSON.stringify(value) === JSON.stringify(initial) ? [] : [{ path: key, value }];
  });
}

/** The empty panel with these fields filled; what does not belong to the panel is left out. */
export function fillPanel<P extends object>(empty: P, fields: readonly PanelField[]): P {
  const result = copyPanel(empty) as Record<string, unknown>;
  for (const { path, value } of fields) {
    const [key = '', part, ...rest] = path.split('.');
    if (!Object.hasOwn(result, key) || rest.length > 0 || part === '__proto__') {
      continue;
    }
    const target = result[key];
    if (part === undefined && !isObject(target)) {
      // lists stay lists, single values single
      if (Array.isArray(target) === Array.isArray(value) && !isObject(value)) {
        result[key] = value;
      }
    } else if (part !== undefined && isObject(target) && !isObject(value) && !Array.isArray(value)) {
      target[part] = value;
    }
  }

  return result as P;
}

/** Fields of the panel as part of a saved view. */
export function panelToQuery(fields: readonly PanelField[]): Record<string, string> {
  return Object.fromEntries(fields.map(({ path, value }) => [`${PREFIX}${path}`, JSON.stringify(value)] as const).filter(([, text]) => text.length <= MAX_VALUE));
}

export function panelFromQuery(query: Readonly<Record<string, string>>): PanelField[] {
  return Object.entries(query).filter(([name]) => name.startsWith(PREFIX)).flatMap(([name, text]): PanelField[] => {
    try {
      return [{ path: name.slice(PREFIX.length), value: JSON.parse(text) as unknown }];
    } catch {
      return [];
    }
  });
}

const SORT = 'sort';
const SEARCH = 'q';

/** The parts of the state that belong to the view: without columns neither sorting, without term no search. */
export function viewQuery(state: Readonly<Record<string, string>>, parts: { columns: boolean; term: boolean }): Record<string, string> {
  return Object.fromEntries(Object.entries(state).filter(([name]) => (name !== SORT || parts.columns) && (name !== SEARCH || parts.term)));
}

function sorted(query: Readonly<Record<string, string>>): string {
  return JSON.stringify(Object.entries(query).sort(([a], [b]) => (a < b ? -1 : 1)));
}

/** Whether the list shows this view: columns and sorting count only if the view contains them. */
export function showsView(view: { query: Readonly<Record<string, string>>; hidden?: readonly string[]; extra?: readonly string[] }, state: Readonly<Record<string, string>>, hidden: readonly string[], extra: readonly string[] = []): boolean {
  const columns = view.hidden !== undefined;
  const same = (a: readonly string[], b: readonly string[]): boolean => JSON.stringify([...a].sort()) === JSON.stringify([...b].sort());

  return sorted(view.query) === sorted(viewQuery(state, { columns, term: true }))
    && (!columns || (same(view.hidden ?? [], hidden) && same(view.extra ?? [], extra)));
}

/** Id of a new view: letters and numbers, unique within the list. */
export function newViewId(taken: readonly string[]): string {
  for (;;) {
    const id = Array.from(crypto.getRandomValues(new Uint8Array(5)), (byte) => byte.toString(36)).join('').slice(0, 10);
    if (!taken.includes(id)) {
      return id;
    }
  }
}
