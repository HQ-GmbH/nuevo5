// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Global search (components/GlobalSearch.vue): pages of the menu and functions are found here, records and settings by
// the server (GET /v1/search).
import type { RouteLocationRaw } from 'vue-router';
import type { MenuItem } from './api/types/common';
import type { ArticleHit, CustomerHit, OrderHit, PluginHit, SearchGroup, SettingsHit } from './api/types/dashboard';
import { linkTarget } from './backendLink';
import { entryTarget } from './features/settings/settings';
import { formatMoney, formatNumber } from './format';
import { classicPageRoute } from './navigation';

/** Shorter texts find nothing on the server */
export const MIN_LENGTH = 2;
const MAX_PAGES = 6;

type Translate = (key: string, values?: Record<string, unknown>) => string;

/** Entry of the main menu as the search needs it (NavEntry of navigation.ts) */
export interface SearchNavEntry {
  key: string;
  label: string;
  route: string | null;
  legacyId: number | null;
  shortcut: string | null;
  children: SearchNavEntry[];
}

export interface SearchHit {
  /** Unique within all hits */
  key: string;
  label: string;
  /** Second line: where it is, or what describes the record */
  place: string;
  /** Path in the menu of the classic backend, if it differs */
  before?: string;
  shortcut?: string | null;
  plugin?: string | null;
  to?: RouteLocationRaw;
  /** Function instead of a page */
  run?: () => void;
}

export interface HitGroup {
  name: string;
  hits: SearchHit[];
  failed: boolean;
}

export interface SearchPage extends SearchHit {
  to: RouteLocationRaw;
  /** Text the words are looked up in */
  text: string;
}

export interface SearchFunction extends SearchHit {
  rights: ReadonlyArray<readonly [string, string]>;
  text: string;
}

const SEPARATOR = ' › ';

function fold(text: string): string {
  return text.toLocaleLowerCase('de').normalize('NFD').replace(/\p{Diacritic}/gu, '').replace(/ß/g, 'ss');
}

/** Paths of the classic menu, by the key of the entry in the main menu and by the route of the new page */
function classicPaths(menu: readonly MenuItem[], help: string): Map<string, string> {
  const paths = new Map<string, string>();
  const visit = (items: readonly MenuItem[], parents: readonly string[]): void => {
    for (const item of items) {
      const path = [...parents, item.label.trim() !== '' ? item.label : help];
      if (item.children.length > 0) {
        visit(item.children, path);
        continue;
      }
      const route = classicPageRoute(item);
      paths.set(`menu-${item.id}`, path.join(SEPARATOR));
      if (route !== null && !paths.has(route)) {
        paths.set(route, path.join(SEPARATOR));
      }
    }
  };
  visit(menu, []);

  return paths;
}

/** All pages of the main menu with their place in it and their place in the classic menu. */
export function searchPages(entries: readonly SearchNavEntry[], menu: readonly MenuItem[], help = ''): SearchPage[] {
  const before = classicPaths(menu, help);
  const pages = new Map<string, SearchPage>();
  const visit = (list: readonly SearchNavEntry[], parents: readonly string[]): void => {
    for (const entry of list) {
      const place = parents.join(SEPARATOR);
      const to: RouteLocationRaw | null = entry.route !== null ? { name: entry.route } : entry.legacyId !== null ? { name: 'legacy', params: { id: String(entry.legacyId) } } : null;
      const target = entry.route ?? `legacy-${entry.legacyId}`;
      if (to !== null && !pages.has(target)) {
        const classic = before.get(entry.key) ?? (entry.route !== null ? before.get(entry.route) : undefined);
        const path = [...parents, entry.label].join(SEPARATOR);
        pages.set(target, {
          key: `page-${target}`,
          label: entry.label,
          place,
          ...(classic !== undefined && classic !== path ? { before: classic } : {}),
          shortcut: entry.shortcut,
          to,
          text: fold(`${path} ${classic ?? ''}`),
        });
      }
      visit(entry.children, [...parents, entry.label]);
    }
  };
  visit(entries, []);

  return [...pages.values()];
}

