// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Settings of the signed-in user: loading, saving, values of older versions in the browser; filters and views of lists.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type AdminApiClient, ApiError } from '../src/api/client';
import { fillPanel, newViewId, panelFields, panelFromQuery, panelToQuery, showsView, viewQuery } from '../src/listViews';
import { useSessionStore } from '../src/stores/session';
import { flushUserSettings, leaveUserSettings, listKey, useUserSettings } from '../src/stores/userSettings';

const values = new Map<string, string>();
const get = vi.fn();
const put = vi.fn();
const putOnLeave = vi.fn();
let user = 100;

beforeEach(() => {
  vi.useFakeTimers();
  values.clear();
  get.mockReset();
  put.mockReset().mockResolvedValue({});
  putOnLeave.mockReset();
  vi.stubGlobal('localStorage', {
    get length() { return values.size; }, key: (index: number) => [...values.keys()][index] ?? null,
    getItem: (key: string) => values.get(key) ?? null, setItem: (key: string, value: string) => values.set(key, value), removeItem: (key: string) => values.delete(key),
  });
  setActivePinia(createPinia());
  const session = useSessionStore();
  session.use({ get, put, putOnLeave } as unknown as AdminApiClient);
  // another user each time: nothing is left of the test before
  user += 1;
  session.session = { user: { id: user } } as unknown as typeof session.session;
});

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

describe('settings of the user', () => {
  it('loads once and adds missing fields', async () => {
    get.mockResolvedValue({ value: { theme: 'dark' }, stored: true });
    const settings = useUserSettings('nuevo5.shell', { theme: 'system', favorites: ['a'] });
    await Promise.all([settings.load(), useUserSettings('nuevo5.shell', { theme: 'system', favorites: ['a'] }).load()]);
    expect(get).toHaveBeenCalledTimes(1);
    expect(get).toHaveBeenCalledWith('/user-settings/nuevo5.shell');
    expect(settings.value.value).toEqual({ theme: 'dark', favorites: ['a'] });
  });

  it('keeps the defaults without answer and tries again', async () => {
    get.mockRejectedValueOnce(new Error('offline')).mockResolvedValue({ value: { theme: 'light' }, stored: true });
    const settings = useUserSettings('nuevo5.shell', { theme: 'system' });
    await settings.load();
    expect(settings.value.value.theme).toBe('system');
    await settings.load();
    expect(settings.value.value.theme).toBe('light');
  });

  it('saves several changes together, on top of what another window has stored', async () => {
    get.mockResolvedValue({ value: { theme: 'system', favorites: ['orders'] }, stored: true });
    const settings = useUserSettings<{ theme: string; favorites: string[] }>('nuevo5.shell', { theme: 'system', favorites: [] });
    await settings.load();
    get.mockResolvedValue({ value: { theme: 'system', favorites: ['orders', 'articles'] }, stored: true });
    settings.update({ theme: 'dark' });
    settings.update((current) => ({ favorites: [...current.favorites, 'customers'] }));
    expect(settings.value.value).toEqual({ theme: 'dark', favorites: ['orders', 'customers'] });
    await vi.advanceTimersByTimeAsync(1000);
    expect(put).toHaveBeenCalledTimes(1);
    expect(put).toHaveBeenCalledWith('/user-settings/nuevo5.shell', { value: { theme: 'dark', favorites: ['orders', 'articles', 'customers'] } });
  });

  /** Server that needs $ms for every answer */
  function slowServer(ms: number): { value: Record<string, unknown> } {
    const server = { value: {} as Record<string, unknown> };
    const wait = (): Promise<void> => new Promise((resolve) => { setTimeout(resolve, ms); });
    get.mockImplementation(async () => {
      const { value } = server;
      await wait();
      return { value, stored: true };
    });
    put.mockImplementation(async (_path: string, body: { value: Record<string, unknown> }) => {
      await wait();
      server.value = body.value;
      return {};
    });
    return server;
  }

  it('loses no change while an earlier one is still on its way', async () => {
    const server = slowServer(600);
    const settings = useUserSettings('nuevo5.shell', { theme: 'system', menuHints: true });
    settings.update({ theme: 'dark' });
    await vi.advanceTimersByTimeAsync(700);
    settings.update({ menuHints: false });
    await vi.advanceTimersByTimeAsync(5000);
    expect(server.value).toEqual({ theme: 'dark', menuHints: false });
  });

  it('keeps a change that is being stored when the first answer arrives late', async () => {
    slowServer(600);
    const settings = useUserSettings('nuevo5.shell', { theme: 'system' });
    void settings.load();
    settings.update({ theme: 'dark' });
    await vi.advanceTimersByTimeAsync(700);
    expect([settings.loaded.value, settings.value.value.theme]).toEqual([true, 'dark']);
  });

  it('sends changes again that did not reach the server, but not refused ones', async () => {
    get.mockResolvedValue({ value: {}, stored: true });
    const settings = useUserSettings<Record<string, unknown>>('nuevo5.shell', { theme: 'system' });
    put.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: 'Network Error', status: 0 }));
    settings.update({ theme: 'dark' });
    await vi.advanceTimersByTimeAsync(1000);
    put.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: 'x', status: 422 }));
    settings.update({ favorites: ['a b'] });
    await vi.advanceTimersByTimeAsync(1000);
    expect(put).toHaveBeenLastCalledWith('/user-settings/nuevo5.shell', { value: { theme: 'dark', favorites: ['a b'] } });
    settings.update({ menuHints: false });
    await vi.advanceTimersByTimeAsync(1000);
    expect(put).toHaveBeenLastCalledWith('/user-settings/nuevo5.shell', { value: { theme: 'system', menuHints: false } });
  });

  it('stores waiting changes before signing out and when the page is left', async () => {
    get.mockResolvedValue({ value: {}, stored: true });
    const settings = useUserSettings('nuevo5.shell', { theme: 'system' });
    await settings.load();
    settings.update({ theme: 'dark' });
    leaveUserSettings();
    expect(putOnLeave).toHaveBeenCalledWith('/user-settings/nuevo5.shell', { value: { theme: 'dark' } });
    await flushUserSettings();
    expect(put).toHaveBeenCalledWith('/user-settings/nuevo5.shell', { value: { theme: 'dark' } });
    putOnLeave.mockClear();
    leaveUserSettings();
    expect(putOnLeave).not.toHaveBeenCalled();
  });

  it('stores at once for a page with a button to save, and tells if that fails', async () => {
    get.mockResolvedValue({ value: { theme: 'light' }, stored: true });
    const settings = useUserSettings<Record<string, unknown>>('nuevo5.shell', { theme: 'system', menuHints: true });
    await settings.load();
    put.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: 'x', status: 422 }));
    await expect(settings.saveNow({ theme: 'dark' })).rejects.toBeInstanceOf(ApiError);
    expect(settings.value.value.theme).toBe('light');
    await settings.saveNow({ theme: 'dark' });
    expect(put).toHaveBeenLastCalledWith('/user-settings/nuevo5.shell', { value: { theme: 'dark', menuHints: true } });
    expect(settings.value.value.theme).toBe('dark');
  });

  it('takes over the values of older versions once', async () => {
    values.set('nuevo5.list./customer-streams/5/customers.hidden', '["email","email","a b"]');
    values.set('nuevo5.list./orders.hidden', '{');
    values.set('other', 'x');
    get.mockResolvedValue({ value: { hidden: {} }, stored: false });
    const settings = useUserSettings<{ hidden: Record<string, string[]> }>('nuevo5.lists', { hidden: {} });
    await settings.load();
    expect(settings.value.value.hidden).toEqual({ '/customer-streams/0/customers': ['email'] });
    expect(put).toHaveBeenCalledWith('/user-settings/nuevo5.lists', { value: { hidden: { '/customer-streams/0/customers': ['email'] } } });
    expect([...values.keys()]).toEqual(['other']);
  });

  it('keeps the old values in the browser while they cannot be stored, and prefers the server', async () => {
    values.set('nuevo5.media.display', '{"view":"table","limit":7}');
    get.mockResolvedValue({ value: {}, stored: false });
    put.mockRejectedValue(new Error('offline'));
    const media = useUserSettings('nuevo5.media', { view: 'grid', limit: 48 });
    await media.load();
    expect(media.value.value).toEqual({ view: 'table', limit: 48 });
    expect(values.has('nuevo5.media.display')).toBe(true);

    values.set('nuevo5.snippets.technical', '1');
    get.mockResolvedValue({ value: { set: '', technical: false }, stored: true });
    const snippets = useUserSettings('nuevo5.snippets', { set: '', technical: false });
    await snippets.load();
    expect(snippets.value.value.technical).toBe(false);
    expect(values.has('nuevo5.snippets.technical')).toBe(false);
  });

  it('names lists without ids', () => {
    expect(listKey('/customers/15/orders')).toBe('/customers/0/orders');
    expect(listKey('/orders')).toBe('/orders');
  });
});

