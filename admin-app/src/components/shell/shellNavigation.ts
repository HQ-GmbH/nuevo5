// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Navigation as the frame shows it: "today" with the favourites before the areas of navigation.ts.
import { computed, type ComputedRef } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';
import { useNavigation } from '../../composables/useNavigation';
import { allEntries, listedSections, type NavArea, type NavEntry, type NavSection, type Translate } from '../../navigation';
import { type SavedView, useShellSettings, useViewSettings, viewKey } from '../../shellSettings';

/** Entry of the list beside the bar; saved views have an address with a query. */
export interface PanelLink extends NavEntry {
  to?: RouteLocationRaw;
}

export interface PanelArea {
  id: NavArea['id'] | 'today';
  label: string;
  title: string;
  sections: Array<Omit<NavSection, 'entries'> & { entries: PanelLink[] }>;
}

/** Link of a saved view of a list. */
export function viewLink(list: string, view: SavedView, hint: string): PanelLink {
  return {
    key: viewKey(list, view.id), label: view.name, hint, was: null, aliases: [], route: null, menuId: null, shortcut: null, listed: true, overview: null,
    // only the id: filters may contain names of customers and do not belong into the address
    to: { path: view.path, query: { view: view.id } },
  };
}

function closestEntry(entries: readonly NavEntry[], paths: ReadonlyMap<string, string>, path: string): NavEntry | undefined {
  const length = (entry: NavEntry): number => {
    const own = entry.path ?? (entry.route === null ? undefined : paths.get(entry.route));
    return own !== undefined && (path === own || path.startsWith(`${own}/`)) ? own.length : 0;
  };

  return entries.filter((entry) => length(entry) > 0).sort((a, b) => length(b) - length(a))[0];
}

/** Saved views of all lists, named after the page they belong to. */
export function savedViewLinks(lists: Readonly<Record<string, readonly SavedView[]>>, areas: readonly NavArea[], paths: ReadonlyMap<string, string>, translate: Translate): PanelLink[] {
  const entries = allEntries(areas);

  return Object.entries(lists).flatMap(([list, views]) => views.flatMap((view) => {
    // the page of the list, or the one above it, e.g. /shop-pages for /shop-pages/all; without it in the menu the role
    // may not see the list any more
    const entry = closestEntry(entries, paths, view.path);
    return entry === undefined ? [] : [viewLink(list, view, translate('nav.viewHint', { list: entry.label }))];
  }));
}

/** Favourites in the order chosen; those the role no longer sees are left out, but stay stored. */
export function favoriteLinks(favorites: readonly string[], entries: readonly PanelLink[]): PanelLink[] {
  return favorites.flatMap((key) => entries.find((entry) => entry.key === key) ?? []);
}

/** Texts that say on their own what they are, for lists of entries of several areas: "Artikel: Anlegen". */
export function withArea(area: Pick<NavArea, 'id' | 'label'>, entry: NavEntry): NavEntry {
  return entry.route?.endsWith('-new') === true || ['articles', 'classic-overview'].includes(entry.key) ? { ...entry, label: `${area.label}: ${entry.label}` } : entry;
}

export function useShellNavigation(paths: ReadonlyMap<string, string>): {
  areas: ComputedRef<PanelArea[]>;
  navigation: ReturnType<typeof useNavigation>;
  views: ComputedRef<PanelLink[]>;
} {
  const { t } = useI18n();
  const navigation = useNavigation();
  const shell = useShellSettings();
  const viewSettings = useViewSettings();
  const views = computed(() => savedViewLinks(viewSettings.value.value.lists, navigation.value.areas, paths, (key, values) => t(key, values ?? {})));
  const areas = computed<PanelArea[]>(() => {
    const today: PanelLink = { key: 'home', label: t('nav.areas.today'), hint: t('nav.todayHint'), was: null, aliases: [], route: 'home', menuId: null, shortcut: null, listed: true, overview: null };
    const entries = navigation.value.areas.flatMap((area) => area.sections.flatMap((section) => section.entries.map((entry) => withArea(area, entry))));

    return [
      { id: 'today', label: t('nav.areas.today'), title: t('nav.favorites'), sections: [{ key: 'today', label: null, entries: [today, ...favoriteLinks(shell.value.value.favorites, [...entries, ...views.value])] }] },
      ...navigation.value.areas.map((area) => ({ id: area.id, label: area.label, title: area.title, sections: listedSections(area) })).filter((area) => area.sections.length > 0),
    ];
  });

  return { areas, navigation, views };
}
