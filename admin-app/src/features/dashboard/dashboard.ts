// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Start page: which tiles in which order, and where they lead.
import type { RouteLocationRaw } from 'vue-router';
import { ApiError, type AdminApiClient } from '../../api/client';
import type { MenuItem } from '../../api/types/common';
import type { DashboardTask, DashboardTile, HomeSettings } from '../../api/types/dashboard';
import { linkTarget, menuTarget } from '../../backendLink';

const SETTINGS_PATH = '/user-settings/nuevo5.home';

/** Tile with the choice of the user */
export interface ChosenTile extends DashboardTile {
  shown: boolean;
}

/**
 * The stored choice, or null for the default. The server checks the value as well; an older one or one that somebody has
 * changed by hand must not break the page.
 */
export function parseHomeSettings(value: unknown): HomeSettings | null {
  const tiles = (value as { tiles?: unknown } | null | undefined)?.tiles;
  if (!Array.isArray(tiles)) {
    return null;
  }
  const result = new Map<string, boolean>();
  for (const tile of tiles as unknown[]) {
    const { name, visible } = (tile ?? {}) as { name?: unknown; visible?: unknown };
    if (typeof name !== 'string' || typeof visible !== 'boolean') {
      return null;
    }
    result.set(name, result.get(name) ?? visible);
  }

  return result.size > 0 ? { tiles: [...result].map(([name, visible]) => ({ name, visible })) } : null;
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
export function arrangeTiles(tiles: readonly DashboardTile[], settings: HomeSettings | null): ChosenTile[] {
  const defaults = tiles.map((tile): ChosenTile => ({ ...tile, shown: tile.visible }));
  const stored = (settings?.tiles ?? []).flatMap(({ name, visible }) => {
    const tile = tiles.find((entry) => entry.name === name);
    return tile ? [{ ...tile, shown: visible }] : [];
  });

  return insertMissing(stored, defaults);
}

/** What is stored: tiles the role does not see at the moment keep their place, e.g. of a plugin that is switched off. */
export function settingsOf(tiles: readonly ChosenTile[], before: HomeSettings | null): HomeSettings {
  return { tiles: insertMissing(tiles.map(({ name, shown }) => ({ name, visible: shown })), before?.tiles ?? []) };
}

/** $settingsError: the own choice could not be read. The start page shows the default then, but it must not be saved over the choice. */
export async function loadHome(api: AdminApiClient): Promise<{ tiles: ChosenTile[]; defaults: DashboardTile[]; settings: HomeSettings | null; settingsError: unknown }> {
  let settingsError: unknown = null;
  const [{ tiles }, settings] = await Promise.all([
    api.get<{ tiles: DashboardTile[] }>('/dashboard'),
    // Without the own choice the page still works
    api.get<{ value: unknown }>(SETTINGS_PATH).then(({ value }) => parseHomeSettings(value)).catch((error: unknown) => {
      // 404: the server does not know the setting, so there is no choice to lose
      settingsError = error instanceof ApiError && error.status === 404 ? null : error;
      return null;
    }),
  ]);

  return { tiles: arrangeTiles(tiles, settings), defaults: tiles, settings, settingsError };
}

export async function saveHome(api: AdminApiClient, settings: HomeSettings): Promise<void> {
  await api.put(SETTINGS_PATH, { value: settings });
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
    sales: () => menuTarget(menu, 'Analytics') ?? menuTarget(menu, 'Overview'),
    last: () => (can('order', 'read') ? { name: 'orders' } : null),
    online: () => (can('customer', 'read') ? { name: 'customers' } : null),
    reviews: () => menuTarget(menu, 'Vote'),
    oss: () => (can('datev', 'read') ? { name: 'datev-export' } : null),
  };
  const target = Object.hasOwn(targets, name) ? targets[name]!() : null;

  return target !== null ? { label: `dashboard.link.${name}`, to: target } : null;
}

const TASKS: Readonly<Record<string, (menu: readonly MenuItem[], can: Can) => RouteLocationRaw | null>> = {
  'ship-orders': () => ({ name: 'orders', query: { orderStatus: '5', paymentStatus: '12' } }),
  'clarify-orders': () => ({ name: 'orders', query: { orderStatus: '8' } }),
  withdrawals: () => ({ name: 'orders', query: { openWithdrawal: '1' } }),
  'low-stock': () => ({ name: 'articles', query: { lowStock: '1' } }),
  reviews: (menu) => menuTarget(menu, 'Vote'),
  'merchant-requests': (_menu, can) => (can('customer', 'read') ? { name: 'customers', query: { merchantRequests: '1' } } : null),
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
