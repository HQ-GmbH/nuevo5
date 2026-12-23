// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createI18n } from 'vue-i18n';
import de from './de';
import en from './en';
// de.ts and en.ts hold the texts of the shell and of shared components. The texts of a module are loaded with its pages
// (loadModuleMessages(), called by the router), so they are not part of the initial bundle; only its menu labels are.
import { type AdminModule, type Messages, MODULES } from '../modules';

export type Locale = 'de' | 'en';

export const LOCALES: Locale[] = ['de', 'en'];

/** "de_DE" from the backend user, or the browser language, to a supported locale. */
export function toLocale(value: string | null | undefined): Locale {
  const lang = (value ?? '').slice(0, 2).toLowerCase();
  return lang === 'en' ? 'en' : 'de';
}

export const i18n = createI18n({
  legacy: false,
  locale: toLocale(typeof navigator === 'undefined' ? 'de' : navigator.language),
  fallbackLocale: 'de',
  messages: {
    de: withNavTexts(de, 'de'),
    en: withNavTexts(en, 'en'),
  },
});

/** Texts of the shell with the menu labels of all modules. */
function withNavTexts<T extends Messages>(texts: T, locale: Locale): T {
  return MODULES.reduce((result, module) => mergeDeep(result, module.navTexts?.[locale] ?? {}), texts);
}

const loading = new Map<string, Promise<void>>();

/** Loads the texts of a module (folder name) once and adds them to both languages. */
export function loadModuleMessages(name: string): Promise<void> {
  return loadOnce(name, MODULES.find((module) => module.name === name)?.messages ?? []);
}

/**
 * Loads the texts of the shared components (shared.ts). Only for components that load a shared component on demand
 * inside pages that do not know about it (ConfigForm, ResourceList); pages list the file in "messages" of their module.ts.
 */
export function loadSharedMessages(): Promise<void> {
  return loadOnce('shared components', [() => import('./shared')]);
}

/** Texts of the export button of ResourceList (listExport.ts, backgroundRuns.ts) */
export function loadExportMessages(): Promise<void> {
  return loadOnce('list export', [() => import('./listExport'), () => import('./backgroundRuns')]);
}

/** Texts of the plugins' part of the shell and of ExtensionBoundary.vue */
export function loadExtensionMessages(): Promise<void> {
  return loadOnce('extensions', [() => import('../extensions/i18n')]);
}

/** Texts of the charts, for plugins that use DataChart.vue */
export function loadChartMessages(): Promise<void> {
  return loadOnce('charts', [() => import('./charts')]);
}

/** Texts of the records in the search of the header (searchRecords.ts) */
export function loadSearchMessages(): Promise<void> {
  return loadOnce('search', [() => import('./searchRecords')]);
}

function loadOnce(name: string, files: NonNullable<AdminModule['messages']>): Promise<void> {
  let promise = loading.get(name);
  if (!promise) {
    promise = Promise.all(files.map((load) => load())).then((parts) => {
      for (const { default: texts } of parts) {
        for (const locale of LOCALES) {
          i18n.global.mergeLocaleMessage(locale, texts[locale] as never);
        }
      }
    });
    promise.catch(() => loading.delete(name));
    loading.set(name, promise);
  }

  return promise;
}

/** Deep copy of $target with the values of $source added (objects merged, other values replaced). */
export function mergeDeep<T extends Messages>(target: T, source: Messages): T {
  const result: Messages = { ...target };
  for (const [key, value] of Object.entries(source)) {
    const current = result[key];
    result[key] = isObject(current) && isObject(value) ? mergeDeep(current, value) : value;
  }

  return result as T;
}

function isObject(value: unknown): value is Messages {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}
