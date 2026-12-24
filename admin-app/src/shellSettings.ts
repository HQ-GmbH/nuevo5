// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Settings of the frame and of the lists for the signed-in user, with the same defaults as the server
// (Nuevo5\AdminApi\UserSettings\BackendUserSettings).
import { type UserSettings, useUserSettings } from './stores/userSettings';
import type { ThemeChoice } from './theme';

export interface ShellSettings {
  theme: ThemeChoice;
  /** Explanations below the entries of the menu */
  menuHints: boolean;
  /** Keys of menu entries (navigation.ts) or of saved views (viewKey()) */
  favorites: string[];
}

export interface ListSettings {
  /** Hidden columns by list (listKey()) */
  hidden: Record<string, string[]>;
  /** Columns of plugins that were switched on, by list */
  extra: Record<string, string[]>;
}

/** Saved view of a list. */
export interface SavedView {
  id: string;
  name: string;
  /** Page of the list */
  path: string;
  /** State of the list as in the address (lists.ts, writeListUrl) */
  query: Record<string, string>;
  /** Hidden columns; missing if the view does not contain them */
  hidden?: string[];
  /** Columns of plugins that were switched on; only together with "hidden" */
  extra?: string[];
}

export interface ViewSettings {
  lists: Record<string, SavedView[]>;
}

export const MAX_VIEWS = 20;
export const MAX_FAVORITES = 20;

export const DEFAULT_SHELL: ShellSettings = { theme: 'system', menuHints: true, favorites: ['orders', 'article-new', 'vouchers', 'snippets'] };

export function useShellSettings(): UserSettings<ShellSettings> {
  return useUserSettings('nuevo5.shell', DEFAULT_SHELL);
}

export function useListSettings(): UserSettings<ListSettings> {
  return useUserSettings<ListSettings>('nuevo5.lists', { hidden: {}, extra: {} });
}

export function useViewSettings(): UserSettings<ViewSettings> {
  return useUserSettings<ViewSettings>('nuevo5.views', { lists: {} });
}

/** Key of a saved view among the favourites. */
export function viewKey(list: string, id: string): string {
  return `view:${list}:${id}`;
}
