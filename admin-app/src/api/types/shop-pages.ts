// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { FieldValue } from './common';

/** Page of GET /v1/shop-pages/tree. */
export interface ShopPageSummary {
  id: number;
  name: string;
  active: boolean;
  position: number;
  /** null: main page */
  parentId: number | null;
  /** Empty, or the page only redirects to this address */
  link: string;
  groupIds: number[];
}

/** Row of GET /v1/shop-pages. */
export interface ShopPageListItem extends ShopPageSummary {
  parent: string | null;
  groups: string[];
  /** Empty: every shop */
  shopIds: number[];
  /** Names of the shops */
  shops: string[];
  changed: string | null;
}

export interface ShopPageTemplate {
  variable: string;
  path: string;
}

/** GET /v1/shop-pages/{id}. */
export interface ShopPage extends ShopPageSummary {
  html: string;
  target: string;
  pageTitle: string;
  metaKeywords: string;
  metaDescription: string;
  shopIds: number[];
  templates: ShopPageTemplate[];
  attributes: Record<string, FieldValue>;
  children: Array<{ id: number; name: string }>;
  /** Address in every active shop that shows the page; seo false: no SEO URL yet */
  addresses: Array<{ shopId: number; shop: string; url: string; seo: boolean }>;
  changed: string | null;
}

/** GET /v1/page-groups. */
export interface PageGroup {
  id: number;
  name: string;
  key: string;
  active: boolean;
  /** Group whose menu this one replaces in its shops */
  mappingId: number | null;
  shopIds: number[];
  /** The group for pages without a group */
  protected: boolean;
  pages: number;
  changed: string;
}

export interface ShopPageTree {
  groups: PageGroup[];
  pages: ShopPageSummary[];
}
