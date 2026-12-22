// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Actions of the header that do not depend on the page.
import type { RouteLocationRaw } from 'vue-router';
import type { Shop } from '../../api/types/common';
import type { AdminConfig } from '../../config';
import type { NavEntry } from '../../navigation';

export interface ShopLink {
  id: number;
  name: string;
  href: string;
}

/** Entry of the help menu: opens an address of another site, a page or does something. */
export interface HelpItem {
  key: string;
  label: string;
  href?: string;
  to?: RouteLocationRaw;
  run?: () => void;
}

/** Same addresses as in the help menu of the classic backend (_sql/migrations/3011) */
export const HELP_URL = 'https://github.com/HQ-GmbH/nuevo5/discussions';
export const FEEDBACK_URL = 'https://github.com/HQ-GmbH/nuevo5/issues';

/** Active shops with their address; "__shop" switches to the shop as the language menu of the shop does. */
export function shopLinks(shops: readonly Shop[], config: Pick<AdminConfig, 'baseUrl'>): ShopLink[] {
  const active = shops.filter((shop) => shop.active);

  return [...active].sort((a, b) => Number(b.default) - Number(a.default) || a.position - b.position || a.id - b.id)
    .map((shop) => ({ id: shop.id, name: shop.name, href: active.length > 1 ? `${config.baseUrl}/?__shop=${shop.id}` : `${config.baseUrl}/` }));
}

/** Pages for new records with the page of the list the role must see and the right of the endpoint. */
const CREATABLE: ReadonlyArray<{ route: string; list: string; right: readonly [string, string]; label: string }> = [
  { route: 'article-new', list: 'article-new', right: ['article', 'save'], label: 'article' },
  { route: 'customer-new', list: 'customer-new', right: ['customer', 'create'], label: 'customer' },
  { route: 'voucher-new', list: 'vouchers', right: ['voucher', 'create'], label: 'voucher' },
  { route: 'shop-page-new', list: 'shop-pages', right: ['site', 'createSite'], label: 'shopPage' },
  { route: 'category-new', list: 'categories', right: ['category', 'create'], label: 'category' },
  { route: 'manufacturer-new', list: 'manufacturers', right: ['supplier', 'create'], label: 'manufacturer' },
];

export function creatableRecords(entries: readonly NavEntry[], can: (resource: string, privilege: string) => boolean, translate: (key: string) => string): Array<{ route: string; label: string }> {
  return CREATABLE.filter((item) => entries.some((entry) => entry.route === item.list) && can(...item.right))
    .map((item) => ({ route: item.route, label: translate(`shell.createItems.${item.label}`) }));
}
