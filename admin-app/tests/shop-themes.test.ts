// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { createI18n } from 'vue-i18n';
import type { ShopTheme, ShopThemeShop, ThemeField, ThemeTab } from '../src/api/types/shop-themes';
import texts from '../src/features/shop-themes/i18n';
import {
  changedValues, colorLabel, contrastsOf, defaultText, KEY, namedTabs, readPreviews, setChanges, shownValue, suggestKey, tabOf, themeProblem, visibleThemes, writePreviews,
} from '../src/features/shop-themes/themes';

function theme(id: number, values: Partial<ShopTheme> = {}): ShopTheme {
  return {
    id, key: `Theme${id}`, name: `Theme ${id}`, description: '', author: '', license: '', parentId: null, parentName: null, bundled: false, plugin: null,
    directory: null, available: true, supported: true, configurable: true, hasImage: false, usedBy: [], childNames: [], deletable: true, ...values,
  };
}

function field(name: string, values: Partial<ThemeField> = {}): ThemeField {
  return { name, type: 'color', unit: null, label: name, support: null, help: null, required: false, default: null, options: [], maxLength: null, min: null, max: null, ...values };
}

const shop: ShopThemeShop = { id: 1, name: 'Shop', active: true, default: true, themeId: 3, documentThemeId: 3, changed: 'h:1' };

