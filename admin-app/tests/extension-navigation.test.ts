// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages of plugins in the main menu: place, rule for one, two and more plugins, rights and the marking.
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { MenuPlace, PageDefinition } from '../../plugin-sdk/admin/index';
import type { MenuItem } from '../src/api/types/common';
import { areaIcon } from '../src/components/shell/areaIcons';
import { clearRegistry, commit, emptyRegistration, extensionPages } from '../src/extensions/registry';
import { extensions, resetExtensions } from '../src/extensions/state';
import { page } from '../src/extensions/validate';
import { activeEntry, allEntries, buildNavigation, classicPageRoute, listedSections, type MenuPages, type Navigation } from '../src/navigation';
import { missingRight, pageRights } from '../src/pageAccess';

const component = (): Promise<never> => new Promise(() => undefined);
const translate = (key: string, values?: Record<string, unknown>): string => (key === 'nav.pluginGroup' ? `${String(values?.label)} (Plugin)` : key.replace(/^plugin\.[a-z-]+\./, 'T:'));

function add(plugin: string, menu: MenuPlace | undefined, values: Partial<PageDefinition> = {}): void {
  const registration = emptyRegistration();
  const owner = { plugin, label: `${plugin} Label`, prefix: plugin.replace(/(?<=[a-z])(?=[A-Z])/g, '-').toLowerCase() };
  registration.pages.push(page({ name: 'tables', path: '', title: 'title', component, ...(menu ? { menu } : {}), ...values }, owner, registration));
  commit(registration);
}

function classic(id: number, label: string, plugin: string | null, controller = `C${id}`, children: MenuItem[] = []): MenuItem {
  return { id, label, icon: null, controller, action: 'Index', shortcut: null, target: 'legacy', hasLegacyHandler: false, plugin, children };
}

function build(menu: MenuItem[] = [], rights: string[] = [], navPages: MenuPages['navPages'] = [{ route: 'articles', area: 'articles', order: 10, rights: [['article', 'read']] }]): Navigation {
  return buildNavigation(menu, translate, { admin: false, canAny: (wanted) => wanted.some((right) => ['article.read', ...rights].includes(right.join('.'))) }, { classicPages: [], navPages, extensionPages: extensionPages() });
}

const own = (order = 100): MenuPlace => ({ area: 'own', label: 'title', order });

beforeEach(resetExtensions);
afterEach(clearRegistry);

