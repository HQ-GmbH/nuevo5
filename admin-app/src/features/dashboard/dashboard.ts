// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Start page: which tiles in which order, and where they lead.
import type { RouteLocationRaw } from 'vue-router';
import { ApiError, type AdminApiClient } from '../../api/client';
import type { MenuItem } from '../../api/types/common';
import type { DashboardTask, DashboardTile, HomeSettings } from '../../api/types/dashboard';
import { linkTarget, menuTarget } from '../../backendLink';
import { type UserSettings, useUserSettings } from '../../stores/userSettings';

/** Tile with the choice of the user */
export interface ChosenTile extends DashboardTile {
  shown: boolean;
}

/** Adds the entries of $reference that $list lacks, each after the one that precedes it in $reference. */
export function insertMissing<T extends { name: string }>(list: readonly T[], reference: readonly T[]): T[] {
  const result = [...list];
  reference.forEach((entry, index) => {
    if (result.some(({ name }) => name === entry.name)) {
      return;
    }
    let place = 0;
    for (let before = index - 1; before >= 0; before -= 1) {
      const found = result.findIndex(({ name }) => name === reference[before]?.name);
      if (found >= 0) {
        place = found + 1;
        break;
      }
    }
    result.splice(place, 0, entry);
  });

  return result;
}

/** Tiles in the order of the user; new ones, e.g. of a plugin, appear at their default place. */
export function arrangeTiles(tiles: readonly DashboardTile[], settings: HomeSettings): ChosenTile[] {
  const defaults = tiles.map((tile): ChosenTile => ({ ...tile, shown: tile.visible }));
  // the classic backend can write to the same table: a tile stored twice counts once
  const stored = settings.tiles.filter(({ name }, index) => settings.tiles.findIndex((entry) => entry.name === name) === index).flatMap(({ name, visible }) => {
    const tile = tiles.find((entry) => entry.name === name);
    return tile ? [{ ...tile, shown: visible }] : [];
  });

  return insertMissing(stored, defaults);
}

/** What is stored: tiles the role does not see at the moment keep their place, e.g. of a plugin that is switched off. */
export function settingsOf(tiles: readonly ChosenTile[], before: HomeSettings): HomeSettings {
  return { tiles: insertMissing(tiles.map(({ name, shown }) => ({ name, visible: shown })), before.tiles) };
}

/** Own choice (Nuevo5\AdminApi\Dashboard\HomeSettings); without tiles the default selection applies. */
export function useHomeSettings(): UserSettings<HomeSettings> {
  return useUserSettings<HomeSettings>('nuevo5.home', { tiles: [] });
}

/** Available tiles; the own choice is loaded as well. Without an answer for it (loaded: false) the default applies. */
export async function loadTiles(api: AdminApiClient, settings: UserSettings<HomeSettings>): Promise<DashboardTile[]> {
  return (await Promise.all([api.get<{ tiles: DashboardTile[] }>('/dashboard'), settings.load()]))[0].tiles;
}

/** Key of the text for a tile that could not be loaded */
export function tileError(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 0) {
      return 'dashboard.error.offline';
    }
    if (error.problem.code === 'too_slow') {
      return 'dashboard.error.slow';
    }
    if (error.status === 403 || error.status === 404) {
      return 'dashboard.error.forbidden';
    }
  }

  return 'dashboard.error.failed';
}

type Can = (resource: string, privilege: string) => boolean;

/** Link in the head of a tile of nuevo5; null without a right for the page. */
export function tileLink(name: string, menu: readonly MenuItem[], can: Can): { label: string; to: RouteLocationRaw } | null {
  const targets: Record<string, () => RouteLocationRaw | null> = {
    setup: () => (can('config', 'read') ? { name: 'setup-checklist' } : null),
    sales: () => menuTarget(menu, 'Analytics') ?? menuTarget(menu, 'Overview'),
    last: () => (can('order', 'read') ? { name: 'orders' } : null),
    online: () => (can('customer', 'read') ? { name: 'customers' } : null),
    reviews: () => menuTarget(menu, 'Vote'),
    demand: () => (can('notification', 'read') ? { name: 'stock-notifications' } : null),
    oss: () => (can('datev', 'read') ? { name: 'datev-export' } : null),
  };
  const target = Object.hasOwn(targets, name) ? targets[name]!() : null;

  return target !== null ? { label: `dashboard.link.${name}`, to: target } : null;
}

const TASKS: Readonly<Record<string, (menu: readonly MenuItem[], can: Can) => RouteLocationRaw | null>> = {
  'software-update': (_menu, can) => (can('swagupdate', 'read') ? { name: 'software-updates' } : null),
  'ship-orders': () => ({ name: 'orders', query: { orderStatus: '5', paymentStatus: '12' } }),
  'clarify-orders': () => ({ name: 'orders', query: { orderStatus: '8' } }),
  withdrawals: () => ({ name: 'orders', query: { openWithdrawal: '1' } }),
  'unassigned-withdrawals': () => ({ name: 'unassigned-withdrawals', query: { view: 'open' } }),
  'low-stock': () => ({ name: 'articles', query: { lowStock: '1' } }),
  reviews: (menu) => (menuTarget(menu, 'Vote') !== null ? { name: 'reviews', query: { view: 'waiting' } } : null),
  'merchant-requests': (_menu, can) => (can('customer', 'read') ? { name: 'customers', query: { merchantRequests: '1' } } : null),
  'webhooks-disabled': () => ({ name: 'webhooks', query: { 'f.active': 'false' } }),
};

export function taskTarget(task: DashboardTask, menu: readonly MenuItem[], can: Can, hasRoute: (name: string) => boolean): RouteLocationRaw | null {
  return task.plugin === null && Object.hasOwn(TASKS, task.name) ? TASKS[task.name]!(menu, can) : linkTarget(task.link, menu, hasRoute);
}

/** Whole days between the day of $value ("2026-12-21 10:00:00") and $today */
export function daysAgo(value: string, today: Date = new Date()): number {
  const [year = 0, month = 1, day = 1] = value.slice(0, 10).split('-').map(Number);

  return Math.round((Date.UTC(today.getFullYear(), today.getMonth(), today.getDate()) - Date.UTC(year, month - 1, day)) / 86_400_000);
}

/** Amount without decimals, for comparing two days */
export function formatRounded(value: number, currency: string, locale: string): string {
  return /^[A-Z]{3}$/.test(currency)
    ? new Intl.NumberFormat(locale, { style: 'currency', currency, maximumFractionDigits: 0 }).format(value)
    : new Intl.NumberFormat(locale, { maximumFractionDigits: 0 }).format(value);
}

/** Only addresses of the web: the news come from another server. */
export function webAddress(link: string): string | null {
  return /^https?:\/\//i.test(link) ? link : null;
}
