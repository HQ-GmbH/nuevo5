// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Product exports (docs/admin-api/product-exports.md)
import type { TemplateError } from '../client';
import type { FieldValue } from './common';

/** Row of GET /v1/product-exports. */
export interface ProductExportListItem {
  id: number;
  name: string;
  active: boolean;
  fileName: string;
  formatId: number;
  interval: number;
  /** null: default shop */
  shopId: number | null;
  /** null with a shopId: the shop was deleted */
  shopName: string | null;
  articleCount: number;
  lastExport: string | null;
  hasOwnFilter: boolean;
}

/** Answer of GET /v1/product-exports/{id}. */
export interface ProductExport {
  id: number;
  name: string;
  active: boolean;
  fileName: string;
  formatId: number;
  encodingId: number;
  interval: number;
  shopId: number | null;
  categoryId: number | null;
  customerGroupId: number | null;
  currencyId: number | null;
  partnerId: string;
  allVariants: boolean;
  activeOnly: boolean;
  withImageOnly: boolean;
  aboveMinStock: boolean;
  minStock: number | null;
  minPrice: number | null;
  limit: number | null;
  /** null also if the user may not read it, see hasOwnFilter */
  ownFilter: string | null;
  header: string;
  body: string;
  footer: string;
  blockedCategoryIds: number[];
  blockedManufacturerIds: number[];
  blockedArticleIds: number[];
  attributes: Record<string, FieldValue>;
  hasOwnFilter: boolean;
  ownFilterEditable: boolean;
  /** Address for the portals with its key */
  url: string;
  lastExport: string | null;
  articleCount: number;
  shopInactive: boolean;
  categoryMissing: boolean;
  customerGroupMissing: boolean;
  currencyMissing: boolean;
  runId: number | null;
  changed: string;
}

export interface ProductExportSqlProblem {
  code: string;
  term: string | null;
}

/** Answer of POST /v1/product-exports/test-sql. */
export interface ProductExportSqlTrial {
  problem: ProductExportSqlProblem | null;
  matches: boolean;
}

/** Answer of POST /v1/product-exports/{id}/preview. */
export interface ProductExportPreview {
  output: string | null;
  truncated: boolean;
  articles: number;
  limited: boolean;
  reason: string | null;
  templateError: TemplateError | null;
  sqlProblem: ProductExportSqlProblem | null;
  hiddenSettings: string[];
}
