// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Search of the header: pages and functions of the menu, found by their name, explanation and the names of the classic
// backend. Modules add records with registerSearchProvider() (docs/backend/shell.md).
import { ref } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { entryRoute, type NavArea } from './navigation';

export interface SearchHit {
  key: string;
  /** Kind of hit, e.g. "Seite" or "Bestellung" */
  kind: string;
  label: string;
  /** Where it is or what it is about */
  place: string;
  /** Previous place or name */
  was?: string | null;
  shortcut?: string | null;
  /** Where it comes from, e.g. "Plugin Acme" */
  source?: string | null;
  to?: RouteLocationRaw;
  /** Instead of $to */
  run?: () => void;
}

export interface SearchAnswer {
  hits: SearchHit[];
  /** Names of what could not be searched, for the message below the hits */
  failed?: string[];
}

/** Searches records on the server. $signal is aborted by the next input. Hits come after the pages, for numbers before them. */
export interface SearchProvider {
  name: string;
  /** Shortest text it searches for, default 2 */
  minLength?: number;
  search: (text: string, signal: AbortSignal) => Promise<SearchAnswer>;
}

/** The dialog is open (components/shell/SearchDialog.vue) */
export const searchOpen = ref(false);

export function openSearch(): void {
  searchOpen.value = true;
}

const providers = new Map<string, SearchProvider>();

/** A provider with the same name replaces the earlier one. */
export function registerSearchProvider(provider: SearchProvider): void {
  providers.set(provider.name, provider);
}

export function searchProviders(): SearchProvider[] {
  return [...providers.values()];
}

/** Page or function with the texts it is found by. */
export interface SearchItem extends SearchHit {
  /** Names, best first */
  names: string[];
  /** Further words */
  words: string;
}

/** Items for all entries of the menu, also those that are only on the page of all settings. */
export function navigationItems(areas: readonly NavArea[], texts: { page: string }): SearchItem[] {
  return areas.flatMap((area) => area.sections.flatMap((section) => section.entries.map((entry): SearchItem => ({
    key: `nav-${entry.key}`,
    kind: texts.page,
    label: entry.label,
    place: section.label !== null && section.label !== area.label ? `${area.label} › ${section.label}` : area.label,
    was: entry.was,
    shortcut: entry.shortcut,
    to: entryRoute(entry),
    names: [entry.label, ...entry.aliases.map((alias) => alias.split(' › ').at(-1) ?? alias)],
    words: [entry.hint, entry.was, ...entry.aliases, area.label, section.label].filter((text) => text !== null).join(' '),
  }))));
}

/** Lower case without accents and with "ss" for "ß". */
export function normalize(text: string): string {
  return text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replace(/ß/g, 'ss');
}

/** A text with a digit is probably a number: records come before the pages. */
export function recordsFirst(text: string): boolean {
  return /\d/.test(text);
}

/** All words must occur. Beginning of a name first, then inside a name, then the rest. */
export function searchItems(items: readonly SearchItem[], text: string, limit = 8): SearchItem[] {
  const words = normalize(text).split(/\s+/).filter((word) => word !== '');
  if (words.length === 0) {
    return [];
  }
  const query = words.join(' ');
  const scored = items.flatMap((item, index) => {
    const names = item.names.map(normalize);
    const all = `${names.join(' ')} ${normalize(item.words)}`;
    if (!words.every((word) => all.includes(word))) {
      return [];
    }
    const score = names.some((name) => name === query) ? 0 : names.some((name) => name.startsWith(query)) ? 1 : names.some((name) => words.every((word) => name.includes(word))) ? 2 : 3;
    return [{ item, score, index }];
  });

  return scored.sort((a, b) => a.score - b.score || a.index - b.index).slice(0, limit).map(({ item }) => item);
}
