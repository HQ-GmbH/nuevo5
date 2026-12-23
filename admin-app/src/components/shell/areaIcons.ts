// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Icons of the main areas (lines on a grid of 24), drawn for this backend.
import { extensionPages } from '../../extensions/registry';
import { type NavArea, pluginAreaId } from '../../navigation';

const ICONS: Readonly<Record<string, string>> = {
  today: 'M4 11l8-7 8 7v9h-5v-6H9v6H4z',
  orders: 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
  articles: 'M3 8l9-5 9 5v8l-9 5-9-5zM3 8l9 5 9-5M12 13v8',
  customers: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21c0-4 3-6 7-6s7 2 7 6M16 3.5a4 4 0 0 1 0 7M18 15.5c2.5.7 4 2.5 4 5.5',
  content: 'M5 3h9l5 5v13H5zM14 3v5h5M8 13h8M8 17h5',
  marketing: 'M4 10v4h3l9 5V5L7 10zM19 9.5a4 4 0 0 1 0 5M8 14l1 6',
  reports: 'M4 20V4M4 20h16M8 16v-4M12 16V8M16 16v-6',
  settings: 'M4 7h9M17 7h3M4 17h3M11 17h9M15 4.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM9 14.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
  search: 'M10.5 4a6.5 6.5 0 1 0 0 13 6.5 6.5 0 0 0 0-13zM15.5 15.5L21 21',
  menu: 'M4 6h16M4 12h16M4 18h16',
};
/** Plugins without a page of the new backend have no icon here: their sprites belong to the Ext JS backend */
const OTHER = 'M4 12a1 1 0 1 0 2 0a1 1 0 1 0-2 0M11 12a1 1 0 1 0 2 0a1 1 0 1 0-2 0M18 12a1 1 0 1 0 2 0a1 1 0 1 0-2 0';

export type AreaIconName = NavArea['id'] | 'today' | 'search' | 'menu';

export function areaIcon(name: AreaIconName): string {
  if (Object.hasOwn(ICONS, name)) {
    return ICONS[name] ?? OTHER;
  }

  return extensionPages().find((page) => page.menu?.area === 'own' && page.menu.icon !== null && pluginAreaId(page.owner.plugin) === name)?.menu?.icon ?? OTHER;
}
