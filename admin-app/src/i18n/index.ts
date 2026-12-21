// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createI18n } from 'vue-i18n';
import de from './de';
import en from './en';
// Texts of the modules are loaded with their pages (loadModuleMessages(), called by the router), so they are not part
// of the initial bundle. Texts the menu and the start page need from them are in shell.ts.
import shell from './shell';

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
    de: mergeDeep(de, shell.de),
    en: mergeDeep(en, shell.en),
  },
});

type Messages = Record<string, unknown>;
type ModuleMessages = { de: Messages; en: Messages };

/** Groups of module texts and their files; the router names the group of a page in meta.messages. */
const MODULES = {
  articles: () => Promise.all([
    import('./articleCategoriesImages'),
    import('./articleVariants'),
    import('./articleTabs'),
    import('./articleTranslations'),
    import('./articleEsdStatistic'),
    import('./articleMassEdit'),
    import('./articleRowEdit'),
    import('./articleImportExport'),
    import('./backgroundRuns'),
  ]).then(([categoriesImages, variants, tabs, translations, esdStatistic, massEdit, rowEdit, importExport, runs]): ModuleMessages[] => [
    categoriesImages.default,
    { de: { variants: variants.default.de }, en: { variants: variants.default.en } },
    { de: { articleTabs: tabs.default.de }, en: { articleTabs: tabs.default.en } },
    { de: { articleTranslations: translations.default.de }, en: { articleTranslations: translations.default.en } },
    {
      de: { articleEsd: esdStatistic.default.de.esd, articleStatistic: esdStatistic.default.de.statistic },
      en: { articleEsd: esdStatistic.default.en.esd, articleStatistic: esdStatistic.default.en.statistic },
    },
    massEdit.default,
    rowEdit.default,
    importExport.default,
    runs.default,
  ]),
  hqSearch: () => import('./enterpriseSearch').then(({ default: search }): ModuleMessages[] => [
    { de: { hqSearch: search.de }, en: { hqSearch: search.en } },
  ]),
  datev: () => Promise.all([import('./datev'), import('./backgroundRuns')])
    .then(([datev, runs]): ModuleMessages[] => [datev.default, runs.default]),
} satisfies Record<string, () => Promise<ModuleMessages[]>>;

export type MessageModule = keyof typeof MODULES;

export const MESSAGE_MODULES = Object.keys(MODULES) as MessageModule[];

const loading = new Map<MessageModule, Promise<void>>();

/** Loads the texts of a module group once and adds them to both languages. */
export function loadModuleMessages(module: MessageModule): Promise<void> {
  let promise = loading.get(module);
  if (!promise) {
    promise = MODULES[module]().then((parts) => {
      for (const part of parts) {
        for (const locale of LOCALES) {
          i18n.global.mergeLocaleMessage(locale, part[locale] as never);
        }
      }
    });
    promise.catch(() => loading.delete(module));
    loading.set(module, promise);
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
