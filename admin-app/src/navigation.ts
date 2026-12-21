// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Main menu of the new backend: the menu of the classic backend (GET /v1/menu, filtered by the role), where entries
// with a page of the new backend lead to that page and only the others open the embedded Ext JS module (C1c).
// Pages of the new backend without an entry in the classic menu are placed next to the entry they belong to.
import { mdiAccountMultipleOutline, mdiChartBoxOutline, mdiCogOutline, mdiDotsHorizontalCircleOutline, mdiFileDocumentMultipleOutline, mdiHelpCircleOutline, mdiPackageVariantClosed } from '@mdi/js';
import type { MenuItem } from './api/types';
import { opensLegacyModule } from './legacy';
import { pluginPageRoute } from './modules';

/**
 * Ext JS module (controller and action of s_core_menu) => route of the page of the new backend that replaces it.
 * Only modules whose main task the new page covers; the new page links back to the classic module for the rest.
 * Not here, as their new page covers only a part: PluginManager/Index (installing, updating), CanceledOrder/Index
 * (the analysis), Config/Index (basic settings).
 */
export const CLASSIC_PAGES: ReadonlyArray<{ controller: string; action: string; route: string }> = [
  { controller: 'Article', action: 'Detail', route: 'article-new' },
  { controller: 'ArticleList', action: 'Index', route: 'articles' },
  { controller: 'Customer', action: 'Index', route: 'customers' },
  { controller: 'Customer', action: 'Detail', route: 'customer-new' },
  { controller: 'Customer', action: 'customer_stream', route: 'customer-streams' },
  { controller: 'Order', action: 'Index', route: 'orders' },
  // Import/export of the classic backend (only an advert for a plugin there) => import of articles; export is in the overview
  { controller: 'PluginManager', action: 'ImportExport', route: 'article-import' },
];

/** Page of the new backend without its own entry in the classic menu, shown after the entry it belongs to. */
export interface ExtraPage {
  route: string;
  /** i18n key of the label */
  label: string;
  /** Entries (controller and action) after which the page is placed, the first one found wins */
  after: ReadonlyArray<{ controller: string; action: string }>;
  /** Only for roles with admin rights */
  adminOnly?: boolean;
}

export const EXTRA_PAGES: readonly ExtraPage[] = [
  // Reached through "Inhalte > Import/Export" when the role sees that entry, otherwise placed in the article menu
  { route: 'article-import', label: 'importExport.nav', after: [{ controller: 'ArticleList', action: 'Index' }, { controller: 'Article', action: 'Detail' }] },
  { route: 'gpsr', label: 'gpsr.nav', after: [{ controller: 'ArticleList', action: 'Index' }, { controller: 'Supplier', action: 'Index' }] },
  { route: 'customer-streams', label: 'streams.nav', after: [{ controller: 'Customer', action: 'Index' }] },
  { route: 'cancelled-orders', label: 'cancelledOrders.nav', after: [{ controller: 'Order', action: 'Index' }, { controller: 'CanceledOrder', action: 'Index' }] },
  { route: 'datev-export', label: 'datev.nav', after: [{ controller: 'Order', action: 'Index' }] },
  { route: 'datev-settings', label: 'datev.navSettings', after: [{ controller: 'Payment', action: 'Index' }, { controller: 'Config', action: 'Index' }] },
  { route: 'plugins', label: 'plugins.nav', after: [{ controller: 'PluginManager', action: 'Index' }] },
  { route: 'plugin-config', label: 'pluginConfig.nav', after: [{ controller: 'PluginManager', action: 'Index' }] },
  { route: 'plugin-migration', label: 'migration.nav', after: [{ controller: 'PluginManager', action: 'Index' }], adminOnly: true },
  { route: 'integration-tokens', label: 'tokens.nav', after: [{ controller: 'UserManager', action: 'Index' }] },
];

/** Entry of the main menu of the new backend. */
export interface NavEntry {
  /** Unique key, e.g. "menu-2" or "page-gpsr" */
  key: string;
  label: string;
  /** Route of a page of the new backend */
  route: string | null;
  /** Id of the menu entry whose Ext JS module opens embedded (route "legacy") */
  legacyId: number | null;
  /** Shortcut of the classic backend, shown as a hint */
  shortcut: string | null;
  /** Icon (SVG path of @mdi/js) of a main entry, null for entries below */
  icon: string | null;
  children: NavEntry[];
}

