// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { MenuItem } from '../src/api/types/common';
import type { SearchGroup } from '../src/api/types/dashboard';
import { i18n, loadSearchMessages } from '../src/i18n';
import texts from '../src/i18n/globalSearch';
import { functionText, matchTexts, mustWait, orderGroups, searchPages, type SearchNavEntry, serverHits } from '../src/search';

const item = (id: number, label: string, controller: string | null, children: MenuItem[] = [], shortcut: string | null = null): MenuItem => ({
  id, label, icon: null, controller, action: controller === null ? null : 'Index', shortcut, target: 'legacy', hasLegacyHandler: false, children,
});
const MENU = [item(1, 'Kunden', null, [item(22, 'Bestellungen', 'Order')]), item(9, 'Einstellungen', null, [item(80, 'Versandkosten', 'Unknown', [], 'STRG + ALT + V')])];
const entry = (key: string, label: string, route: string | null, legacyId: number | null, children: SearchNavEntry[] = []): SearchNavEntry => ({ key, label, route, legacyId, shortcut: null, children });
const ENTRIES = [
  entry('sales', 'Bestellungen', null, null, [entry('page-orders', 'Übersicht', 'orders', null), entry('page-orders-2', 'Übersicht', 'orders', null)]),
  entry('settings', 'Einstellungen', null, null, [entry('menu-80', 'Versandkosten', null, 80)]),
];
const context = { t: (key: string, values?: Record<string, unknown>) => i18n.global.t(key, values ?? {}, { locale: 'de' }), locale: 'de', menu: MENU, hasRoute: (name: string) => name === 'acme' };

describe('pages of the global search', () => {
  const pages = searchPages(ENTRIES, MENU);

  it('lists each page once with its place and the former one if it differs', () => {
    expect(pages.map(({ key, place, before }) => ({ key, place, before }))).toEqual([
      { key: 'page-orders', place: 'Bestellungen', before: 'Kunden › Bestellungen' },
      { key: 'page-legacy-80', place: 'Einstellungen', before: undefined },
    ]);
    expect(pages[1]?.to).toEqual({ name: 'legacy', params: { id: '80' } });
  });

  it('finds pages by the former place, without accents and in any order of the words', () => {
    expect(matchTexts(pages, 'kunden bestell').map(({ key }) => key)).toEqual(['page-orders']);
    expect(matchTexts(pages, 'UBERSICHT').map(({ key }) => key)).toEqual(['page-orders']);
    expect(matchTexts(pages, 'xyz')).toEqual([]);
    expect(matchTexts(pages, '  ')).toEqual([]);
  });

  it('puts names that start with the text first', () => {
    const list = ['Neue Bestellung', 'Bestellung', 'Sonstiges'].map((label) => ({ label, text: functionText(label, 'bestellung') }));
    expect(matchTexts(list, 'best').map(({ label }) => label)).toEqual(['Bestellung', 'Neue Bestellung', 'Sonstiges']);
  });
});

describe('hits of the server', () => {
  const group = (name: string, items: Record<string, unknown>[], plugin: string | null = null): SearchGroup => ({ name, plugin, failed: false, items });

  it('describes records and links them', async () => {
    await loadSearchMessages();
    const order = serverHits(group('orders', [{ id: 5, number: '20047', customer: 'Miriam Beispiel', amount: 148.9, currency: 'EUR', orderTime: '2026-12-21 10:00:00', status: { id: 5, name: 'Zur Lieferung bereit' } }]), context)[0];
    expect(order).toMatchObject({ label: '20047, Miriam Beispiel', to: { name: 'order', params: { id: '5' } } });
    expect(order?.place.replace(/\s/g, ' ')).toBe('148,90 €, Zur Lieferung bereit');
    expect(serverHits(group('articles', [{ id: 7, number: 'SW10023', name: 'Becher', inStock: 14, active: false }]), context)[0]?.place).toBe('SW10023, 14 auf Lager, inaktiv');
    expect(serverHits(group('settings', [{ name: 'Unbekannt', label: 'Anmeldung', group: 'Shop', kind: 'form', plugin: null, fields: [{ name: 'min', label: 'Mindestlänge' }] }]), context)[0])
      .toMatchObject({ place: 'Einstellungen › Shop: Mindestlänge', to: { name: 'settings-form', query: { field: 'min' } } });
  });

  it('shows hits of plugins only with a target, and nothing of unknown groups', () => {
    const link = (route: string): object => ({ route, controller: null, action: null, params: {}, query: {} });
    const hits = serverHits(group('acme', [{ label: 'A', place: null, link: link('acme') }, { label: 'B', place: null, link: link('gone') }], 'Acme'), context);
    expect(hits.map(({ label, plugin }) => [label, plugin])).toEqual([['A', 'Acme']]);
    expect(serverHits(group('new', [{ id: 1 }]), context)).toEqual([]);
  });

  it('puts records first for a number and leaves out empty groups', () => {
    const hit = { key: 'x', label: 'x', place: '' };
    const groups = [{ name: 'pages', hits: [hit], failed: false }, { name: 'orders', hits: [hit], failed: false }, { name: 'articles', hits: [], failed: false }, { name: 'customers', hits: [], failed: true }];
    expect(orderGroups(groups, 'best').map(({ name }) => name)).toEqual(['pages', 'orders', 'customers']);
    expect(orderGroups(groups, '2004').map(({ name }) => name)).toEqual(['orders', 'customers', 'pages']);
  });

  it('does not open a record of the previous text', () => {
    const hit = (key: string) => ({ key, label: 'x', place: '' });
    expect(mustWait(hit('order-5'), 'beis')).toBe(true);
    expect(mustWait(hit('page-orders'), 'best')).toBe(false);
    expect(mustWait(hit('page-orders'), '20047')).toBe(true);
    expect(mustWait(null, 'best')).toBe(true);
  });

  it('has the same texts in German and English', () => {
    const keys = (value: object, prefix = ''): string[] => Object.entries(value).flatMap(([key, child]) => (typeof child === 'object' && child !== null ? keys(child as object, `${prefix}${key}.`) : [`${prefix}${key}`]));
    expect(keys(texts.en).sort()).toEqual(keys(texts.de).sort());
  });
});
