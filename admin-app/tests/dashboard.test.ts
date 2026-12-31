// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { MenuItem } from '../src/api/types/common';
import type { DashboardTask, DashboardTile } from '../src/api/types/dashboard';
import { linkTarget } from '../src/backendLink';
import { operatorFilters as articleOperatorFilters, emptyFilters as emptyArticleFilters } from '../src/features/articles/articles';
import { emptyFilters, operatorFilters } from '../src/features/customers/customers';
import { merchantRequestError } from '../src/features/customers/merchantRequest';
import { arrangeTiles, daysAgo, insertMissing, loadTiles, settingsOf, taskTarget, tileError, tileLink, useHomeSettings, webAddress } from '../src/features/dashboard/dashboard';
import dashboardTexts from '../src/features/dashboard/i18n';
import { orderFiltersFromQuery, orderOperatorFilters } from '../src/features/orders/orders';
import { useSessionStore } from '../src/stores/session';

const tile = (name: string, visible = true): DashboardTile => ({ name, plugin: null, label: null, hint: null, wide: false, visible });
const DEFAULTS = [tile('todo'), tile('sales'), tile('note'), tile('online', false)];
const names = (tiles: readonly { name: string }[]): string[] => tiles.map(({ name }) => name);
const item = (id: number, controller: string, action = 'Index'): MenuItem => ({ id, label: controller, icon: null, controller, action, shortcut: null, target: 'legacy', hasLegacyHandler: false, children: [] });
const all = (): boolean => true;
const none = (): boolean => false;

describe('tiles of the start page', () => {
  it('shows the default selection without an own choice', () => {
    const tiles = arrangeTiles(DEFAULTS, { tiles: [] });
    expect(names(tiles)).toEqual(['todo', 'sales', 'note', 'online']);
    expect(tiles.map(({ shown }) => shown)).toEqual([true, true, true, false]);
  });

  it('keeps the order of the user and puts new tiles at their default place', () => {
    const tiles = arrangeTiles(DEFAULTS, { tiles: [{ name: 'note', visible: true }, { name: 'todo', visible: false }] });
    expect(names(tiles)).toEqual(['note', 'online', 'todo', 'sales']);
    expect(tiles.find(({ name }) => name === 'todo')?.shown).toBe(false);
    expect(names(insertMissing([tile('b')], [tile('a'), tile('b')]))).toEqual(['a', 'b']);
  });

  it('keeps tiles that are not available at the moment in the stored choice', () => {
    const stored = { tiles: [{ name: 'note', visible: true }, { name: 'acme', visible: false }, { name: 'todo', visible: true }] };
    const saved = settingsOf(arrangeTiles([tile('todo'), tile('note')], stored), stored);
    expect(saved).toEqual(stored);
  });

  it('tells when the own choice could not be read, so that the default is not saved over it', async () => {
    const choice = { tiles: [{ name: 'note', visible: true }] };
    const read = vi.fn().mockRejectedValueOnce(new Error('x')).mockResolvedValue({ value: choice, stored: true });
    const put = vi.fn().mockResolvedValue({});
    const api = { get: (path: string) => (path === '/dashboard' ? Promise.resolve({ tiles: DEFAULTS }) : read()), put } as unknown as AdminApiClient;
    setActivePinia(createPinia());
    const session = useSessionStore();
    session.use(api);
    session.session = { user: { id: 7001 } } as unknown as typeof session.session;
    const settings = useHomeSettings();
    expect(names(await loadTiles(api, settings))).toEqual(names(DEFAULTS));
    expect([settings.loaded.value, settings.value.value]).toEqual([false, { tiles: [] }]);
    await loadTiles(api, settings);
    expect([settings.loaded.value, settings.value.value]).toEqual([true, choice]);
    await settings.saveNow((current) => settingsOf(arrangeTiles([tile('todo')], { tiles: [{ name: 'todo', visible: false }] }), current));
    expect(put).toHaveBeenCalledWith('/user-settings/nuevo5.home', { value: { tiles: [{ name: 'note', visible: true }, { name: 'todo', visible: false }] } });
  });

  it('counts a tile that is stored twice once', () => {
    expect(arrangeTiles([tile('todo')], { tiles: [{ name: 'todo', visible: false }, { name: 'todo', visible: true }] })).toEqual([{ ...tile('todo'), shown: false }]);
  });

  it('names the reason if a tile cannot be loaded', () => {
    const error = (status: number, code?: string): ApiError => new ApiError({ type: 'about:blank', title: '', status, ...(code ? { code } : {}) });
    expect(tileError(error(0))).toBe('dashboard.error.offline');
    expect(tileError(error(503, 'too_slow'))).toBe('dashboard.error.slow');
    expect(tileError(error(404))).toBe('dashboard.error.forbidden');
    expect(tileError(new Error('x'))).toBe('dashboard.error.failed');
    expect(Object.keys(dashboardTexts.de.dashboard.error).sort()).toEqual(['failed', 'forbidden', 'offline', 'slow']);
  });
});

