// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of what plugins add to the lists of customers, orders and articles, with those of their actions and of
// ExtensionBoundary.vue. The modules of these lists name only this file in "messages" of their module.ts.
import type { ModuleMessages } from '../modules';
import common from './i18n';
import record from './i18nRecord';

export default {
  de: {
    extensions: {
      ...common.de.extensions,
      ...record.de.extensions,
      list: {
        columns: 'Spalten von Plugins',
        columnsLimit: 'Höchstens {max} Spalten von Plugins gleichzeitig.',
        columnsFailed: 'Spalten dieser Plugins ließen sich nicht laden: {plugins}. Einzelheiten stehen im Log des Shops.',
        columnsMissing: 'Eine Spalte eines Plugins gibt es nicht mehr. Lade die Seite neu, dann ist auch die Spaltenauswahl wieder aktuell.',
        unavailable: 'Wert nicht verfügbar',
        toolbar: 'Weitere',
        selection: 'Weitere Aktionen',
        row: 'Aktionen',
        rowOf: 'Weitere Aktionen: {name}',
      },
    },
  },
  en: {
    extensions: {
      ...common.en.extensions,
      ...record.en.extensions,
      list: {
        columns: 'Columns of plugins',
        columnsLimit: 'At most {max} columns of plugins at the same time.',
        columnsFailed: 'Columns of these plugins could not be loaded: {plugins}. The log of the shop has details.',
        columnsMissing: 'A column of a plugin no longer exists. Reload the page to bring the choice of columns up to date.',
        unavailable: 'Value not available',
        toolbar: 'More',
        selection: 'More actions',
        row: 'Actions',
        rowOf: 'More actions: {name}',
      },
    },
  },
} satisfies ModuleMessages;
