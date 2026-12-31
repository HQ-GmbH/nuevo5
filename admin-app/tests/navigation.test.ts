// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { MenuItem } from '../src/api/types/common';
import type { AdminModule } from '../src/modules';
import { absentPluginPages, activeEntry, allEntries, buildNavigation, classicPageRoute, entryRoute, listedSections, type MenuPages, type Navigation, type NavEntry } from '../src/navigation';

function item(id: number, label: string, controller: string | null, action: string | null, children: MenuItem[] = []): MenuItem {
  return { id, label, icon: null, controller, action, shortcut: null, target: 'legacy', hasLegacyHandler: false, children };
}

/** Menu of a standard installation (s_core_menu), shortened */
function menu(extra: MenuItem[] = []): MenuItem[] {
  return [
    item(1, 'Artikel', 'Article', null, [item(2, 'Anlegen', 'Article', 'Detail'), item(66, 'Übersicht', 'ArticleList', 'Index'), item(50, 'Bewertungen', 'Vote', 'Index')]),
    item(7, 'Inhalte', 'Content', null, [item(127, 'Import/Export', 'PluginManager', 'ImportExport')]),
    item(20, 'Kunden', 'Customer', null, [
      item(21, 'Kundenliste', 'Customer', 'Index'),
      item(22, 'Bestellungen', 'Order', 'Index', [item(300, 'Lieferscheine', 'AcmeShipping', 'Index')]),
    ]),
    item(23, 'Einstellungen', 'ConfigurationMenu', null, [
      item(110, 'Grundeinstellungen', 'Config', 'Index'),
      item(120, 'Plugin Manager', 'PluginManager', 'Index'),
      item(301, 'Acme', 'AcmeSettings', 'Index'),
      item(29, 'Caches / Performance', 'Performance', null, [item(151, 'Caches', 'Performance', 'Config')]),
    ]),
    item(30, 'Marketing', 'Marketing', null, [item(69, 'Auswertungen', 'AnalysisMenu', null, [item(59, 'Abbruch-Analyse', 'CanceledOrder', 'Index'), item(302, 'Acme-Bericht', 'AcmeReport', 'Index')])]),
    ...extra,
    item(40, '', null, null, [item(114, 'Hilfe', 'HelpMenu', null, [{ ...item(41, 'Onlinehilfe', 'Onlinehelp', null), hasLegacyHandler: true }, item(303, 'Acme-Hilfe', 'AcmeHelp', 'Index')])]),
  ];
}

const pages: MenuPages = {
  classicPages: [
    { controller: 'Article', action: 'Detail', route: 'article-new' },
    { controller: 'ArticleList', action: 'Index', route: 'articles' },
    { controller: 'Customer', action: 'Index', route: 'customers' },
    { controller: 'Order', action: 'Index', route: 'orders' },
    { controller: 'Config', action: 'Index', route: 'settings' },
    // not one of the core any more: how a preview behaves
    { controller: 'PluginManager', action: 'Index', route: 'plugins', preview: true },
    { controller: 'AcmeSearch', route: 'acme-search' },
    { controller: 'Vote', action: 'Index', route: 'reviews' },
  ],
  navPages: [
    { route: 'orders', area: 'orders', order: 10 },
    { route: 'order-batch-runs', area: 'orders', order: 20, rights: [['order', 'read']] },
    { route: 'articles', area: 'articles', order: 10 },
    { route: 'article-new', area: 'articles', order: 20 },
    { route: 'reviews', area: 'articles', order: 70 },
    { route: 'customers', area: 'customers', order: 10 },
    { route: 'plugins', area: 'settings', group: 'plugins', order: 10 },
    { route: 'plugin-migration', area: 'settings', group: 'plugins', order: 30, adminOnly: true },
    { route: 'roles', area: 'settings', group: 'access', order: 20, rights: [['usermanager', 'read']], listed: false },
    { route: 'settings', area: 'settings', order: 0 },
    { route: 'acme-search', area: 'settings', group: 'plugins', order: 40 },
  ],
};

const translate = (key: string, values?: Record<string, unknown>): string => (key === 'nav.pages.orders.label' ? 'Alle Bestellungen' : values?.label !== undefined ? `${String(values.label)}+` : key);
const build = (items: MenuItem[], admin = true, rights: string[] | null = null): Navigation => buildNavigation(items, translate, {
  admin,
  canAny: (wanted) => rights === null || wanted.some((right) => rights.includes(right.join('.'))),
}, pages);

function keys(navigation: Navigation): Record<string, string[]> {
  return Object.fromEntries(navigation.areas.map((area) => [area.id, allEntries([area]).map((entry) => entry.key)]));
}

