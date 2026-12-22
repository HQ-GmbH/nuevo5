// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { SettingsField } from '../src/api/types/settings';
import { confirmations, entryTarget, groupsWithOpenField, needsSeoRefresh, previewHtml, rgbColor, settingsRoute } from '../src/features/settings/settings';
import type { AdminModule } from '../src/modules';

function field(name: string, extra: Partial<SettingsField> = {}): SettingsField {
  return { name, type: 'text', label: name, help: null, required: false, scope: 'shop', default: '', value: '', inherited: true, readOnly: false, ...extra };
}

const modules: AdminModule[] = [{ routes: [] }, { routes: [], settingsPages: [{ form: 'Tax', route: 'taxes' }] }];

describe('targets of the settings', () => {
  it('opens the page a module has declared', () => {
    expect(settingsRoute('Tax', modules)).toBe('taxes');
    expect(entryTarget({ name: 'Tax', kind: 'area', plugin: null }, null, modules)).toEqual({ name: 'taxes' });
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

describe('display', () => {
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
