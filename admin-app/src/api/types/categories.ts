// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Answers of /v1/categories (docs/admin-api/categories.md)
import type { FieldValue } from './common';

export interface CategoryValues {
  name: string;
  active: boolean;
  blog: boolean;
  hideTop: boolean;
  external: string | null;
  externalTarget: string | null;
  template: string | null;
  productBoxLayout: string | null;
  streamId: number | null;
  mediaId: number | null;
  cmsHeadline: string | null;
  cmsText: string | null;
  metaTitle: string | null;
  metaDescription: string | null;
  metaKeywords: string | null;
  shopIds: number[];
  blockedCustomerGroupIds: number[];
}

export interface Category extends CategoryValues {
  id: number;
  /** 1: the root of the tree, so this is a main category */
  parentId: number;
  path: Array<{ id: number; name: string }>;
  changed: string | null;
  added: string | null;
  childCount: number;
  descendantCount: number;
  articleCount: number;
  mainCategoryOf: Array<{ id: number; name: string }>;
  emotions: Array<{ id: number; name: string; active: boolean; limited: boolean }>;
  links: Array<{ shopId: number; shopName: string; url: string }>;
  /** Unfinished run (type "category_tree") */
  runId: number | null;
  /** Unfinished run (type "category_copy") that creates this category */
  copyRunId: number | null;
  attributes: Record<string, FieldValue>;
}

export interface CategoryFormOptions {
  templates: Array<{ file: string; name: string }>;
  boxLayouts: string[];
  customerGroups: Array<{ id: number; key: string; name: string }>;
}

export interface CategoryPosition {
  id: number;
  parentId: number;
  runId: number | null;
}
