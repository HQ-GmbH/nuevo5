// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Main menu of the new backend: the menu of the classic backend (GET /v1/menu, filtered by the role), where entries
// with a page of the new backend lead to that page and only the others open the embedded Ext JS module (C1c).
// Pages of the new backend without an entry in the classic menu are placed next to the entry they belong to.
// Which pages there are is declared by the modules (modules.ts, features/<module>/module.ts).
import { mdiAccountMultipleOutline, mdiChartBoxOutline, mdiCogOutline, mdiDotsHorizontalCircleOutline, mdiFileDocumentMultipleOutline, mdiHelpCircleOutline, mdiPackageVariantClosed } from '@mdi/js';
import type { MenuItem } from './api/types/common';
import { opensLegacyModule } from './legacy';
import { type AdminModule, type ClassicPage, type ExtraPage, MODULES } from './modules';

/** Pages of the modules for the menu, as declared in their module.ts. */
export interface MenuPages {
  classicPages: readonly ClassicPage[];
  extraPages: readonly ExtraPage[];
  /** Page for the entries of the content types, whose controllers are not known in advance */
  contentTypePage?: string | null;
}

/** Collects the menu pages of the modules; extra pages by "order", independent of the order of the modules. */
export function menuPages(modules: readonly AdminModule[] = MODULES): MenuPages {
  return {
    classicPages: modules.flatMap((module) => module.classicPages ?? []),
    extraPages: modules.flatMap((module) => module.extraPages ?? []).sort((a, b) => a.order - b.order || (a.route < b.route ? -1 : 1)),
    contentTypePage: modules.find((module) => module.contentTypePage !== undefined)?.contentTypePage ?? null,
  };
}

/** Entry of the main menu of the new backend. */
export interface NavEntry {
  /** Unique key, e.g. "menu-2" or "page-gpsr" */
  key: string;
  label: string;
  /** Route of a page of the new backend */
  route: string | null;
  /** Parameters of the route, only for the entries of the content types */
  params?: Record<string, string>;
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

/** Declared page for a classic menu entry; a page for exactly this action comes before one for the whole controller. */
function classicPage(item: MenuItem, pages: readonly ClassicPage[]): ClassicPage | null {
  return pages.find((page) => page.action !== undefined && sameModule(item, page.controller, page.action))
    ?? pages.find((page) => page.action === undefined && page.controller === item.controller)
    ?? null;
}

/** Route of the page of the new backend for a classic menu entry, or null if it opens the Ext JS module. */
export function classicPageRoute(item: MenuItem, pages: readonly ClassicPage[] = menuPages().classicPages): string | null {
  const page = classicPage(item, pages);
  return page !== null && page.preview !== true ? page.route : null;
}

/**
 * Builds the main menu: classic entries lead to the new page where there is one, otherwise to the embedded module;
 * categories without entries are left out. A preview page follows its classic entry, which stays. Extra pages follow the
 * first entry of "after" the role can see; those without such an entry are returned in "others" (as before, they were
 * shown to every role).
 */
export function buildNavigation(
  menu: readonly MenuItem[],
  translate: (key: string, values?: Record<string, unknown>) => string,
  options: { admin: boolean },
  pages: MenuPages = menuPages(),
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
      const contentType = item.contentType ?? null;
      if (contentType !== null && pages.contentTypePage) {
        result.push({ key: `menu-${item.id}`, label, route: pages.contentTypePage, params: { name: contentType }, legacyId: null, shortcut: item.shortcut, icon, children: [] });
        continue;
      }
      const page = classicPage(item, pages.classicPages);
      if (page !== null && page.preview !== true) {
        reached.add(page.route);
        result.push({ key: `menu-${item.id}`, label, route: page.route, legacyId: null, shortcut: item.shortcut, icon, children: [] });
      } else if (opensLegacyModule(item)) {
        result.push({ key: `menu-${item.id}`, label, route: null, legacyId: item.id, shortcut: item.shortcut, icon, children: [] });
      }
      if (page?.preview === true && !reached.has(page.route)) {
        reached.add(page.route);
        result.push(pageEntry(page.route, translate('shell.previewPage', { label })));
      }
    }
    return result;
  }

  const entries = convert(menu, 0);
  const others: NavEntry[] = [];
  for (const page of pages.extraPages) {
    if (reached.has(page.route) || (page.adminOnly === true && !options.admin)) {
      continue;
    }
    const entry = pageEntry(page.route, translate(page.label));
    if (!insertAfter(entries, menu, page.after, entry)) {
      others.push(entry);
    }
    reached.add(page.route);
  }

  return { entries, others };
}

/** Entry of a page of the new backend without its own entry in the classic menu. */
function pageEntry(route: string, label: string): NavEntry {
  return { key: `page-${route}`, label, route, legacyId: null, shortcut: null, icon: null, children: [] };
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
