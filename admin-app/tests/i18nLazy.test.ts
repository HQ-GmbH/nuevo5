// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { i18n, loadModuleMessages, mergeDeep } from '../src/i18n';
import { MODULES } from '../src/modules';
import { menuPages } from '../src/navigation';

const LOCALES = ['de', 'en'] as const;

describe('module texts loaded with their pages', () => {
  it('has the menu labels of all modules in both languages before a module is loaded', () => {
    for (const locale of LOCALES) {
      expect(menuPages().navPages.flatMap((page) => [`nav.pages.${page.route}.label`, `nav.pages.${page.route}.hint`]).filter((key) => !i18n.global.te(key, locale))).toEqual([]);
    }
    expect(i18n.global.t('nav.pages.datev-export.label', {}, { locale: 'de' })).toBe('DATEV-Export');
    expect(i18n.global.t('nav.pages.article-import.label', {}, { locale: 'en' })).toBe('Import/Export');
  });

  it('adds the texts of each module in both languages and keeps the menu labels', async () => {
    expect(i18n.global.te('datev.oss.homeHint', 'de')).toBe(false);
    expect(i18n.global.te('hqSearch.title', 'de')).toBe(false);
    for (const module of MODULES) {
      await loadModuleMessages(module.name);
    }
    for (const locale of LOCALES) {
      for (const key of [
        'hqSearch.title', 'variants.title', 'articleTabs.common.save', 'articleTranslations.translations.title', 'articleEsd.title', 'articleStatistic.title',
        'articleCategories.title', 'articleImages.title', 'massEdit.title', 'importExport.heading', 'datev.title', 'datev.oss.homeHint',
        'nav.pages.datev-export.label', 'customers.heading', 'orderList.heading', 'article.heading', 'tokens.title', 'nav.pages.plugin-migration.label',
      ]) {
        expect(i18n.global.te(key, locale), `${locale} ${key}`).toBe(true);
      }
    }
  });

  it('ignores a page without module texts', async () => {
    await expect(loadModuleMessages('unknown')).resolves.toBeUndefined();
  });

  it('merges nested objects', () => {
    expect(mergeDeep({ a: { b: 1, c: 2 }, d: 'x' }, { a: { c: 3 }, e: 'y' })).toEqual({ a: { b: 1, c: 3 }, d: 'x', e: 'y' });
  });
});