describe('links of the start page', () => {
  const task = (name: string, plugin: string | null = null, link: DashboardTask['link'] = null): DashboardTask => ({ name, plugin, failed: false, count: 1, details: {}, label: null, hint: null, action: null, link });

  it('opens the list with the filter the number was counted with', () => {
    expect(taskTarget(task('ship-orders'), [], all, all)).toEqual({ name: 'orders', query: { orderStatus: '5', paymentStatus: '12' } });
    expect(orderOperatorFilters(orderFiltersFromQuery({ orderStatus: '5', paymentStatus: '12' }))).toEqual({ orderStatusId: { eq: 5 }, paymentStatusId: { eq: 12 } });
    const withdrawals = orderFiltersFromQuery({ openWithdrawal: '1' });
    expect(orderOperatorFilters(withdrawals)).toEqual({ openWithdrawal: { eq: 'true' } });
    expect(orderOperatorFilters(orderFiltersFromQuery({ orderStatus: ['5'], paymentStatus: 'x' }))).toEqual({});
    expect(articleOperatorFilters({ ...emptyArticleFilters(), showVariants: true, flags: { belowStockMin: true } })).toEqual({ belowStockMin: { eq: 'true' } });
    const requests = { ...emptyFilters(), merchantRequest: true };
    expect(operatorFilters(requests)).toEqual({ merchantRequest: { eq: 'true' } });
  });

  it('shows no link without the right or the menu entry', () => {
    expect(taskTarget(task('merchant-requests'), [], none, all)).toBeNull();
    expect(taskTarget(task('reviews'), [], all, all)).toBeNull();
    expect(taskTarget(task('reviews'), [item(50, 'Vote')], all, all)).toEqual({ name: 'reviews', query: { view: 'waiting' } });
    expect(tileLink('last', [], none)).toBeNull();
    expect(tileLink('note', [], all)).toBeNull();
    expect([tileLink('demand', [], none), tileLink('demand', [], all)]).toEqual([null, { label: 'dashboard.link.demand', to: { name: 'stock-notifications' } }]);
  });

  it('opens pages and menu entries of plugins', () => {
    const page = { route: 'acme', controller: null, action: null, params: {}, query: { a: '1' } };
    expect(taskTarget(task('acme-x', 'Acme', page), [], all, all)).toEqual({ name: 'acme', params: {}, query: { a: '1' } });
    expect(linkTarget(page, [], none)).toBeNull();
    expect(linkTarget(undefined, [], all)).toBeNull();
    expect(linkTarget({ route: null, controller: 'Acme', action: 'index', params: {}, query: {} }, [item(900, 'Acme')], none)).toEqual({ name: 'legacy', params: { id: '900' } });
    // a plugin cannot take over the link of a task of nuevo5
    expect(taskTarget(task('ship-orders', 'Acme'), [], all, all)).toBeNull();
  });

  it('links the news only to the web', () => {
    expect(webAddress('https://example.com/a')).toBe('https://example.com/a');
    expect(webAddress('javascript:alert(1)')).toBeNull();
  });

  it('counts days by the calendar', () => {
    expect(daysAgo('2026-12-21 23:59:00', new Date(2026, 11, 22, 0, 1))).toBe(1);
    expect(daysAgo('2026-12-22 00:00:00', new Date(2026, 11, 22, 23, 0))).toBe(0);
  });
});

describe('requests for a merchant group', () => {
  it('has a text for every reason', () => {
    const error = (status: number, code?: string): ApiError => new ApiError({ type: 'about:blank', title: '', status, ...(code ? { code } : {}) });
    expect(merchantRequestError(error(502, 'send_failed'))).toBe('merchantRequest.error.sendFailed');
    expect(merchantRequestError(error(409, 'group_missing'))).toBe('merchantRequest.error.groupMissing');
    expect(merchantRequestError(error(403))).toBe('merchantRequest.error.forbidden');
    expect(merchantRequestError(error(500))).toBe('merchantRequest.error.failed');
  });
});
