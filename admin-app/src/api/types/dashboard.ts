// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Start page and global search (docs/admin-api/dashboard.md)

/** Page of the new backend by its route, or entry of the classic menu by controller and action. */
export interface BackendLink {
  route: string | null;
  controller: string | null;
  action: string | null;
  params: Record<string, string>;
  query: Record<string, string>;
}

/** Tile the role may see (GET /v1/dashboard); label and hint are null for tiles of nuevo5. */
export interface DashboardTile {
  name: string;
  plugin: string | null;
  label: string | null;
  hint: string | null;
  wide: boolean;
  /** Part of the default selection */
  visible: boolean;
}

export interface DashboardTask {
  name: string;
  plugin: string | null;
  failed: boolean;
  count: number;
  details: Record<string, string | null>;
  label: string | null;
  hint: string | null;
  action: string | null;
  link: BackendLink | null;
}

export interface SalesDay {
  turnover: number;
  orders: number;
  newCustomers: number;
  visitors: number;
}

export interface SalesData {
  currency: string;
  shops: number;
  today: SalesDay;
  yesterday: SalesDay;
}

export interface LastOrdersData {
  shops: number;
  orders: { id: number; number: string; orderTime: string; customer: string; amount: number; currency: string; shop: string | null }[];
}

export interface OnlineData {
  visitors: number;
  currency: string;
  customers: { id: number; name: string; basket: number | null }[];
}

export interface ReviewsData {
  total: number;
  reviews: { id: number; article: string; headline: string; author: string; points: number; date: string }[];
}

/** Sold-out articles most people wait for */
export interface DemandData {
  articles: { articleId: number; articleNumber: string; article: string; variant: string | null; waiting: number }[];
}

export interface NewsData {
  items: { title: string; link: string; date: string | null }[];
}

/** Content of the tile of a plugin */
export interface PluginTileData {
  rows: { label: string; value: string }[];
  empty: string | null;
  linkLabel: string | null;
  link: BackendLink | null;
}

export interface DashboardNote {
  text: string;
  changed: string;
}

/** Value of the user setting "nuevo5.home" */
export interface HomeSettings {
  tiles: { name: string; visible: boolean }[];
}

/** Group of GET /v1/search; the form of the items depends on the group. */
export interface SearchGroup {
  name: string;
  plugin: string | null;
  failed: boolean;
  items: Record<string, unknown>[];
}

export interface OrderHit { id: number; number: string; customer: string; amount: number; currency: string; orderTime: string; status: { id: number; name: string } }
export interface ArticleHit { id: number; number: string; name: string; inStock: number; active: boolean }
export interface CustomerHit { id: number; number: string | null; name: string; company: string | null; email: string; city: string | null }
export interface SettingsHit { name: string; label: string; group: string; kind: 'form' | 'area' | 'plugin'; plugin: string | null; fields: { name: string; label: string }[] }
export interface PluginHit { label: string; place: string | null; link: BackendLink }
