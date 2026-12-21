// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { i18n, loadModuleMessages, MESSAGE_MODULES, mergeDeep } from '../src/i18n';
import articleImportExport from '../src/i18n/articleImportExport';
import datev from '../src/i18n/datev';
import shell from '../src/i18n/shell';

describe('module texts loaded with their pages', () => {
  it('keeps the copies for menu and start page equal to the module files', () => {
    for (const locale of ['de', 'en'] as const) {
      const source = datev[locale].datev;
      expect(shell[locale].datev).toEqual({
        nav: source.nav,
        navSettings: source.navSettings,
        toExport: source.toExport,
        oss: { status: source.oss.status, action: source.oss.action, homeHint: source.oss.homeHint },
      });
      expect(shell[locale].importExport.nav).toBe(articleImportExport[locale].importExport.nav);
    }
  });

  it('has the texts of menu and start page before a module is loaded', () => {
    expect(i18n.global.te('datev.nav', 'de')).toBe(true);
    expect(i18n.global.te('datev.oss.homeHint', 'en')).toBe(true);
    expect(i18n.global.te('importExport.nav', 'de')).toBe(true);
  });

  it('adds the texts of each module group in both languages and keeps the existing ones', async () => {
    const keys = (locale: 'de' | 'en'): string[] => Object.keys(i18n.global.getLocaleMessage(locale));
    expect(keys('de')).not.toContain('hqSearch');
    for (const module of MESSAGE_MODULES) {
      await loadModuleMessages(module);
    }
    for (const locale of ['de', 'en'] as const) {
      expect(keys(locale)).toEqual(expect.arrayContaining([
        'hqSearch', 'variants', 'articleTabs', 'articleTranslations', 'articleEsd', 'articleStatistic', 'articleCategories',
        'articleImages', 'filterBuilder', 'massEdit', 'rowEdit', 'importExport', 'backgroundRuns', 'datev', 'infoHint',
      ]));
      expect(i18n.global.te('importExport.heading', locale)).toBe(true);
      // Keys of the start page stay after the module file was merged
      expect(i18n.global.te('datev.oss.homeHint', locale)).toBe(true);
      expect(i18n.global.te('datev.section.export', locale) || i18n.global.te('datev.nav', locale)).toBe(true);
    }
  });

  it('merges nested objects', () => {
    expect(mergeDeep({ a: { b: 1, c: 2 }, d: 'x' }, { a: { c: 3 }, e: 'y' })).toEqual({ a: { b: 1, c: 3 }, d: 'x', e: 'y' });
  });
});
