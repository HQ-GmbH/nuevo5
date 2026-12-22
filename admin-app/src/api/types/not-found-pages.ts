// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages that were not found (docs/admin-api/not-found-pages.md)

export const TARGET_TYPES = ['article', 'category', 'manufacturer', 'shop-page'] as const;
export type RedirectTargetType = (typeof TARGET_TYPES)[number];

export interface NotFoundRedirect {
  type: RedirectTargetType;
  id: number;
  /** Null: the record was deleted */
  label: string | null;
  path: string | null;
  /** False: the shop has given up the redirect, e.g. because the address belongs to another record now */
  active: boolean;
}

/** Row of GET /v1/not-found-pages. */
export interface NotFoundPage {
  id: number;
  path: string;
  hits: number;
  firstSeenAt: string;
  lastSeenAt: string;
  referer: string | null;
  shopId: number;
  shop: string | null;
  redirected: boolean;
  /** False: a part of the address was removed, or it has parameters */
  redirectable: boolean;
  redirect: NotFoundRedirect | null;
}

export interface NotFoundOverview {
  active: boolean;
  retentionDays: number;
  entries: number;
  maxEntries: number;
  changed: string;
}
