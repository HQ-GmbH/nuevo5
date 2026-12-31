// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { SettingsField } from '../src/api/types/settings';
import texts from '../src/features/settings/i18n';
import { confirmations, entryTarget, fallbackText, groupsWithOpenField, hiddenField, needsSeoRefresh, previewHtml, rgbColor, settingsRoute } from '../src/features/settings/settings';
import type { AdminModule } from '../src/modules';

function field(name: string, extra: Partial<SettingsField> = {}): SettingsField {
  return { name, type: 'text', label: name, help: null, required: false, scope: 'shop', default: '', value: '', fallback: '', inherited: true, readOnly: false, ...extra };
}

const modules: AdminModule[] = [{ routes: [] }, { routes: [], settingsPages: [{ form: 'Tax', route: 'taxes' }] }];

describe('targets of the settings', () => {
  it('opens the page a module has declared', () => {
    expect(settingsRoute('Tax', modules)).toBe('taxes');
    expect(entryTarget({ name: 'Tax', kind: 'area', plugin: null }, null, modules)).toEqual({ name: 'taxes' });
    expect(entryTarget({ name: 'Tax', kind: 'area', plugin: null }, 'rate', modules)).toEqual({ name: 'taxes', query: { field: 'rate' } });
  });

  it('opens the generic form or the configuration of a plugin otherwise', () => {
    expect(entryTarget({ name: 'Passwörter', kind: 'form', plugin: null }, null, modules)).toEqual({ name: 'settings-form', params: { name: 'Passwörter' } });
    expect(entryTarget({ name: 'Mail', kind: 'form', plugin: null }, 'mailer_host', modules)).toEqual({ name: 'settings-form', params: { name: 'Mail' }, query: { field: 'mailer_host' } });
    expect(entryTarget({ name: 'Example', kind: 'plugin', plugin: 'SwagExample' }, null, modules)).toEqual({ name: 'plugin-config', params: { name: 'SwagExample' } });
  });
});

describe('questions before saving', () => {
  const fields = [field('offline', { type: 'boolean', confirm: 'Closes the shop.', confirmValue: true, default: false }), field('key', { confirm: 'Breaks downloads.' })];

  it('asks only for the value with consequences', () => {
    expect(confirmations(fields, { offline: true })).toEqual(['offline: Closes the shop.']);
    expect(confirmations(fields, { offline: false })).toEqual([]);
    expect(confirmations(fields, { offline: null })).toEqual([]);
  });

  it('asks if the reset brings back an inherited value with consequences', () => {
    const inherited = [field('offline', { type: 'boolean', confirm: 'Closes the shop.', confirmValue: true, default: false, fallback: true })];
    expect(confirmations(inherited, { offline: null })).toEqual(['offline: Closes the shop.']);
  });

  it('asks for every change without a certain value', () => {
    expect(confirmations(fields, { key: 'x' })).toEqual(['key: Breaks downloads.']);
    expect(confirmations(fields, {})).toEqual([]);
  });

  it('knows when the SEO URLs are outdated', () => {
    const seo = [field('template', { followUp: 'seo' }), field('other')];
    expect(needsSeoRefresh(seo, { template: 'x' })).toBe(true);
    expect(needsSeoRefresh(seo, { other: 'x' })).toBe(false);
  });
});

describe('errors of the own SQL', () => {
  it('have the same texts in both languages', () => {
    expect(Object.keys(texts.en.settings.sqlError)).toEqual(Object.keys(texts.de.settings.sqlError));
    const named = (sqlError: Record<string, string>): string[] => Object.keys(sqlError).filter((code) => sqlError[code]?.includes('{term}'));
    expect(named(texts.en.settings.sqlError)).toEqual(named(texts.de.settings.sqlError));
    expect(named(texts.de.settings.sqlError)).toEqual(expect.arrayContaining(['unknown_column', 'condition_fails']));
    expect(Object.keys(texts.de.settings.sqlError)).toEqual(expect.arrayContaining(['not_allowed', 'syntax', 'unknown_column', 'condition_fails', 'timeout', 'other']));
  });
});

describe('display', () => {
  it('names the value that applies without an own one', () => {
    const words = { yes: 'Yes', no: 'No', empty: '(empty)' };
    expect(fallbackText(field('a', { fallback: 'Main shop' }), words)).toBe('Main shop');
    expect(fallbackText(field('a', { fallback: null }), words)).toBe('(empty)');
    expect(fallbackText(field('a', { type: 'boolean', fallback: false }), words)).toBe('No');
    expect(fallbackText(field('a', { type: 'select', options: [{ value: 'tls', label: 'TLS' }], fallback: 'tls' }), words)).toBe('TLS');
    expect(fallbackText(field('a', { type: 'password', fallback: null }), words)).toBeNull();
    expect(fallbackText(field('a', { type: 'entity', fallback: 5 }), words)).toBeNull();
    expect(fallbackText(field('a', { fallback: 'x'.repeat(200) }), words)).toHaveLength(121);
  });

  it('explains why a field that was searched is not shown', () => {
    const fields = [field('mailer', { label: 'Method' }), field('host', { label: 'Server', visibleWhen: [{ field: 'mailer', op: 'eq', value: 'smtp' }] })];
    expect(hiddenField(fields, { mailer: 'mail' }, 'host')).toEqual({ label: 'Server', sources: 'Method' });
    expect(hiddenField(fields, { mailer: 'smtp' }, 'host')).toBeNull();
    expect(hiddenField(fields, {}, 'unknown')).toBeNull();
    expect(hiddenField(fields, {}, null)).toBeNull();
  });

  it('opens the group of the field that was searched', () => {
    const groups = [{ name: 'a', label: 'A', help: null, collapsed: true }, { name: 'b', label: 'B', help: null, collapsed: true }];
    expect(groupsWithOpenField({ groups, fields: [field('x', { group: 'b' })] }, 'x').map((group) => group.collapsed)).toEqual([true, false]);
    expect(groupsWithOpenField({ groups, fields: [] }, null)).toBe(groups);
  });

  it('reads colours', () => {
    expect(rgbColor('51, 51,51')).toBe('rgb(51, 51, 51)');
    expect(rgbColor('300,0,0')).toBeNull();
    expect(rgbColor('red')).toBeNull();
    expect(rgbColor(null)).toBeNull();
  });

  it('replaces placeholders but no styles', () => {
    expect(previewHtml('<p>{config name=shopName} {$user.name}{* hidden *}</p>')).toBe('<p>[shopName] [user.name]</p>');
    expect(previewHtml('{if $a}<b>x</b>{/if}<style>a{color:red}</style>')).toBe('<b>x</b><style>a{color:red}</style>');
  });
});
