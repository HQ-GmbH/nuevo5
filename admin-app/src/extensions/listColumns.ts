// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Columns of plugins in a list (ResourceList.vue): which are shown, how the choice of the user is stored and their own
// display. The server names them in the schema of the list ("extensionColumns", docs/plugins/listen.md).
import { type Component, markRaw, shallowReactive, watch } from 'vue';
import type { ListKind } from '../../../plugin-sdk/admin/index';
import type { ExtensionColumn } from '../api/types/common';
import type { CellFormat } from '../lists';
import { cellFor } from './registry';

/** Columns of plugins at the same time, as on the server */
export const MAX_EXTENSION_COLUMNS = 10;
/** Stored for a list, also of plugins that are switched off at the moment (BackendUserSettings) */
const MAX_STORED = 50;

/** Stored choice: hidden columns, and those of plugins that were switched on */
export interface ColumnChoice {
  hidden: readonly string[];
  extra: readonly string[];
}

export function isExtensionColumn(key: string): boolean {
  return key.startsWith('ext.');
}

export const FORMATS: Readonly<Record<ExtensionColumn['type'], CellFormat | undefined>> = {
  text: undefined, integer: 'number', decimal: 'number', money: 'money', boolean: 'boolean', date: 'date', datetime: 'datetime',
};

export function shownExtensions(columns: readonly ExtensionColumn[], { hidden, extra }: ColumnChoice): ExtensionColumn[] {
  return columns.filter(({ key, visible }) => (visible ? !hidden.includes(key) : extra.includes(key))).slice(0, MAX_EXTENSION_COLUMNS);
}

/** Switches a column on or off. What belongs to plugins that are off now stays in the choice. */
export function toggleExtension(columns: readonly ExtensionColumn[], choice: ColumnChoice, key: string): ColumnChoice {
  const place = columns.find((column) => column.key === key)?.visible === true ? 'hidden' : 'extra';
  const next = choice[place].includes(key) ? choice[place].filter((item) => item !== key) : [...choice[place], key];

  return { ...choice, [place]: place === 'extra' ? next.slice(-MAX_STORED) : next };
}

/** Without columns the list does not have (any more), to compare a view with what is shown. */
export function presentColumns(keys: readonly string[], columns: readonly ExtensionColumn[]): string[] {
  return keys.filter((key) => !isExtensionColumn(key) || columns.some((column) => column.key === key));
}

export interface LoadedCell {
  /** Label of the plugin */
  plugin: string;
  component: Component;
}

/** Own displays of the columns shown, by key, each loaded once. Until then and after an error the list shows the value itself. */
export function useExtensionCells(list: ListKind, keys: () => readonly string[]): Readonly<Record<string, LoadedCell>> {
  const cells = shallowReactive<Record<string, LoadedCell>>({});
  const asked = new Set<string>();
  watch(keys, (shown) => {
    for (const key of shown) {
      const cell = cellFor(list, key);
      if (cell === null || asked.has(key)) {
        continue;
      }
      asked.add(key);
      Promise.resolve().then(cell.component).then(({ default: component }) => {
        if (!['object', 'function'].includes(typeof component) || component === null) {
          throw new Error('The module exports no component');
        }
        cells[key] = { plugin: cell.owner.label, component: markRaw(component) };
      }).catch((error: unknown) => console.error(`Column "${key}" of the plugin "${cell.owner.plugin}" cannot be shown`, error));
    }
  }, { immediate: true });

  return cells;
}