/** Entries that contain every word; those that start with the text come first, then those with it in their name. */
export function matchTexts<T extends { label: string; text: string }>(items: readonly T[], term: string, limit = MAX_PAGES): T[] {
  const text = fold(term.trim());
  const words = text.split(/\s+/).filter((word) => word !== '');
  if (words.length === 0) {
    return [];
  }
  const rank = (item: T): number => {
    const label = fold(item.label);
    return label.startsWith(text) ? 0 : words.every((word) => label.includes(word)) ? 1 : 2;
  };

  return items.filter((item) => words.every((word) => item.text.includes(word)))
    .map((item, index) => ({ item, index, rank: rank(item) }))
    .sort((a, b) => a.rank - b.rank || a.index - b.index)
    .slice(0, limit)
    .map(({ item }) => item);
}

/** Text a function is found by: its label and further words from the texts */
export function functionText(label: string, words: string): string {
  return fold(`${label} ${words}`);
}

interface Context {
  t: Translate;
  locale: string;
  menu: readonly MenuItem[];
  hasRoute: (name: string) => boolean;
}

/** Hits of the server as entries of the list. */
export function serverHits(group: SearchGroup, { t, locale, menu, hasRoute }: Context): SearchHit[] {
  if (group.plugin !== null) {
    return (group.items as unknown as PluginHit[]).flatMap((item, index) => {
      const to = linkTarget(item.link, menu, hasRoute);
      return to === null ? [] : [{ key: `${group.name}-${index}`, label: item.label, place: item.place ?? '', plugin: group.plugin, to }];
    });
  }
  switch (group.name) {
    case 'orders':
      return (group.items as unknown as OrderHit[]).map((item) => ({
        key: `order-${item.id}`,
        label: [item.number, item.customer].filter((text) => text !== '').join(', '),
        place: `${formatMoney(item.amount, item.currency, locale)}, ${item.status.name}`,
        to: { name: 'order', params: { id: String(item.id) } },
      }));
    case 'articles':
      return (group.items as unknown as ArticleHit[]).map((item) => ({
        key: `article-${item.id}-${item.number}`,
        label: item.name,
        place: [item.number, t('search.inStock', { n: formatNumber(item.inStock, 0, locale) }), ...(item.active ? [] : [t('search.inactive')])].join(', '),
        to: { name: 'article', params: { id: String(item.id) } },
      }));
    case 'customers':
      return (group.items as unknown as CustomerHit[]).map((item) => ({
        key: `customer-${item.id}`,
        label: item.company !== null ? `${item.company}, ${item.name}` : item.name,
        place: [item.number, item.email, item.city].filter((text) => text !== null && text !== '').join(', '),
        to: { name: 'customer', params: { id: String(item.id) } },
      }));
    case 'settings':
      return (group.items as unknown as SettingsHit[]).map((item) => ({
        key: `setting-${item.name}`,
        label: item.label,
        place: [t('search.settings'), item.group].join(SEPARATOR) + (item.fields.length > 0 ? `: ${item.fields.map((field) => field.label).join(', ')}` : ''),
        plugin: item.plugin,
        to: entryTarget(item, item.fields[0]?.name ?? null),
      }));
    default:
      return [];
  }
}

/**
 * Whether Enter has to wait for the server: records on the list still belong to the previous text, and for a number the
 * records come first. Pages and functions are always up to date.
 */
export function mustWait(hit: SearchHit | null, term: string): boolean {
  return hit === null || /\d/.test(term) || !/^(?:page|function)-/.test(hit.key);
}

/** Groups in the order they are shown: with a digit it is probably a number, so records come first. */
export function orderGroups(groups: readonly HitGroup[], term: string): HitGroup[] {
  const local = ['pages', 'functions'];
  const isLocal = (group: HitGroup): boolean => local.includes(group.name);
  const sorted = /\d/.test(term) ? [...groups.filter((group) => !isLocal(group)), ...groups.filter(isLocal)] : [...groups];

  return sorted.filter((group) => group.hits.length > 0 || group.failed);
}
