// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Main menu of the new backend: areas with their entries. Which entries a role sees comes from the classic menu
// (GET /v1/menu, filtered by the role) and from the rights of pages without a classic entry. Where an entry stands comes
// from the modules (navPages in features/<module>/module.ts) and, for the modules of the core without a page of the new
// backend, from CORE_PLACES. Entries of plugins follow the entry they hang below into its area
// (docs/BACKEND-ARCHITEKTUR.md, "Hauptmenü"). Pages that plugins add with the plugin SDK come from extensions/registry.ts.
import type { MenuItem } from './api/types/common';
import { extensionPages } from './extensions/registry';
import { extensions } from './extensions/state';
import type { ExtensionPage } from './extensions/types';
import { findMenuItemByController, opensLegacyModule } from './legacy';
import { type AdminModule, type AreaId, type ClassicPage, MODULES, type NavPage, type SettingsGroup } from './modules';

export const AREAS: readonly AreaId[] = ['orders', 'articles', 'customers', 'content', 'marketing', 'reports', 'settings'];
export const MENU_GROUPS: readonly SettingsGroup[] = ['shop', 'sales', 'plugins', 'system'];
export const OVERVIEW_GROUPS: readonly SettingsGroup[] = ['shop', 'sales', 'documents', 'access', 'plugins', 'system'];

/** From this number of plugins on, their main entries share one area. */
const MANY_PLUGIN_AREAS = 3;

/** Entry of the main menu. */
export interface NavEntry {
  /** Unique and stable, also for the favourites: name of the page, "classic-<name>" or "menu-<id>" */
  key: string;
  label: string;
  /** One line about what it is for, null for entries of plugins */
  hint: string | null;
  /** Place or name in the classic backend, if it has changed */
  was: string | null;
  /** Names of the classic menu, so that the search finds the entry by them */
  aliases: string[];
  /** Page of the new backend */
  route: string | null;
  /** Parameters and address of the page, only for the entries of the content types */
  params?: Record<string, string>;
  path?: string;
  /** Id of the entry of the classic menu */
  menuId: number | null;
  /** Shortcut of the classic backend, e.g. "STRG + ALT + N" */
  shortcut: string | null;
  /** In the menu; false: only on the page "all settings" and in the search */
  listed: boolean;
  /** Group on the page "all settings" */
  overview: SettingsGroup | null;
}

/** Entries with an optional heading. */
export interface NavSection {
  key: string;
  label: string | null;
  entries: NavEntry[];
}

/** Main area: button of the bar at the side with the list beside it. */
export interface NavArea {
  id: AreaId | 'more' | `plugin-${string}`;
  label: string;
  /** Heading of the list */
  title: string;
  sections: NavSection[];
}

/** Area of a plugin whose name is known. */
export function pluginAreaId(plugin: string): `plugin-${string}` {
  return `plugin-${plugin}`;
}

export interface Navigation {
  areas: NavArea[];
  /** Entries that plugins have put into the help menu */
  help: NavEntry[];
}

export type Translate = (key: string, values?: Record<string, unknown>) => string;

/** What the menu needs of the modules. */
export interface MenuPages {
  classicPages: readonly ClassicPage[];
  navPages: readonly NavPage[];
  /** Page for the entries of the content types, whose controllers are not known in advance; $path has the placeholder ":name" */
  contentTypePage?: { route: string; path: string } | null;
  /** Pages of plugins (extensions/registry.ts) */
  extensionPages?: readonly ExtensionPage[];
}

export function menuPages(modules: readonly AdminModule[] = MODULES): MenuPages {
  const typePage = modules.flatMap((module) => module.routes.filter((page) => page.name === module.contentTypePage))[0];

  return {
    classicPages: modules.flatMap((module) => module.classicPages ?? []),
    navPages: modules.flatMap((module) => module.navPages ?? []),
    contentTypePage: typePage !== undefined ? { route: typePage.name, path: typePage.path.replace(/:name(?:\([^)]*\))?/, ':name') } : null,
    extensionPages: extensionPages(),
  };
}

