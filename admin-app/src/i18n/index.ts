// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createI18n } from 'vue-i18n';
import de from './de';
import en from './en';
// Texts of the pages of bundled plugins live in their own files, so they do not collide with the core texts
import enterpriseSearch from './enterpriseSearch';
// Variants of the article page (C3c6)
import articleVariants from './articleVariants';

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
    de: { ...de, hqSearch: enterpriseSearch.de, variants: articleVariants.de },
    en: { ...en, hqSearch: enterpriseSearch.en, variants: articleVariants.en },
  },
});
