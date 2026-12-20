// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createI18n } from 'vue-i18n';
import de from './de';
import en from './en';
// Texts of the pages of bundled plugins live in their own files, so they do not collide with the core texts
import enterpriseSearch from './enterpriseSearch';
// Tabs of the article page with their own files (C3c4 categories, C3c5 images)
import articleCategoriesImages from './articleCategoriesImages';
// Variants of the article page (C3c6)
import articleVariants from './articleVariants';
// Tabs of the article page with their own endpoints (C3c7 to C3c9)
import articleTabs from './articleTabs';
// Translations, SEO and preview of the article page (C3c10)
import articleTranslations from './articleTranslations';
// ESD and statistic of the article page (C3c11)
import articleEsdStatistic from './articleEsdStatistic';
// Filter builder, filter templates and mass editing of the article overview (C3c12)
import articleMassEdit from './articleMassEdit';
// Row editing and free text field columns of the article overview (C3c13)
import articleRowEdit from './articleRowEdit';
// Import and export of articles (CSV, XLSX)
import articleImportExport from './articleImportExport';
// Background processing of the runs (mass editing, import, export)
import backgroundRuns from './backgroundRuns';
// DATEV export and the info symbol of form fields
import datev from './datev';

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
    de: { ...de, ...articleCategoriesImages.de, hqSearch: enterpriseSearch.de, variants: articleVariants.de, articleTabs: articleTabs.de, articleTranslations: articleTranslations.de, articleEsd: articleEsdStatistic.de.esd, articleStatistic: articleEsdStatistic.de.statistic, ...articleMassEdit.de, ...articleRowEdit.de, ...articleImportExport.de, ...backgroundRuns.de, ...datev.de },
    en: { ...en, ...articleCategoriesImages.en, hqSearch: enterpriseSearch.en, variants: articleVariants.en, articleTabs: articleTabs.en, articleTranslations: articleTranslations.en, articleEsd: articleEsdStatistic.en.esd, articleStatistic: articleEsdStatistic.en.statistic, ...articleMassEdit.en, ...articleRowEdit.en, ...articleImportExport.en, ...backgroundRuns.en, ...datev.en },
  },
});