/** Area of the main entries of the classic menu, by their controller. */
const MAIN_AREAS: Readonly<Record<string, AreaId>> = {
  Article: 'articles', Content: 'content', Customer: 'customers', ConfigurationMenu: 'settings', Marketing: 'marketing', AnalysisMenu: 'reports',
};

/** Place of a module of the core that has no page of the new backend (yet). Texts: "nav.core.<name>". */
export interface CorePlace {
  controller: string;
  /** Omitted for an entry that only holds others: its entries get the heading "nav.core.<name>.label" */
  action?: string;
  name: string;
  area: AreaId;
  group?: SettingsGroup;
  overview?: SettingsGroup;
  order: number;
}

export const CORE_PLACES: readonly CorePlace[] = [
  { controller: 'Payments', name: 'payments', area: 'orders', order: 50 },
  { controller: 'Emotion', action: 'Index', name: 'emotions', area: 'marketing', order: 10 },
  { controller: 'Config', action: 'Index', name: 'settings', area: 'settings', group: 'shop', order: 10 },
];

/** Entries of the classic menu that are actions or help and have their place in the header (layouts/ShellLayout.vue). */
const IN_HEADER: ReadonlyArray<readonly [controller: string, action: string | null]> = [
  ['Performance', 'Config'], ['AboutShopware', 'Index'], ['ShortCutMenu', 'Index'], ['Feedback', 'Index'], ['Onlinehelp', null], ['Forum', null],
];

function sameModule(item: MenuItem, controller: string, action: string | null | undefined): boolean {
  return item.controller === controller && (item.action ?? '').toLowerCase() === (action ?? '').toLowerCase();
}

/** Declared page for a classic menu entry; a page for exactly this action comes before one for the whole controller. */
function classicPage(item: MenuItem, pages: readonly ClassicPage[]): ClassicPage | null {
  return pages.find((page) => page.action !== undefined && sameModule(item, page.controller, page.action))
    ?? pages.find((page) => page.action === undefined && page.controller === item.controller)
    ?? null;
}

/**
 * Pages for a plugin whose entry is not in the menu: it is not active, or the user has no right to it. Only this menu
 * knows, as these pages belong to the backend itself and stay registered.
 */
export function absentPluginPages(menu: readonly MenuItem[], pages: readonly ClassicPage[] = menuPages().classicPages): string[] {
  return pages.filter((page) => page.action === undefined && findMenuItemByController(menu, page.controller) === null).map((page) => page.route);
}

/** Page a plugin declares for an entry of its own in the classic menu ("replaces"). */
function replacement(item: MenuItem, pages: readonly ExtensionPage[]): ExtensionPage | null {
  return pages.find((page) => page.replaces !== null && !!item.plugin && page.owner.plugin === item.plugin && page.replaces.controller === item.controller
    && (page.replaces.action === undefined || sameModule(item, page.replaces.controller, page.replaces.action))) ?? null;
}

/** Route of the page of the new backend for a classic menu entry, or null if it opens the Ext JS module. */
export function classicPageRoute(item: MenuItem, pages: readonly ClassicPage[] = menuPages().classicPages): string | null {
  const own = replacement(item, extensionPages());
  if (own !== null && (own.rights === null || extensions.canAny(own.rights))) {
    return own.route;
  }
  const page = classicPage(item, pages);
  return page !== null && page.preview !== true ? page.route : null;
}

interface Placed {
  area: AreaId;
  group: SettingsGroup | null;
  order: number;
  /** Heading of a group that comes from a plugin or a container */
  heading: { key: string; label: string } | null;
  entry: NavEntry;
}

/** Where the entries below the current one belong. */
interface Context {
  area: AreaId | 'help' | null;
  heading: Placed['heading'];
  path: string[];
}

/** After the entries of the core, in the order of the menu */
const PLUGIN_ORDER = 1000;