describe('pages of plugins in the menu', () => {
  it('stand behind those of the core, in the settings below "plugins"', () => {
    add('AcmeB', { area: 'articles', label: 'b', order: 200, hint: 'hint' });
    add('AcmeA', { area: 'articles', label: 'a', order: 5 });
    add('AcmeC', { area: 'settings', label: 'c' });
    const { areas } = build();
    expect(areas.map((area) => [area.id, ...allEntries([area]).map((entry) => entry.key)])).toEqual([['articles', 'articles', 'ext.acme-a.tables', 'ext.acme-b.tables'], ['settings', 'ext.acme-c.tables']]);
    expect(allEntries(areas)[2]).toMatchObject({ label: 'T:b', hint: 'T:hint', route: 'ext.acme-b.tables', listed: true });
    expect(areas[1]?.sections[0]?.key).toBe('plugins');
  });

  it.each([
    ['one plugin with two pages', () => { add('AcmeA', own()); add('AcmeA', own(), { name: 'second', path: 'second' }); }, [], ['plugin-AcmeA']],
    ['two of the new kind', () => { add('AcmeA', own()); add('AcmeB', own()); }, [], ['plugin-AcmeA', 'plugin-AcmeB']],
    ['one of each kind', () => add('AcmeA', own()), [classic(5, 'Classic', 'AcmeB')], ['plugin-AcmeB', 'plugin-AcmeA']],
    ['one plugin with both kinds and another one', () => add('AcmeA', own()), [classic(5, 'A old', 'AcmeA'), classic(6, 'Other', 'AcmeB')], ['plugin-AcmeA', 'plugin-AcmeB']],
    ['two classic entries of one plugin and another one', () => undefined, [classic(5, 'A', 'AcmeA'), classic(6, 'A2', 'AcmeA'), classic(7, 'B', 'AcmeB')], ['plugin-AcmeA', 'plugin-AcmeB']],
    ['three of both kinds', () => { add('AcmeA', own()); add('AcmeB', own()); }, [classic(5, 'Classic', 'AcmeC')], ['more']],
    ['three classic ones of an older server', () => undefined, [classic(5, 'A', null), classic(6, 'B', null), classic(7, 'C', null)], ['more']],
  ])('counts plugins, not entries: %s', (_what, prepare, menu, expected) => {
    prepare();
    expect(build(menu).areas.map((area) => area.id).filter((id) => id !== 'articles')).toEqual(expected);
  });

  it('has the name of the plugin on its own main entry, and one heading for each plugin below "more"', () => {
    add('AcmeA', own());
    const single = build([classic(5, 'A old', 'AcmeA')]).areas.at(-1)!;
    expect([single.label, listedSections(single).flatMap((section) => section.entries.map((entry) => entry.label))]).toEqual(['AcmeA Label', ['T:title', 'A old']]);
    add('AcmeB', own());
    const more = build([classic(5, 'A old', 'AcmeA'), classic(6, 'C', 'AcmeC')]).areas.at(-1)!;
    expect(more.sections.map((section) => [section.label, section.entries.length])).toEqual([['AcmeA Label (Plugin)', 2], ['C (Plugin)', 1], ['AcmeB Label (Plugin)', 1]]);
  });

  it('are left out without the right, and explain it when opened', () => {
    add('AcmeA', { area: 'articles', label: 'a' }, { rights: [['acme', 'read'], ['acme', 'update']] });
    const role = { admin: false, canAny: (): boolean => false };
    expect(allEntries(build().areas).map((entry) => entry.key)).toEqual(['articles']);
    expect(allEntries(build([], ['acme.read']).areas)).toHaveLength(2);
    expect([missingRight('ext.acme-a.tables', role), pageRights('ext.acme-a.tables'), missingRight('ext.acme-a.tables', { admin: false, canAny: () => true })]).toEqual(['acme / read, acme / update', 'acme / read, acme / update', null]);
  });

  it('take the place of the classic entry of their own plugin only', () => {
    add('AcmeA', undefined, { replaces: { controller: 'Acme' } });
    const article = (plugin: string | null): MenuItem => ({ ...classic(1, 'Artikel', null, 'Article', [classic(5, 'Größen', plugin, 'Acme')]), action: null });
    const entries = allEntries(build([article('AcmeA')]).areas);
    expect(entries.at(-1)).toMatchObject({ key: 'ext.acme-a.tables', label: 'Größen', route: 'ext.acme-a.tables', menuId: 5, aliases: ['Artikel › Größen'] });
    expect(allEntries(build([article('AcmeB')]).areas).at(-1)).toMatchObject({ key: 'menu-5', route: null });
    expect(classicPageRoute(classic(5, 'x', 'AcmeA', 'Acme'), [])).toBe('ext.acme-a.tables');
  });

  it('leave the classic entry to roles that may not open them', () => {
    add('AcmeA', own(), { replaces: { controller: 'Acme', action: 'index' }, rights: [['acme', 'read']] });
    const item = classic(5, 'Größen', 'AcmeA', 'Acme');
    expect(allEntries(build([item]).areas).at(-1)).toMatchObject({ key: 'menu-5' });
    expect(allEntries(build([item], ['acme.read']).areas).at(-1)).toMatchObject({ key: 'ext.acme-a.tables', aliases: ['Größen'] });
    expect(classicPageRoute(item, [])).toBeNull();
    extensions.canAny = () => true;
    expect(classicPageRoute(item, [])).toBe('ext.acme-a.tables');
  });

  it('are marked in the menu, also for records and pages without an entry', () => {
    add('AcmeA', { area: 'articles', label: 'a' }, { name: 'list', path: 'list' });
    add('AcmeA', undefined, { name: 'item', path: 'list/:id(\\d+)' });
    add('AcmeA', undefined, { name: 'other', path: 'other' });
    const { areas } = build();
    const active = (name: string, path: string): string | undefined => activeEntry(areas, { name, path, menuId: null })?.entry.key;
    expect([active('ext.acme-a.list', '/ext/acme-a/list'), active('ext.acme-a.item', '/ext/acme-a/list/5'), active('ext.acme-a.other', '/ext/acme-a/other')]).toEqual(Array(3).fill('ext.acme-a.list'));
  });

  it('bring the icon of the main entry', () => {
    add('AcmeA', { ...own(), icon: 'M4 4h16' });
    expect([areaIcon('plugin-AcmeA'), areaIcon('plugin-AcmeB')]).toEqual(['M4 4h16', areaIcon('plugin-5')]);
  });
});
