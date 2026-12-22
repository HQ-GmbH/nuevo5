// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Links the server names (BackendLink): a page of the new backend, or an entry of the classic menu, which opens its new
// page if there is one, otherwise the embedded module.
import type { RouteLocationRaw } from 'vue-router';
import type { MenuItem } from './api/types/common';
import type { BackendLink } from './api/types/dashboard';
import { findMenuItemByModule } from './legacy';
import { classicPageRoute } from './navigation';

/** Target of an entry of the classic menu, null if the role does not see the entry. */
export function menuTarget(menu: readonly MenuItem[], controller: string, action = 'Index'): RouteLocationRaw | null {
  const item = findMenuItemByModule(menu, controller, action);
  if (item === null) {
    return null;
  }
  const route = classicPageRoute(item);

  return route !== null ? { name: route } : { name: 'legacy', params: { id: String(item.id) } };
}

/** $hasRoute: whether the page exists, e.g. a plugin may name one of a newer version. */
export function linkTarget(link: BackendLink | null | undefined, menu: readonly MenuItem[], hasRoute: (name: string) => boolean): RouteLocationRaw | null {
  // A plugin may leave it out
  if (!link) {
    return null;
  }
  if (link.route !== null) {
    return hasRoute(link.route) ? { name: link.route, params: link.params, query: link.query } : null;
  }

  return link.controller !== null ? menuTarget(menu, link.controller, link.action ?? 'Index') : null;
}