/** Builds the areas. Without an entry the role can see, an area, group or page is left out. */
export function buildNavigation(
  menu: readonly MenuItem[],
  translate: Translate,
  role: { admin: boolean; canAny: (rights: ReadonlyArray<readonly [string, string]>) => boolean },
  pages: MenuPages = menuPages(),
): Navigation {
  const placed: Placed[] = [];
  const help: NavEntry[] = [];
  /** Main entries of plugins by the name of the plugin */
  const own = new Map<string, NavArea>();
  const reached = new Set<string>();

  const text = (key: string): string | null => {
    const value = translate(key);
    return value === key ? null : value;
  };
  const entry = (key: string, texts: string | null, values: Partial<NavEntry>): NavEntry => ({
    key,
    label: (texts !== null ? text(`${texts}.label`) : null) ?? values.label ?? key,
    hint: texts !== null ? text(`${texts}.hint`) : null,
    was: texts !== null ? text(`${texts}.was`) : null,
    aliases: values.aliases ?? [],
    route: values.route ?? null,
    menuId: values.menuId ?? null,
    shortcut: values.shortcut ?? null,
    listed: values.listed ?? true,
    overview: values.overview ?? null,
    ...(values.params !== undefined ? { params: values.params, path: values.path } : {}),
  });

  /** Entry of a content type: page for its entries. */
  const typeEntry = (item: MenuItem, path: readonly string[]): NavEntry | null => {
    const name = item.contentType ?? '';
    const page = pages.contentTypePage ?? null;

    return name === '' || page === null ? null : entry(`menu-${item.id}`, null, {
      route: page.route, params: { name }, path: page.path.replace(':name', name), menuId: item.id, label: item.label, shortcut: item.shortcut, aliases: [[...path, item.label].join(' › ')],
    });
  };

  function addPage(page: NavPage, item: MenuItem | null, path: readonly string[]): void {
    if (reached.has(page.route)) {
      return;
    }
    reached.add(page.route);
    placed.push({
      area: page.area,
      group: page.group ?? null,
      order: page.order,
      heading: null,
      entry: entry(page.route, `nav.pages.${page.route}`, {
        route: page.route, menuId: item?.id ?? null, label: item?.label, shortcut: item?.shortcut, listed: page.listed !== false,
        overview: page.overview ?? page.group ?? null, aliases: item !== null ? [[...path, item.label].join(' › ')] : [],
      }),
    });
  }

  const mayOpen = (page: ExtensionPage): boolean => page.rights === null || role.canAny(page.rights);
  const pageOf = (item: MenuItem): ExtensionPage | null => {
    const page = replacement(item, pages.extensionPages ?? []);
    return page !== null && mayOpen(page) ? page : null;
  };

  /** Entry for a page of a plugin; $item: the classic entry it replaces. Null if the page already has one. */
  function extensionEntry(page: ExtensionPage, item: MenuItem | null, path: readonly string[]): NavEntry | null {
    if (reached.has(page.route)) {
      return null;
    }
    reached.add(page.route);
    const label = page.menu?.label ?? page.title;
    const classic = item !== null ? { menuId: item.id, shortcut: item.shortcut, aliases: [[...path, item.label].join(' › ')] } : {};

    return {
      ...entry(page.route, null, { ...classic, route: page.route }),
      // a page without a place of its own takes the place and the name of the classic entry
      label: page.menu === null && item !== null ? item.label : translate(label.key, label.values),
      hint: page.menu?.hint ? translate(page.menu.hint.key, page.menu.hint.values) : null,
    };
  }

  function addExtension(page: ExtensionPage, item: MenuItem | null, context: Pick<Context, 'path'> & Partial<Context>): void {
    const area = page.menu?.area ?? context.area ?? null;
    if (area === null) {
      return;
    }
    const known = extensionEntry(page, item, context.path);
    if (known === null) {
      return;
    }
    if (area === 'own') {
      const id = pluginAreaId(page.owner.plugin);
      const pluginArea = own.get(id) ?? { id, label: page.owner.label, title: page.owner.label, sections: [] };
      const key = `ext-${page.owner.prefix}`;
      const section = pluginArea.sections.find((candidate) => candidate.key === key);
      if (section === undefined) {
        // the pages of the new backend first, under the name of the plugin
        own.set(id, { ...pluginArea, label: page.owner.label, title: page.owner.label, sections: [{ key, label: null, entries: [known] }, ...pluginArea.sections] });
      } else {
        section.entries.push(known);
      }
    } else if (area === 'help') {
      help.push(known);
    } else {
      const group = area === 'settings' ? 'plugins' : null;
      placed.push({ area, group, order: PLUGIN_ORDER + (page.menu?.order ?? 0), heading: page.menu === null ? context.heading ?? null : null, entry: { ...known, overview: group } });
    }
  }

  function addClassic(item: MenuItem, context: Context): void {
    const aliases = [[...context.path, item.label].join(' › ')];
    const base = { menuId: item.id, label: item.label, shortcut: item.shortcut, aliases };
    const place = CORE_PLACES.find((candidate) => candidate.action !== undefined && sameModule(item, candidate.controller, candidate.action));
    if (place !== undefined) {
      const group = place.group ?? null;
      placed.push({ area: place.area, group, order: place.order, heading: null, entry: entry(`classic-${place.name}`, `nav.core.${place.name}`, { ...base, overview: place.overview ?? group }) });
      return;
    }
    const known = typeEntry(item, context.path) ?? entry(`menu-${item.id}`, null, base);
    if (context.area === 'help') {
      help.push(known);
    } else if (context.area !== null) {
      const group = context.area === 'settings' ? 'plugins' : null;
      placed.push({ area: context.area, group, order: PLUGIN_ORDER, heading: context.heading, entry: { ...known, overview: group } });
    }
  }

  /** The classic entry itself, without those below it. */
  function addItem(item: MenuItem, context: Context): void {
    if (IN_HEADER.some(([controller, action]) => sameModule(item, controller, action))) {
      return;
    }
    const extension = pageOf(item);
    if (extension !== null) {
      addExtension(extension, item, context);
      return;
    }
    const page = classicPage(item, pages.classicPages);
    const place = page !== null ? pages.navPages.find((candidate) => candidate.route === page.route) : undefined;
    if (page !== null && place !== undefined && (place.adminOnly !== true || role.admin)) {
      addPage(place, item, context.path);
      if (page.preview !== true) {
        return;
      }
      if (opensLegacyModule(item) && !CORE_PLACES.some((candidate) => sameModule(item, candidate.controller, candidate.action))) {
        // the classic module stays reachable while its page is a preview
        placed.push({
          area: place.area, group: place.group ?? null, order: place.order + 1, heading: null,
          entry: { ...entry(`menu-${item.id}`, null, { menuId: item.id, listed: place.listed !== false, overview: place.overview ?? place.group ?? null }), label: translate('nav.classic', { label: item.label }) },
        });
        return;
      }
    }
    if (opensLegacyModule(item)) {
      addClassic(item, context);
    }
  }

  /** Area and heading for the entries below the given one. */
  function below(item: MenuItem, context: Context, depth: number): Context {
    const path = item.label.trim() !== '' ? [...context.path, item.label] : context.path;
    if (depth === 0 && item.controller === null && item.label.trim() === '') {
      return { area: 'help', heading: null, path };
    }
    const main = item.controller !== null && item.action === null && Object.hasOwn(MAIN_AREAS, item.controller) ? MAIN_AREAS[item.controller] : undefined;
    if (main !== undefined) {
      return { area: main, heading: null, path };
    }
    const container = CORE_PLACES.find((candidate) => candidate.action === undefined && candidate.controller === item.controller && item.action === null);
    if (container !== undefined) {
      return { area: container.area, heading: { key: container.name, label: translate(`nav.core.${container.name}.label`) }, path };
    }
    // plugins hang entries below entries of the core: they follow these into their area
    const page = classicPage(item, pages.classicPages);
    const area = pages.navPages.find((candidate) => candidate.route === page?.route)?.area
      ?? CORE_PLACES.find((candidate) => candidate.action !== undefined && sameModule(item, candidate.controller, candidate.action))?.area;
    if (area !== undefined) {
      return { area, heading: null, path };
    }
    // containers of the core in the settings and the help have no heading of their own, those of plugins have
    const grouped = depth > 0 && context.area !== 'help' && !['Performance', 'MailManagement', 'Mail'].includes(item.controller ?? '');
    return { area: context.area, heading: grouped ? { key: `menu-${item.id}`, label: item.label } : context.heading, path };
  }

  function walk(items: readonly MenuItem[], context: Context, depth: number): void {
    for (const item of items) {
      addItem(item, context);
      walk(item.children, below(item, context, depth), depth + 1);
    }
  }

  /** Main entry of a plugin with everything below it, in the order of the menu. Several of one plugin share an area. */
  function pluginArea(item: MenuItem): void {
    const entries: NavEntry[] = [];
    const collect = (items: readonly MenuItem[], path: string[]): void => {
      for (const child of items) {
        const extension = pageOf(child);
        const page = classicPage(child, pages.classicPages);
        const place = pages.navPages.find((candidate) => candidate.route === page?.route);
        if (extension !== null && extension.menu !== null) {
          addExtension(extension, child, { path });
        } else if (extension !== null) {
          entries.push(...[extensionEntry(extension, child, path)].filter((known) => known !== null));
        } else if (page !== null && place !== undefined) {
          addPage(place, child, path);
        } else if (typeEntry(child, path) !== null) {
          entries.push(typeEntry(child, path)!);
        } else if (opensLegacyModule(child)) {
          entries.push(entry(`menu-${child.id}`, null, { menuId: child.id, label: child.label, shortcut: child.shortcut, aliases: [[...path, child.label].join(' › ')] }));
        }
        collect(child.children, [...path, child.label]);
      }
    };
    collect([item], []);

    if (entries.length === 0) {
      return;
    }
    const id = item.plugin ? pluginAreaId(item.plugin) : `plugin-${item.id}` as const;
    const known = own.get(id);
    const section: NavSection = { key: `menu-${item.id}`, label: known === undefined ? null : item.label, entries };
    own.set(id, known === undefined ? { id, label: item.label, title: item.label, sections: [section] } : { ...known, sections: [...known.sections, section] });
  }

  for (const item of menu) {
    const context = below(item, { area: null, heading: null, path: [] }, 0);
    if (context.area === null) {
      pluginArea(item);
    } else {
      addItem(item, { ...context, path: [] });
      walk(item.children, context, 1);
    }
  }
  for (const page of pages.navPages) {
    if ((page.adminOnly !== true || role.admin) && (page.adminOnly === true ? page.rights === undefined || role.canAny(page.rights) : page.rights !== undefined && role.canAny(page.rights))) {
      addPage(page, null, []);
    }
  }
  for (const page of [...pages.extensionPages ?? []].sort((a, b) => (a.menu?.order ?? 0) - (b.menu?.order ?? 0))) {
    if (page.menu !== null && mayOpen(page)) {
      addExtension(page, null, { path: [] });
    }
  }
  // the page of all settings serves everybody who has at least one of them
  const overview = pages.navPages.find((page) => page.route === 'settings');
  if (overview !== undefined && placed.some((item) => item.area === 'settings')) {
    addPage(overview, null, []);
  }

  const areas = AREAS.map((id): NavArea => ({
    id, label: translate(`nav.areas.${id}`), title: translate(`nav.areas.${id}`), sections: sections(placed.filter((item) => item.area === id), translate),
  }));
  return { areas: [...areas.filter((area) => area.sections.length > 0), ...pluginAreas([...own.values()], translate)], help };
}

