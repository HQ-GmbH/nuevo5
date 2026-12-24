// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Frame of the backend: theme, shortcuts, search, open records, rights of a page, links of the header.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi, afterEach } from 'vitest';
import { effectScope, nextTick, reactive, ref } from 'vue';
import type { Shop } from '../src/api/types/common';
import type { SettingsTree } from '../src/api/types/settings';
import { groupOfForm, overviewGroups } from '../src/features/settings/overview';
import { creatableRecords, shopLinks } from '../src/components/shell/shellActions';
import { favoriteLinks, savedViewLinks } from '../src/components/shell/shellNavigation';
import { initials } from '../src/components/shell/initials';
import { useRecordTabs } from '../src/composables/useRecordTabs';
import { missingRecord } from '../src/missingRecord';
import { buildNavigation, type NavArea, type NavEntry } from '../src/navigation';
import { missingRight, pageRights } from '../src/pageAccess';
import { navigationItems, searchItems } from '../src/shellSearch';
import { entryByLetter, isSearchShortcut, shortcutLetter } from '../src/shortcuts';
import { isRecordPage, MAX_TABS, parseTabs, useOpenTabsStore } from '../src/stores/openTabs';
import { applyTheme, storedTheme, THEMES, themeName, toThemeChoice } from '../src/theme';

const entry = (key: string, values: Partial<NavEntry> = {}): NavEntry => ({ key, label: key, hint: null, was: null, aliases: [], route: key, menuId: null, shortcut: null, listed: true, overview: null, ...values });
const area = (id: NavArea['id'], entries: NavEntry[]): NavArea => ({ id, label: id, title: id, sections: [{ key: 'main', label: null, entries }] });

function storage(): Storage {
  const values = new Map<string, string>();
  return {
    get length() { return values.size; }, key: (index) => [...values.keys()][index] ?? null, clear: () => values.clear(),
    getItem: (key) => values.get(key) ?? null, setItem: (key, value) => void values.set(key, value), removeItem: (key) => void values.delete(key),
  };
}

