// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Search of the header: records of the server, order of the hits, Enter before the answer.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, type EffectScope } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import type { MenuItem } from '../src/api/types/common';
import type { SearchGroup } from '../src/api/types/dashboard';
import { type SearchHits, useSearchHits } from '../src/composables/useSearchHits';
import { i18n, loadSearchMessages } from '../src/i18n';
import texts from '../src/i18n/searchRecords';
import { searchRecords, serverHits } from '../src/searchRecords';
import { registerSearchProvider, type SearchAnswer, type SearchHit, type SearchItem } from '../src/shellSearch';

const MENU: MenuItem[] = [];
const context = { t: (key: string, values?: Record<string, unknown>) => i18n.global.t(key, values ?? {}, { locale: 'de' }), locale: 'de', menu: MENU, hasRoute: (name: string) => name === 'acme' };
const group = (name: string, items: Record<string, unknown>[], plugin: string | null = null, failed = false): SearchGroup => ({ name, plugin, failed, items });

describe('records of the server', () => {
  beforeEach(loadSearchMessages);

  it('describes them and links them', () => {
    const order = serverHits(group('orders', [{ id: 5, number: '20047', customer: 'Miriam Beispiel', amount: 148.9, currency: 'EUR', orderTime: '2026-12-21 10:00:00', status: { id: 5, name: 'Zur Lieferung bereit' } }]), context)[0];
    expect(order).toMatchObject({ kind: 'Bestellung', label: '20047, Miriam Beispiel', to: { name: 'order', params: { id: '5' } } });
    expect(order?.place.replace(/\s/g, ' ')).toBe('148,90 €, Zur Lieferung bereit');
    expect(serverHits(group('articles', [{ id: 7, number: 'SW10023', name: 'Becher', inStock: 14, active: false }]), context)[0]?.place).toBe('SW10023, 14 auf Lager, inaktiv');
    expect(serverHits(group('customers', [{ id: 3, number: null, name: 'Beispiel, Miriam', company: 'Muster GmbH', email: 'a@example.com', city: null }]), context)[0]).toMatchObject({ label: 'Muster GmbH, Beispiel, Miriam', place: 'a@example.com' });
    expect(serverHits(group('settings', [{ name: 'Unbekannt', label: 'Anmeldung', group: 'Shop', kind: 'form', plugin: null, fields: [{ name: 'min', label: 'Mindestlänge' }] }]), context)[0])
      .toMatchObject({ place: 'Einstellungen › Shop: Mindestlänge', to: { name: 'settings-form', query: { field: 'min' } } });
  });

  it('shows hits of plugins only with a target, and nothing of unknown groups', () => {
    const link = (route: string): object => ({ route, controller: null, action: null, params: {}, query: {} });
    const hits = serverHits(group('acme', [{ label: 'A', place: null, link: link('acme') }, { label: 'B', place: null, link: link('gone') }, { label: 'C', place: null }], 'Acme'), context);
    expect(hits.map(({ label, source }) => [label, source])).toEqual([['A', 'Plugin Acme']]);
    expect(serverHits(group('new', [{ id: 1 }]), context)).toEqual([]);
  });

  it('names the groups that could not be searched', async () => {
    const get = vi.fn().mockResolvedValue({ groups: [group('orders', [], null, true), group('acme', [], 'Acme', true), group('articles', [])] });
    expect(await searchRecords({ get } as unknown as AdminApiClient, 'a&b', context)).toEqual({ hits: [], failed: ['Bestellungen', 'Plugin Acme'] });
    expect(get).toHaveBeenCalledWith('/search?q=a%26b');
  });

  it('has the same texts in German and English', () => {
    const keys = (value: object, prefix = ''): string[] => Object.entries(value).flatMap(([key, child]) => (typeof child === 'object' && child !== null ? keys(child as object, `${prefix}${key}.`) : [`${prefix}${key}`]));
    expect(keys(texts.en).sort()).toEqual(keys(texts.de).sort());
  });
});

describe('hits of the search', () => {
  const hit = (key: string): SearchHit => ({ key, kind: '', label: key, place: '' });
  const page = (label: string): SearchItem => ({ ...hit(`nav-${label}`), names: [label], words: '' });
  const ITEMS = [page('Bestellungen'), page('Beispiel 2004')];
  const open = vi.fn();
  let answer: (value: SearchAnswer) => void;
  let fail: () => void;
  let scope: EffectScope;
  let search: SearchHits;

  beforeEach(() => {
    vi.useFakeTimers();
    open.mockReset();
    registerSearchProvider({ name: 'records', search: () => new Promise((resolve, reject) => { answer = resolve; fail = () => reject(new Error('x')); }) });
    scope = effectScope();
    search = scope.run(() => useSearchHits(() => ITEMS, open))!;
  });
  afterEach(() => {
    scope.stop();
    vi.useRealTimers();
  });
  const settle = (): Promise<unknown> => vi.advanceTimersByTimeAsync(300);
  const keys = (): string[] => search.hits.value.map(({ key }) => key);

  it('shows pages first, for a number the records', async () => {
    search.text.value = 'bei';
    await settle();
    answer({ hits: [hit('order-1')] });
    await settle();
    expect(keys()).toEqual(['nav-Beispiel 2004', 'order-1']);
    search.text.value = '2004';
    expect(keys()).toEqual(['order-1', 'nav-Beispiel 2004']);
  });

  it('opens a page at once, but no record of the previous text', async () => {
    search.text.value = 'best';
    search.enter();
    expect(open).toHaveBeenLastCalledWith(ITEMS[0]);
    open.mockReset();
    search.text.value = '2004';
    search.enter();
    expect(open).not.toHaveBeenCalled();
    await settle();
    answer({ hits: [hit('order-2')] });
    await settle();
    expect(open).toHaveBeenCalledExactlyOnceWith(hit('order-2'));
  });

  it('opens nothing after a failure, a further input or closing', async () => {
    search.text.value = '2004';
    search.enter();
    await settle();
    fail();
    await settle();
    expect([search.failed.value, search.loading.value]).toEqual([[''], false]);
    search.text.value = '20047';
    search.enter();
    search.text.value = '200';
    await settle();
    answer({ hits: [hit('order-3')] });
    await settle();
    search.text.value = '20';
    search.enter();
    await settle();
    search.stop();
    answer({ hits: [hit('order-4')] });
    await settle();
    expect(open).not.toHaveBeenCalled();
  });

  it('keeps the choice on its hit when records arrive before it', async () => {
    search.text.value = '2004';
    await settle();
    answer({ hits: [hit('order-1'), hit('order-2')] });
    await settle();
    search.move(1);
    search.text.value = '2004 ';
    expect(search.chosen.value).toBe(0);
    search.move(1);
    search.enter();
    await settle();
    // the chosen record is no longer among the hits: none is opened in its place
    answer({ hits: [hit('order-1')] });
    await settle();
    expect(open).not.toHaveBeenCalled();
    search.move(-1);
    expect(search.hits.value[search.chosen.value]?.key).toBe('nav-Beispiel 2004');
  });
});
