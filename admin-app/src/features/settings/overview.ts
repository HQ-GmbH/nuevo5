// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Overview of the settings: the pages of the menu and the forms of the classic basic settings in the same groups.
import type { RouteLocationRaw } from 'vue-router';
import type { SettingsEntry, SettingsTree } from '../../api/types/settings';
import type { SettingsGroup } from '../../modules';
import { allEntries, entryRoute, type NavArea, OVERVIEW_GROUPS } from '../../navigation';
import { normalize } from '../../shellSearch';
import { entryTarget } from './settings';

export interface OverviewItem {
  key: string;
  label: string;
  hint: string | null;
  was: string | null;
  to: RouteLocationRaw;
  plugin: boolean;
  /** Fields the search has found */
  matches: Array<{ label: string; to: RouteLocationRaw }>;
}

export interface OverviewGroup {
  id: SettingsGroup;
  items: OverviewItem[];
}

/** Group of a form by its name; other forms follow the group of the classic tree. */
const FORMS: Readonly<Record<string, SettingsGroup>> = {
  Checkout: 'sales', SEPA: 'sales', Payment: 'sales', Compare: 'shop', Rating: 'shop', Mail: 'documents', Newsletter: 'documents', 'E-Rechnung': 'documents',
  Auth: 'access', 'Passwörter': 'access', Privacy: 'access', Captcha: 'access', InputFilter: 'access', Esd: 'sales',
};
const TREE_GROUPS: Readonly<Record<string, SettingsGroup>> = {
  Base: 'shop', Product: 'shop', Frontend: 'shop', Payment: 'sales', Core: 'system', Interface: 'system', Other: 'system',
};

export function groupOfForm(entry: Pick<SettingsEntry, 'name' | 'kind'>, treeGroup: string): SettingsGroup {
  if (entry.kind === 'plugin') {
    return 'plugins';
  }

  return (Object.hasOwn(FORMS, entry.name) ? FORMS[entry.name] : undefined) ?? (Object.hasOwn(TREE_GROUPS, treeGroup) ? TREE_GROUPS[treeGroup] : undefined) ?? 'plugins';
}

/**
 * Groups with at least one entry. $tree is the answer of the server for $search and has the fields found; the pages of
 * the menu are searched here. A page that is in both appears once.
 */
export function overviewGroups(areas: readonly NavArea[], tree: SettingsTree['data'], search: string, basicSettings: string): OverviewGroup[] {
  const text = normalize(search.trim());
  const found = tree.flatMap((group) => group.items.map((entry) => ({ entry, group: groupOfForm(entry, group.name), to: entryTarget(entry) })));
  const matchesOf = (entry: SettingsEntry): OverviewItem['matches'] => entry.matches.map((match) => ({ label: match.label, to: entryTarget(entry, match.name) }));
  const routeOf = (to: RouteLocationRaw): string => (typeof to === 'object' && 'name' in to ? String(to.name) : '');

  return OVERVIEW_GROUPS.map((id) => {
    const pages = allEntries(areas).filter((entry) => entry.overview === id);
    const items: OverviewItem[] = pages.flatMap((page) => {
      const forms = page.route === null ? [] : found.filter(({ to }) => routeOf(to) === page.route).map(({ entry }) => entry);
      const hit = text === '' || forms.length > 0 || normalize([page.label, page.hint ?? '', page.was ?? '', ...page.aliases].join(' ')).includes(text);
      return hit ? [{ key: page.key, label: page.label, hint: page.hint, was: page.was, to: entryRoute(page), plugin: false, matches: forms.flatMap(matchesOf) }] : [];
    });
    const known = new Set(allEntries(areas).filter((entry) => entry.overview !== null).map((entry) => entry.route));
    const forms = found.filter((form) => form.group === id && !known.has(routeOf(form.to)))
      .map(({ entry, to }): OverviewItem => ({ key: `form-${entry.name}`, label: entry.label, hint: entry.description, was: basicSettings, to, plugin: entry.kind === 'plugin', matches: matchesOf(entry) }));

    return { id, items: [...items, ...forms] };
  }).filter((group) => group.items.length > 0);
}