function luminance(hex: string): number {
  const [r = 0, g = 0, b = 0] = [1, 3, 5].map((start) => parseInt(hex.slice(start, start + 2), 16) / 255).map((value) => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(first: string, second: string): number {
  const [light = 0, dark = 0] = [luminance(first), luminance(second)].sort((a, b) => b - a);
  return (light + 0.05) / (dark + 0.05);
}

afterEach(() => vi.unstubAllGlobals());

describe('theme', () => {
  it.each(['light', 'dark'] as const)('has enough contrast for text (%s, WCAG 1.4.3)', (name) => {
    const colors = THEMES[name].colors as Record<string, string>;
    const pairs = [
      ...['primary', 'secondary', 'info', 'error', 'success', 'warning', 'muted', 'on-surface'].flatMap((color) => ['surface', 'surface-light'].map((ground) => [color, ground])),
      ...['primary', 'error', 'success', 'warning', 'selection', 'bar', 'surface-variant'].map((ground) => [`on-${ground}`, ground]),
    ];
    for (const [text = '', ground = ''] of pairs) {
      expect(contrast(colors[text] ?? '', colors[ground] ?? ''), `${text} on ${ground}`).toBeGreaterThanOrEqual(4.5);
    }
  });

  it.each(['light', 'dark'] as const)('has enough contrast for text on its own tint, as in chips and messages (%s)', (name) => {
    const colors = THEMES[name].colors as Record<string, string>;
    const tint = (color: string, ground: string): string => `#${[1, 3, 5].map((start) => Math.round(parseInt(color.slice(start, start + 2), 16) * 0.12 + parseInt(ground.slice(start, start + 2), 16) * 0.88).toString(16).padStart(2, '0')).join('')}`;
    for (const color of ['primary', 'info', 'error', 'success', 'warning']) {
      expect(contrast(colors[color] ?? '', tint(colors[color] ?? '', colors.surface ?? '')), color).toBeGreaterThanOrEqual(4.5);
    }
  });

  it.each(['light', 'dark'] as const)('shows the focus frame on every ground of the page (%s, WCAG 1.4.11)', (name) => {
    const colors = THEMES[name].colors as Record<string, string>;
    for (const ground of ['surface', 'surface-light', 'selection']) {
      expect(contrast(colors.focus ?? '', colors[ground] ?? ''), ground).toBeGreaterThanOrEqual(3);
    }
  });

  it('follows the system unless light or dark is chosen, and is known before the sign-in', () => {
    expect([themeName('system', true), themeName('system', false), themeName('light', true), themeName('dark', false)]).toEqual(['dark', 'light', 'light', 'dark']);
    expect(toThemeChoice('blue')).toBe('system');
    vi.stubGlobal('localStorage', storage());
    vi.stubGlobal('document', { documentElement: { style: {} } });
    const change = vi.fn();
    applyTheme('dark', change);
    expect(change).toHaveBeenCalledWith('dark');
    expect(storedTheme()).toBe('dark');
    expect(document.documentElement.style.colorScheme).toBe('dark');
    vi.stubGlobal('localStorage', undefined);
    expect(storedTheme()).toBe('system');
  });
});

describe('shortcuts', () => {
  it('reads those of the classic menu', () => {
    expect([shortcutLetter('STRG + ALT + N'), shortcutLetter('Ctrl+Alt+b'), shortcutLetter('F1'), shortcutLetter(null)]).toEqual(['n', 'b', null, null]);
    expect(entryByLetter([entry('a'), entry('b', { shortcut: 'STRG + ALT + O' })], 'o')?.key).toBe('b');
  });

  it('opens the search with Ctrl+K or Cmd+K', () => {
    const key = (values: Partial<KeyboardEvent>): boolean => isSearchShortcut({ altKey: false, code: 'KeyK', ctrlKey: false, getModifierState: () => false, key: 'k', metaKey: false, repeat: false, shiftKey: false, ...values });
    expect([key({ ctrlKey: true }), key({ metaKey: true }), key({}), key({ ctrlKey: true, shiftKey: true }), key({ ctrlKey: true, key: 'l' })]).toEqual([true, true, false, false, false]);
  });
});

describe('search for pages', () => {
  const items = navigationItems([area('settings', [
    entry('taxes', { label: 'Steuern', was: 'Grundeinstellungen', hint: 'Sätze und Regeln' }),
    entry('orders', { label: 'Alle Bestellungen', aliases: ['Kunden › Bestellungen'] }),
    entry('overview', { label: 'Übersicht' }),
  ])], { page: 'Seite' });
  const found = (text: string): string[] => searchItems(items, text).map((item) => item.label);

  it('finds names, explanations and the names of the classic backend, best first', () => {
    expect(found('best')).toEqual(['Alle Bestellungen']);
    expect(found('regeln steuer')).toEqual(['Steuern']);
    expect(found('grundeinstellungen')).toEqual(['Steuern']);
    expect(found('ubersicht')).toEqual(['Übersicht']);
    expect(found(' ')).toEqual([]);
    expect(found('nichts davon')).toEqual([]);
  });
});

describe('open records', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.stubGlobal('sessionStorage', storage());
  });

  it('keeps them per user and removes them when signing out', () => {
    const store = useOpenTabsStore();
    store.start(1);
    store.open('/orders/5', 'Bestellung 5');
    store.open('/customers/new', 'Neuer Kunde');
    store.replace('/customers/new', '/customers/7');
    expect(sessionStorage.getItem('nuevo5.tabs.1')).toBe('[{"path":"/orders/5","title":"Bestellung 5"},{"path":"/customers/7","title":"Neuer Kunde"}]');
    expect(store.close('/customers/7')).toBe('/orders/5');
    store.start(2);
    expect(store.tabs).toEqual([]);
    expect(sessionStorage.getItem('nuevo5.tabs.1')).toBeNull();
    store.open('/orders/6', 'x');
    store.end();
    expect(sessionStorage.length).toBe(0);
  });

  it('does not bring back empty pages for new records', () => {
    sessionStorage.setItem('nuevo5.tabs.1', '[{"path":"/banners/new","title":"Neues Banner"},{"path":"/orders/5","title":"Bestellung 5"}]');
    const store = useOpenTabsStore();
    store.start(1);
    expect(store.tabs).toEqual([{ path: '/orders/5', title: 'Bestellung 5' }]);
  });

  it('drops the oldest one and anything foreign in the storage', () => {
    const store = useOpenTabsStore();
    store.start(1);
    for (let id = 0; id <= MAX_TABS; id += 1) {
      store.open(`/orders/${id}`, `${id}`);
    }
    expect([store.tabs.length, store.tabs[0]?.path]).toEqual([MAX_TABS, '/orders/1']);
    expect(parseTabs('[{"path":"//example.com","title":"x"},{"path":"javascript:alert(1)","title":"x"},{"path":"/orders/5"},5]')).toEqual([]);
    expect([parseTabs('{'), parseTabs(null)]).toEqual([[], []]);
  });

  it('adds the page on screen, also after a record of the same name', async () => {
    vi.stubGlobal('window', { history: { state: null } });
    const store = useOpenTabsStore();
    store.start(1);
    const route = reactive({ name: 'customers', path: '/customers', params: {} as Record<string, string> });
    const title = ref('Kunden');
    const scope = effectScope();
    scope.run(() => useRecordTabs(route, title, () => false, store));
    const go = async (values: Partial<typeof route>, heading: string): Promise<void> => {
      Object.assign(route, values);
      title.value = heading;
      await nextTick();
      await nextTick();
    };
    await go({ name: 'customer', path: '/customers/5', params: { id: '5' } }, 'Max Muster');
    await go({ path: '/customers/6', params: { id: '6' } }, 'Max Muster');
    await go({ name: 'customer-new', path: '/customers/new', params: {} }, 'Neuer Kunde');
    vi.stubGlobal('window', { history: { state: { replaced: true } } });
    await go({ name: 'customer', path: '/customers/7', params: { id: '7' } }, 'Erika Muster');
    await go({ name: 'customers', path: '/customers', params: {} }, 'Kunden');
    scope.stop();
    expect(store.tabs).toEqual([{ path: '/customers/5', title: 'Max Muster' }, { path: '/customers/6', title: 'Max Muster' }, { path: '/customers/7', title: 'Erika Muster' }]);
  });

  it('drops a page for a new record that is left without saving', async () => {
    vi.stubGlobal('window', { history: { state: null } });
    const store = useOpenTabsStore();
    store.start(1);
    const route = reactive({ name: 'banner-new', path: '/banners/new', params: {} as Record<string, string> });
    const title = ref('');
    const scope = effectScope();
    scope.run(() => useRecordTabs(route, title, () => false, store));
    title.value = 'Neues Banner';
    await nextTick();
    expect(store.tabs).toEqual([{ path: '/banners/new', title: 'Neues Banner' }]);
    Object.assign(route, { name: 'banner', path: '/banners/5', params: { id: '5' } });
    title.value = 'Sommer';
    await nextTick();
    await nextTick();
    scope.stop();
    expect(store.tabs).toEqual([{ path: '/banners/5', title: 'Sommer' }]);
  });

  it('drops a record that does not exist, and does not add it again', async () => {
    const store = useOpenTabsStore();
    store.start(1);
    store.open('/articles/5', 'Hemd');
    const route = reactive({ name: 'article', path: '/articles/99999', params: { id: '99999' } });
    const title = ref('');
    const scope = effectScope();
    scope.run(() => useRecordTabs(route, title, () => missingRecord.value !== null, store));
    title.value = 'Artikel';
    await nextTick();
    expect(store.tabs).toHaveLength(2);
    missingRecord.value = '/articles/99999';
    title.value = 'Diesen Datensatz gibt es nicht';
    await nextTick();
    scope.stop();
    missingRecord.value = null;
    expect(store.tabs).toEqual([{ path: '/articles/5', title: 'Hemd' }]);
  });

  it('counts pages of one record, not lists and classic modules', () => {
    expect(isRecordPage({ name: 'order', path: '/orders/5', params: { id: '5' } })).toBe(true);
    expect(isRecordPage({ name: 'customer-new', path: '/customers/new', params: {} })).toBe(true);
    expect(isRecordPage({ name: 'orders', path: '/orders', params: {} })).toBe(false);
    expect(isRecordPage({ name: 'plugin-config', path: '/plugin-config', params: { name: '' } })).toBe(false);
    expect(isRecordPage({ name: 'legacy', path: '/legacy/5', params: { id: '5' } })).toBe(false);
    expect(isRecordPage({ name: 'content-entries', path: '/content-entries/faq', params: { name: 'faq' } })).toBe(false);
    expect(isRecordPage({ name: 'content-entry', path: '/content-entries/faq/5', params: { name: 'faq', id: '5' } })).toBe(true);
  });
});