describe('main menu', () => {
  it('leads the entries of content types to the page of their type', () => {
    const items = [item(7, 'Inhalte', 'Content', null, [{ ...item(300, 'FAQ', 'CustomFaq', 'Index'), contentType: 'faq' }])];
    const role = { admin: false, canAny: () => false };
    const navigation = buildNavigation(items, translate, role);
    expect(navigation.areas.map((area) => area.id)).toEqual(['content']);
    const entries = allEntries(navigation.areas);
    expect(entries).toMatchObject([{ key: 'menu-300', label: 'FAQ', route: 'content-entries', params: { name: 'faq' }, path: '/content-entries/faq', aliases: ['Inhalte › FAQ'] }]);
    expect(entryRoute(entries[0]!)).toEqual({ name: 'content-entries', params: { name: 'faq' } });
    // without the page they keep opening the classic module
    expect(allEntries(buildNavigation(items, translate, role, pages).areas)).toMatchObject([{ route: null, menuId: 300 }]);
  });

  it('marks only the content type that is open', () => {
    const type = (id: number, name: string): MenuItem => ({ ...item(id, name, `Custom${name}`, 'Index'), contentType: name });
    const { areas } = buildNavigation([item(7, 'Inhalte', 'Content', null, [type(300, 'faq'), type(301, 'faq2')])], translate, { admin: false, canAny: () => false });
    const active = (name: string, path: string): string | undefined => activeEntry(areas, { name, path, menuId: null, module: 'content-entries' })?.entry.key;
    expect(active('content-entries', '/content-entries/faq2')).toBe('menu-301');
    expect(active('content-entry', '/content-entries/faq/5')).toBe('menu-300');
    expect(active('content-entries', '/content-entries/gone')).toBeUndefined();
  });

  it('opens the shopping worlds of the new backend, with the classic module behind them', () => {
    const items = [item(4, 'Marketing', 'Marketing', null, [item(27, 'Einkaufswelten', 'Emotion', 'Index')])];
    const role = { admin: false, canAny: () => false };
    const { areas } = buildNavigation(items, translate, role);
    expect(areas.map((area) => area.id)).toEqual(['marketing']);
    expect(allEntries(areas)).toMatchObject([{ key: 'emotions', route: 'emotions' }]);
    expect(allEntries(buildNavigation([], translate, role).areas).some((entry) => entry.route === 'emotions'), 'without the right').toBe(false);
  });

  it('leads classic entries with a new page to that page, by controller and action', () => {
    expect(classicPageRoute(item(9, 'x', 'Article', 'detail'), pages.classicPages)).toBe('article-new');
    expect(classicPageRoute(item(9, 'x', 'AcmeSearch', null), pages.classicPages)).toBe('acme-search');
    expect(classicPageRoute(item(9, 'x', 'constructor', 'Index'), pages.classicPages)).toBeNull();
    expect(classicPageRoute(item(120, 'x', 'PluginManager', 'Index'), pages.classicPages), 'a preview does not replace the module').toBeNull();
  });

  it('leads to the new pages of the settings, plugins, properties, free text fields and content types without a classic entry beside them', () => {
    const replaced = { Config: 'settings', PluginManager: 'plugins', Property: 'property-sets', Attributes: 'free-text-tables', ContentTypeManager: 'content-types' };
    for (const [controller, route] of Object.entries(replaced)) {
      expect(classicPageRoute(item(9, 'x', controller, 'Index')), controller).toBe(route);
    }
    const items = [item(23, 'Einstellungen', 'ConfigurationMenu', null, Object.keys(replaced).map((controller, index) => item(100 + index, controller, controller, 'Index')))];
    const entries = allEntries(buildNavigation(items, translate, { admin: false, canAny: () => false }).areas);
    expect(entries.filter((entry) => entry.menuId !== null).map((entry) => entry.route).sort()).toEqual(Object.values(replaced).sort());
  });

  it('puts every entry into its area; plugins follow the entry they hang below', () => {
    const navigation = build(menu());
    expect(keys(navigation)).toEqual({
      orders: ['orders', 'order-batch-runs', 'menu-300'],
      articles: ['articles', 'article-new', 'reviews'],
      customers: ['customers'],
      content: ['menu-127'],
      reports: ['menu-59', 'menu-302'],
      settings: ['settings', 'roles', 'plugins', 'menu-120', 'plugin-migration', 'menu-301'],
    });
    expect(navigation.help.map((entry) => entry.key)).toEqual(['menu-303']);
  });

  it('uses the texts of the module and keeps the classic names for the search', () => {
    const orders = allEntries(build(menu()).areas).find((entry) => entry.key === 'orders');
    expect(orders).toMatchObject({ label: 'Alle Bestellungen', aliases: ['Kunden › Bestellungen'], menuId: 22, route: 'orders' });
    expect(allEntries(build(menu()).areas).find((entry) => entry.key === 'menu-120')?.label).toBe('Plugin Manager+');
  });

  it('shows only what the role may see', () => {
    const limited = [item(20, 'Kunden', 'Customer', null, [item(22, 'Bestellungen', 'Order', 'Index')])];
    expect(keys(build(limited, false, []))).toEqual({ orders: ['orders'] });
    expect(keys(build(limited, false, ['usermanager.read']))).toEqual({ orders: ['orders'], settings: ['settings', 'roles'] });
    expect(keys(build(menu(), false)).settings).not.toContain('plugin-migration');
    expect(keys(build([], false, []))).toEqual({});
  });

  it('lists missing pictures below the articles for roles that may read articles', () => {
    const listed = (rights: string[]): string[] => buildNavigation([], translate, { admin: false, canAny: (wanted) => wanted.some((right) => rights.includes(right.join('.'))) }).areas
      .filter((area) => area.id === 'articles').flatMap(listedSections).flatMap((section) => section.entries.map((entry) => entry.key));
    expect(listed(['article.read'])).toContain('missing-images');
    expect(listed(['articlelist.read', 'order.read'])).not.toContain('missing-images');
  });

  it('lists hidden pages only on the page of all settings', () => {
    const settings = build(menu()).areas.find((area) => area.id === 'settings');
    expect(settings && listedSections(settings).flatMap((section) => section.entries.map((entry) => entry.key))).not.toContain('roles');
  });

  it('shows one or two plugins with a main entry on their own, more of them together', () => {
    const plugin = (id: number): MenuItem => item(id, `Plugin ${id}`, null, null, [item(id + 1, 'Seite', `Acme${id}`, 'Index')]);
    expect(keys(build(menu([plugin(500), plugin(510)])))).toMatchObject({ 'plugin-500': ['menu-501'], 'plugin-510': ['menu-511'] });
    const many = build(menu([plugin(500), plugin(510), plugin(520)]));
    expect(many.areas.map((area) => area.id)).toEqual(['orders', 'articles', 'customers', 'content', 'reports', 'settings', 'more']);
    expect(many.areas.at(-1)?.sections.map((section) => section.label)).toEqual(['Plugin 500+', 'Plugin 510+', 'Plugin 520+']);
    expect(keys(build(menu([item(600, 'Leer', null, null)])))).not.toHaveProperty('plugin-600');
  });

  it('opens a page of the new backend or the classic module', () => {
    const entry = (values: Partial<NavEntry>): string => JSON.stringify(entryRoute({ route: null, menuId: 5, ...values }));
    expect(entry({})).toBe('{"name":"legacy","params":{"id":"5"}}');
    expect(entry({ route: 'orders' })).toBe('{"name":"orders"}');
  });
});