describe('themes', () => {
  it('shows the theme of the shop first, then own ones, those of plugins and the included ones', () => {
    const themes = [theme(1, { bundled: true }), theme(2, { plugin: 'P' }), theme(3, { bundled: true }), theme(4), theme(5, { name: 'A' })];

    expect(visibleThemes(themes, shop, '', 'de').map((item) => item.id)).toEqual([3, 5, 4, 2, 1]);
    expect(visibleThemes(themes, null, 'theme 4', 'de').map((item) => item.id)).toEqual([4]);
    expect(visibleThemes(themes, null, '4 other', 'de')).toEqual([]);
  });

  it('suggests a technical name the API accepts', () => {
    expect(suggestKey('Mein schönes Theme 2')).toBe('MeinSchoenesTheme2');
    expect(suggestKey('24 Größen à la carte')).toBe('GroessenALaCarte');
    expect(suggestKey('***')).toBe('');
    for (const name of ['Étoile', 'x-y_z', 'Straße 7']) {
      expect(suggestKey(name)).toMatch(KEY);
    }
  });

  it('sends only changed values, null brings back the default', () => {
    expect(changedValues({ a: '#FFF', b: null, c: false }, { a: '#FFF', b: null, c: true })).toEqual({ c: true });
    expect(changedValues({ a: '#FFF' }, { a: null })).toEqual({ a: null });
    expect(changedValues({ a: null }, { a: '' })).toEqual({ a: '' });
  });

  it('shows the default of a field', () => {
    expect(shownValue(field('a', { default: '#111' }), { a: null })).toBe('#111');
    expect(shownValue(field('a', { type: 'checkbox', default: true }), { a: false })).toBe(false);
    expect(defaultText(field('a', { type: 'checkbox', default: false }), 'on', 'off')).toBe('off');
    expect(defaultText(field('a', { type: 'length', unit: 'px', default: 14 }), '', '')).toBe('14px');
    expect(defaultText(field('a', { type: 'length', unit: 'px', default: '1.5em' }), '', '')).toBe('1.5em');
    expect(defaultText(field('a', { type: 'select', default: 1, options: [{ value: 1, text: 'One' }] }), '', '')).toBe('One');
    expect(defaultText(field('a', { default: '' }), '', '')).toBeNull();
    expect(defaultText(field('a', { type: 'text', default: 'x'.repeat(80) }), '', '')).toHaveLength(58);
  });

  it('gives both colours of a pair the hint', () => {
    const pair = { foreground: '@text', background: '@body', foregroundColor: '#777777', backgroundColor: '#888888', ratio: 1.2, minimum: 4.5 };
    const fixed = { ...pair, background: '#FFFFFF', backgroundColor: '#FFFFFF' };

    expect(contrastsOf('text', [pair, fixed]).map((entry) => entry.other)).toEqual(['@body', '#FFFFFF']);
    expect(contrastsOf('body', [pair, fixed]).map((entry) => entry.other)).toEqual(['@text']);
    expect(contrastsOf('link', [pair, fixed])).toEqual([]);
    expect(colorLabel('@body', [field('body', { label: 'Background' })])).toBe('Background');
    expect(colorLabel('#FFFFFF', [])).toBe('#FFFFFF');
  });

  it('counts what a preset changes', () => {
    const fields = [field('a', { default: '#111' }), field('b', { default: 14 }), field('c')];
    const set = { theme: 'T', name: 'Blue', description: '', values: { a: '#222', b: '14', unknown: 'x' }, colors: [] };

    expect(setChanges(set, fields, { a: null, b: null }).map((item) => item.name)).toEqual(['a']);
    expect(setChanges(set, fields, { a: '#222' })).toEqual([]);
  });

  it('gives settings a name instead of their LESS variable', () => {
    const tabs: ThemeTab[] = [{ name: 'one', title: null, groups: [{ name: 'g', title: null, section: null, fields: [field('body-bg', { label: '@body-bg' }), field('own', { label: 'Own', support: 'Text' }), field('x', { label: '@x' })] }] }];

    const [first, second, third] = namedTabs(tabs, (section, name) => (section === 'fieldName' && name === 'body-bg' ? 'Background' : null))[0]!.groups[0]!.fields;

    expect([first?.label, first?.support]).toEqual(['Background', '@body-bg']);
    expect([second?.label, second?.support]).toEqual(['Own', 'Text']);
    expect([third?.label, third?.support]).toEqual(['@x', null]);
  });

  it('finds the tab of a wrong field', () => {
    const tabs: ThemeTab[] = [
      { name: 'one', title: null, groups: [{ name: 'g', title: null, section: null, fields: [field('a')] }] },
      { name: 'two', title: null, groups: [{ name: 'h', title: null, section: null, fields: [field('b')] }] },
    ];

    expect(tabOf('b', tabs)).toBe('two');
    expect(tabOf('x', tabs)).toBeNull();
  });

  it('names the reason of the server', () => {
    const base = { type: '', title: '', status: 422 };

    expect(themeProblem({ ...base, code: 'compile_failed', reason: 'variable @x is undefined' } as never)).toEqual(['themes.problem.compile_failed', { reason: 'variable @x is undefined', parent: '–', names: '' }]);
    expect(themeProblem({ ...base, code: 'in_use', usedBy: [{ shopName: 'Shop' }], childNames: ['Child'] } as never)?.[1].names).toBe('Shop, Child');
    expect(themeProblem({ ...base, code: 'archive_invalid', archive: { reason: 'link', entry: 'A/b' } })).toEqual(['archive.link', { entry: 'A/b' }]);
    expect(themeProblem({ ...base, code: 'other' })).toBeNull();
    expect(themeProblem(base)).toBeNull();
  });

  it('remembers previews and survives a broken storage', () => {
    const data = new Map<string, string>();
    const storage = { getItem: (key: string) => data.get(key) ?? null, setItem: (key: string, value: string) => { data.set(key, value); } };
    writePreviews(storage, { 1: 24 });

    expect(readPreviews(storage)).toEqual({ 1: 24 });
    expect(readPreviews({ getItem: () => 'x' })).toEqual({});
    expect(readPreviews(undefined)).toEqual({});
    expect(() => writePreviews({ setItem: () => { throw new Error('full'); } }, {})).not.toThrow();
  });

  it('has texts vue-i18n can read', () => {
    const errors: unknown[] = [];
    const { global } = createI18n({ legacy: false, locale: 'de', messages: texts as never });
    // without the type of all keys
    const i18n = global as unknown as { locale: { value: string }; t: (key: string, values?: object) => string };
    const walk = (value: unknown, path: string): void => {
      if (typeof value === 'string') {
        try {
          for (const locale of ['de', 'en']) {
            i18n.locale.value = locale;
            expect(i18n.t(path, { n: 2 }), path).not.toBe(path);
          }
        } catch (error) {
          errors.push(`${path}: ${String(error)}`);
        }
      } else {
        Object.entries(value as object).forEach(([key, child]) => walk(child, path === '' ? key : `${path}.${key}`));
      }
    };
    walk(texts.de, '');

    expect(errors).toEqual([]);
    expect(i18n.t('form.error.theme_style')).toContain('; { } `');
    expect(i18n.t('form.error.theme_color')).toContain('@brand-primary');
  });
});