/** Sorted entries: those without heading, then the groups of the settings, then the groups of containers and plugins. */
function sections(items: readonly Placed[], translate: Translate): NavSection[] {
  const sorted = items.map((item, index) => ({ ...item, index })).sort((a, b) => a.order - b.order || a.index - b.index);
  const result = new Map<string, NavSection>();
  const section = (key: string, label: string | null): NavSection => {
    const found = result.get(key) ?? { key, label, entries: [] };
    result.set(key, found);
    return found;
  };
  for (const item of sorted.filter((candidate) => candidate.group === null && candidate.heading === null)) {
    section('main', null).entries.push(item.entry);
  }
  for (const group of OVERVIEW_GROUPS) {
    for (const item of sorted.filter((candidate) => candidate.group === group && candidate.heading === null)) {
      section(group, translate(`nav.groups.${group}`)).entries.push(item.entry);
    }
  }
  for (const item of sorted) {
    if (item.heading !== null) {
      section(item.heading.key, item.heading.label).entries.push(item.entry);
    }
  }

  return [...result.values()];
}

/** One or two main entries of plugins stand alone, more share the area "more". */
function pluginAreas(areas: NavArea[], translate: Translate): NavArea[] {
  if (areas.length < MANY_PLUGIN_AREAS) {
    return areas;
  }

  return [{
    id: 'more',
    label: translate('nav.areas.more'),
    title: translate('nav.moreTitle'),
    sections: areas.map((area) => ({ key: area.sections[0]?.key ?? area.id, label: translate('nav.pluginGroup', { label: area.label }), entries: allEntries([area]) })),
  }];
}