describe('entry of the current page', () => {
  const component = (): never => { throw new Error('not opened'); };
  const modules: Array<AdminModule & { name: string }> = [
    { name: 'orders', routes: [{ path: '/orders', name: 'orders', component }, { path: '/orders/:id(\\d+)', name: 'order', component }] },
    { name: 'articles', routes: [{ path: '/articles', name: 'articles', component }, { path: '/articles/new', name: 'article-new', component }, { path: '/other/:id', name: 'other', component }] },
  ];
  const active = (route: { name: string; path: string; menuId?: number; module?: string }): string | undefined => activeEntry(build(menu()).areas, { menuId: null, ...route }, modules)?.entry.key;

  it('is the page, else the page above it, else the first one of the module', () => {
    expect(active({ name: 'article-new', path: '/articles/new' })).toBe('article-new');
    expect(active({ name: 'order', path: '/orders/5' })).toBe('orders');
    expect(active({ name: 'other', path: '/other/5', module: 'articles' })).toBe('articles');
    expect(active({ name: 'home', path: '/' })).toBeUndefined();
  });

  it('is the entry of the classic module inside the frame', () => {
    expect(active({ name: 'legacy', path: '/legacy/59', menuId: 59 })).toBe('menu-59');
    expect(active({ name: 'legacy', path: '/legacy/120', menuId: 120 })).toBe('menu-120');
  });
});

describe('pages for a plugin', () => {
  it('are absent while the menu has no entry of the plugin, so the tabs of their records are left out', () => {
    expect(absentPluginPages(menu(), pages.classicPages)).toEqual(['acme-search']);
    expect(absentPluginPages(menu([item(400, 'Suche', 'AcmeSearch', 'Index')]), pages.classicPages)).toEqual([]);
    expect(absentPluginPages(menu())).toEqual(['hq-enterprise-search']);
  });
});