describe('rights of a page', () => {
  const modules = [{
    routes: [], classicPages: [{ controller: 'Order', action: 'Index', route: 'orders' }],
    navPages: [{ route: 'orders', area: 'orders', order: 1, rights: [['order', 'read']] }, { route: 'taxes', area: 'settings', group: 'sales', order: 1, rights: [['config', 'read']] }, { route: 'migration', area: 'settings', group: 'plugins', order: 1, adminOnly: true }],
  }] as const;

  it('names the missing one, unless the classic menu decides', () => {
    const none = { admin: false, canAny: () => false };
    expect(missingRight('taxes', none, modules)).toBe('config / read');
    expect(missingRight('orders', none, modules)).toBeNull();
    expect(missingRight('migration', none, modules)).toBe('admin');
    expect(missingRight('unknown', none, modules)).toBeNull();
    expect(missingRight('taxes', { admin: false, canAny: () => true }, modules)).toBeNull();
    expect(pageRights('taxes', modules)).toBe('config / read');
    expect(pageRights('vouchers', [{ routes: [], classicPages: [{ controller: 'Voucher', action: 'Index', route: 'vouchers' }] }]), 'the rule of the classic menu').toBe('voucher / read');
    expect(pageRights('unknown', modules)).toBeNull();
  });

  it('shows the orders also to roles without rights for customers, whose menu holds the classic entry', () => {
    const { areas } = buildNavigation([], (key) => key, { admin: false, canAny: (rights) => rights.some((right) => right.join('.') === 'order.read') });
    expect(areas.find((item) => item.id === 'orders')?.sections[0]?.entries.map((item) => item.key)).toContain('orders');
  });
});

