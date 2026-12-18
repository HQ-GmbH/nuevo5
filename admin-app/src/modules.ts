// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Vue pages of plugins in the menu (docs/BACKEND-ARCHITEKTUR.md, "Seiten von Plugins im neuen Backend").
//
// The menu (GET /v1/menu) lists the entries of s_core_menu, and an entry of a plugin only while the plugin is
// installed and active and the role may see it. A plugin page of the new backend is therefore bound to the menu
// entry of the plugin's Ext JS module (its controller): the entry appears and disappears with the plugin, and the
// page needs no menu of its own. Plugins cannot ship Vue code into the build yet; the pages of bundled plugins
// live here and are registered in this table.
import type { MenuItem } from './api/types';

/** Ext JS controller of a plugin menu entry => name of the route of its Vue page. */
export const PLUGIN_PAGES: Readonly<Record<string, string>> = {
  HQGmbHEnterpriseSearch: 'hq-enterprise-search',
};

/** Route of the Vue page that replaces the Ext JS module of a menu entry, or null if there is none. */
export function pluginPageRoute(item: MenuItem, pages: Readonly<Record<string, string>> = PLUGIN_PAGES): string | null {
  if (item.controller === null || !Object.hasOwn(pages, item.controller)) {
    return null;
  }
  return pages[item.controller] ?? null;
}
