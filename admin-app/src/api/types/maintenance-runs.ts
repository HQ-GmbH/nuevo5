// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

/** Schema MaintenanceKind. */
export type MaintenanceKind = 'seo' | 'sitemap' | 'topseller' | 'similar-shown' | 'also-bought' | 'http-warmup' | 'theme-warmup' | 'categories' | 'image-files';

/** Schema MaintenanceRun. */
export interface MaintenanceRun {
  id: number;
  kind: MaintenanceKind;
  shopId: number | null;
  status: 'open' | 'done' | 'cancelled';
  background: boolean;
  backgroundError: string | null;
  done: number;
  total: number | null;
  stage: { name: string; shopId: number | null; number: number; count: number } | null;
  failed: number;
  removed: number;
  failedShopIds: number[];
  createdAt: string;
  finishedAt: string | null;
}

export interface MaintenanceEntry {
  kind: MaintenanceKind;
  lastUpdate: string | null;
  run: MaintenanceRun | null;
}

/** Answer of GET /v1/maintenance-runs. */
export interface MaintenanceOverview {
  data: MaintenanceEntry[];
  search: { lastUpdate: string | null; runId: number | null };
}

/** Fields of POST /v1/maintenance-runs that depend on the kind. */
export interface MaintenanceOptions {
  shopId?: number | null;
  kinds?: string[];
  clearFirst?: boolean;
  concurrency?: number;
  orphans?: number;
}

/** Answer of GET /v1/maintenance-runs/category-check. */
export interface CategoryCheck {
  categories: number;
  assignments: number;
  orphans: {
    total: number;
    articleMissing: number;
    categoryMissing: number;
    examples: Array<{ articleId: number; article: string | null; categoryId: number; category: string | null }>;
  };
  index: { missing: number; superfluous: number; paths: number };
  withoutParent: { total: number; examples: Array<{ id: number; name: string }> };
}

export interface PageKind {
  kind: string;
  count: number;
  selected: boolean;
}

/** Answer of GET /v1/maintenance-runs/page-kinds. */
export interface PageKindList {
  data: PageKind[];
  cacheActive: boolean;
}