export function allEntries(areas: readonly NavArea[]): NavEntry[] {
  return areas.flatMap((area) => area.sections.flatMap((section) => section.entries));
}

/** Entries of an area that the menu shows, without empty sections. */
export function listedSections(area: NavArea): NavSection[] {
  return area.sections.map((section) => ({ ...section, entries: section.entries.filter((entry) => entry.listed) })).filter((section) => section.entries.length > 0);
}

/** Link of an entry. */
export function entryRoute(entry: Pick<NavEntry, 'route' | 'menuId' | 'params'>): { name: string; params?: Record<string, string> } {
  return entry.route !== null ? { name: entry.route, ...(entry.params !== undefined ? { params: entry.params } : {}) } : { name: 'legacy', params: { id: String(entry.menuId) } };
}

/**
 * Entry the current page belongs to: the page itself, the module of the classic menu, otherwise the entry with the
 * longest path the address starts with (/orders/5: /orders), at last the first page of the same module.
 */
export function activeEntry(
  areas: readonly NavArea[],
  route: { name: unknown; path: string; menuId: number | null; module?: string },
  modules: ReadonlyArray<AdminModule & { name: string }> = MODULES,
): { area: NavArea; entry: NavEntry } | null {
  const extended = extensionPages().map((page) => ({ name: page.route, path: page.path, plugin: page.owner.plugin }));
  const plugin = extended.find((page) => page.name === route.name)?.plugin;
  const paths = new Map([...modules.flatMap((module) => module.routes), ...extended].map((page) => [page.name, page.path.replace(/\/:.*$/, '')] as const));
  const siblings = new Set((plugin !== undefined ? extended.filter((page) => page.plugin === plugin) : modules.find((module) => module.name === route.module)?.routes ?? []).map((page) => page.name));
  let best: { area: NavArea; entry: NavEntry; score: number } | null = null;
  for (const area of areas) {
    for (const entry of area.sections.flatMap((section) => section.entries)) {
      let score = 0;
      if (route.menuId !== null) {
        score = entry.menuId === route.menuId ? (entry.route === null ? 1002 : 1001) : 0;
      } else if (entry.route !== null) {
        // entries of content types share one page: only the address tells them apart
        const path = entry.path ?? paths.get(entry.route);
        score = entry.path === undefined && entry.route === route.name ? 1000
          : path !== undefined && (route.path === path || route.path.startsWith(`${path}/`)) ? 1 + path.length
            : entry.path === undefined && siblings.has(entry.route) ? 1 : 0;
      }
      if (score > (best?.score ?? 0)) {
        best = { area, entry, score };
      }
    }
  }

  return best;
}