/** Icons of the main entries of the classic menu by their controller (the sprites of Ext JS are not available here). */
const MAIN_ICONS: Readonly<Record<string, string>> = {
  Article: mdiPackageVariantClosed,
  Content: mdiFileDocumentMultipleOutline,
  Customer: mdiAccountMultipleOutline,
  ConfigurationMenu: mdiCogOutline,
  Marketing: mdiChartBoxOutline,
};

function sameModule(item: MenuItem, controller: string, action: string): boolean {
  return item.controller === controller && (item.action ?? '').toLowerCase() === action.toLowerCase();
}

/** Route of the page of the new backend for a classic menu entry, or null if it opens the Ext JS module. */
export function classicPageRoute(item: MenuItem): string | null {
  const page = CLASSIC_PAGES.find((entry) => sameModule(item, entry.controller, entry.action));
  return page?.route ?? pluginPageRoute(item);
}

/**
 * Builds the main menu: classic entries lead to the new page where there is one, otherwise to the embedded module;
 * categories without entries are left out. Extra pages follow the first entry of "after" the role can see; those
 * without such an entry are returned in "others" (as before, they were shown to every role).
 */
export function buildNavigation(
  menu: readonly MenuItem[],
  translate: (key: string) => string,
  options: { admin: boolean },
): { entries: NavEntry[]; others: NavEntry[] } {
  const reached = new Set<string>();

  function convert(items: readonly MenuItem[], depth: number): NavEntry[] {
    const result: NavEntry[] = [];
    for (const item of items) {
      const children = convert(item.children, depth + 1);
      const icon = depth === 0 ? mainIcon(item) : null;
      // The help menu of the classic backend has no label, only an icon
      const label = item.label.trim() !== '' ? item.label : translate('shell.help');
      if (item.children.length > 0) {
        if (children.length > 0) {
          result.push({ key: `menu-${item.id}`, label, route: null, legacyId: null, shortcut: null, icon, children });
        }
        continue;
      }
      const route = classicPageRoute(item);
      if (route !== null) {
        reached.add(route);
        result.push({ key: `menu-${item.id}`, label, route, legacyId: null, shortcut: item.shortcut, icon, children: [] });
      } else if (opensLegacyModule(item)) {
        result.push({ key: `menu-${item.id}`, label, route: null, legacyId: item.id, shortcut: item.shortcut, icon, children: [] });
      }
    }
    return result;
  }

  const entries = convert(menu, 0);
  const others: NavEntry[] = [];
  for (const page of EXTRA_PAGES) {
    if (reached.has(page.route) || (page.adminOnly === true && !options.admin)) {
      continue;
    }
    const entry: NavEntry = { key: `page-${page.route}`, label: translate(page.label), route: page.route, legacyId: null, shortcut: null, icon: null, children: [] };
    if (!insertAfter(entries, menu, page.after, entry)) {
      others.push(entry);
    }
    reached.add(page.route);
  }

  return { entries, others };
}

function mainIcon(item: MenuItem): string {
  if (item.controller !== null && Object.hasOwn(MAIN_ICONS, item.controller)) {
    return MAIN_ICONS[item.controller] ?? mdiDotsHorizontalCircleOutline;
  }
  // The help menu of the classic backend has no controller and no label
  return item.controller === null && item.label.trim() === '' ? mdiHelpCircleOutline : mdiDotsHorizontalCircleOutline;
}

/** Inserts the entry after the first of the anchors found; extra pages after the same anchor keep their order. */
function insertAfter(entries: NavEntry[], menu: readonly MenuItem[], anchors: ExtraPage['after'], entry: NavEntry): boolean {
  for (const anchor of anchors) {
    const item = findModule(menu, anchor.controller, anchor.action);
    if (item === null) {
      continue;
    }
    const place = findPlace(entries, `menu-${item.id}`);
    if (place === null) {
      continue;
    }
    let index = place.index + 1;
    while (index < place.list.length && place.list[index]?.key.startsWith('page-') === true) {
      index++;
    }
    place.list.splice(index, 0, entry);
    return true;
  }
  return false;
}

function findModule(items: readonly MenuItem[], controller: string, action: string): MenuItem | null {
  for (const item of items) {
    if (sameModule(item, controller, action)) {
      return item;
    }
    const child = findModule(item.children, controller, action);
    if (child !== null) {
      return child;
    }
  }
  return null;
}

function findPlace(list: NavEntry[], key: string): { list: NavEntry[]; index: number } | null {
  for (const [index, entry] of list.entries()) {
    if (entry.key === key) {
      return { list, index };
    }
    const inner = findPlace(entry.children, key);
    if (inner !== null) {
      return inner;
    }
  }
  return null;
}