describe('header', () => {
  it('links the active shops, the default one first', () => {
    const shop = (id: number, values: object): Shop => ({ id, name: `Shop ${id}`, active: true, default: false, position: id, ...values }) as unknown as Shop;
    expect(shopLinks([shop(2, {}), shop(1, { default: true }), shop(3, { active: false })], { baseUrl: '/shop' }).map((link) => link.href)).toEqual(['/shop/?__shop=1', '/shop/?__shop=2']);
    expect(shopLinks([shop(1, {})], { baseUrl: '' }).map((link) => link.href)).toEqual(['/']);
  });

  it('offers new records the role may create', () => {
    const entries = [entry('article-new'), entry('vouchers')];
    expect(creatableRecords(entries, () => true, (key) => key).map((item) => item.route)).toEqual(['article-new', 'voucher-new']);
    expect(creatableRecords(entries, (resource) => resource === 'voucher', (key) => key).map((item) => item.route)).toEqual(['voucher-new']);
  });

  it('shortens names', () => {
    expect([initials('Demo Admin'), initials('demo'), initials('Ada von Älm'), initials(' ')]).toEqual(['DA', 'D', 'AÄ', '']);
  });
});

describe('favourites and views', () => {
  const areas = [area('orders', [entry('orders', { label: 'Alle Bestellungen' })])];
  const view = { id: 'a1', name: 'Offen', path: '/orders', query: { 'panel.text.city': '"Bonn"' } };

  it('leaves out what the role no longer sees', () => {
    expect(favoriteLinks(['gone', 'orders'], [entry('orders')]).map((link) => link.key)).toEqual(['orders']);
    expect(savedViewLinks({ '/orders': [view] }, [], new Map([['orders', '/orders']]), (key) => key)).toEqual([]);
  });

  it('names a list below a page of the menu after that page', () => {
    const all = { ...view, path: '/orders/archive' };
    expect(savedViewLinks({ '/orders': [all] }, areas, new Map([['orders', '/orders']]), (key) => key)).toHaveLength(1);
    expect(savedViewLinks({ '/orders': [{ ...view, path: '/orders-x' }] }, areas, new Map([['orders', '/orders']]), (key) => key)).toEqual([]);
  });

  it('keeps the filters of a view out of the address', () => {
    expect(savedViewLinks({ '/orders': [view] }, areas, new Map([['orders', '/orders']]), (key) => key)[0]).toMatchObject({ label: 'Offen', to: { path: '/orders', query: { view: 'a1' } } });
  });
});

describe('page of all settings', () => {
  const form = (name: string, values: object = {}): object => ({ name, label: name, description: null, kind: 'form', plugin: null, matches: [], ...values });
  const tree = [
    { name: 'Base', label: 'Shopeinstellungen', items: [form('MasterData'), form('Tax', { kind: 'area', label: 'Steuern', matches: [{ name: 'rate', label: 'Steuersatz' }] })] },
    { name: 'Other', label: 'Plugins', items: [form('AcmePlugin', { kind: 'plugin', plugin: 'AcmePlugin' })] },
  ] as unknown as SettingsTree['data'];
  const areas = [area('settings', [entry('taxes', { label: 'Steuern', overview: 'sales' }), entry('settings', { overview: null }), entry('users', { label: 'Benutzer', overview: 'access', was: 'Benutzerverwaltung' })])];

  it('puts pages and forms into the same groups, each once', () => {
    const groups = overviewGroups(areas, tree, '', 'Grundeinstellungen');
    expect(groups.map((group) => [group.id, group.items.map((item) => item.label)])).toEqual([['shop', ['MasterData']], ['sales', ['Steuern']], ['access', ['Benutzer']], ['plugins', ['AcmePlugin']]]);
    expect(groups[0]?.items[0]?.was).toBe('Grundeinstellungen');
    expect(groups[1]?.items[0]?.matches.map((match) => match.label)).toEqual(['Steuersatz']);
  });

  it('searches the pages itself, the forms are searched by the server', () => {
    expect(overviewGroups(areas, [], 'BENUTZERVERW', '').flatMap((group) => group.items.map((item) => item.label))).toEqual(['Benutzer']);
    expect(overviewGroups(areas, tree.slice(0, 1), 'satz', '').flatMap((group) => group.items.map((item) => item.label))).toEqual(['MasterData', 'Steuern']);
  });

  it('knows a group for every form', () => {
    expect(groupOfForm({ name: 'Mail', kind: 'form' }, 'Core')).toBe('documents');
    expect(groupOfForm({ name: 'constructor', kind: 'form' }, 'toString')).toBe('plugins');
  });
});