describe('filters and views of lists', () => {
  interface Panel { text: Record<string, string>; shopId: number | null; groups: string[]; open: boolean }
  const empty = (): Panel => ({ text: {}, shopId: null, groups: [], open: false });

  it('finds the filled fields and fills them in again', () => {
    const state = { text: { city: 'Bonn', email: ' ' }, shopId: 0, groups: ['EK'], open: true };
    const fields = panelFields(state, empty());
    expect(fields).toEqual([{ path: 'text.city', value: 'Bonn' }, { path: 'shopId', value: 0 }, { path: 'groups', value: ['EK'] }, { path: 'open', value: true }]);
    expect(panelFields(empty(), empty())).toEqual([]);
    expect(fillPanel(empty(), panelFromQuery(panelToQuery(fields)))).toEqual({ text: { city: 'Bonn' }, shopId: 0, groups: ['EK'], open: true });
  });

  it('ignores stored fields that do not belong to the panel', () => {
    expect(fillPanel(empty(), [
      { path: 'unknown', value: 1 }, { path: 'text', value: 'x' }, { path: 'groups', value: 'EK' }, { path: 'text.__proto__', value: 'x' }, { path: 'shopId.x', value: 1 }, { path: 'constructor', value: 1 },
    ])).toEqual(empty());
    expect(panelFromQuery({ 'panel.open': '{', q: 'x' })).toEqual([]);
  });

  it('compares columns and sorting only if the view has them', () => {
    const state = { sort: '-id', q: 'x', 'panel.open': 'true' };
    expect(viewQuery(state, { columns: false, term: false })).toEqual({ 'panel.open': 'true' });
    expect(showsView({ query: { 'panel.open': 'true', q: 'x' } }, state, ['id'])).toBe(true);
    expect(showsView({ query: state, hidden: [] }, state, ['id'])).toBe(false);
    expect(showsView({ query: state, hidden: ['id'] }, state, ['id'])).toBe(true);
  });

  it('gives a new view an id the server accepts', () => {
    expect(newViewId([])).toMatch(/^[a-z0-9]{5,10}$/);
  });
});
