// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { FieldValue, Medium } from './common';

interface BlogArticleSummary {
  id: number;
  title: string;
  active: boolean;
  /** Active, but displayDate is still to come */
  planned: boolean;
  /** Time of the server, "YYYY-MM-DD HH:MM:SS" */
  displayDate: string | null;
  categoryId: number | null;
  /** Names from the main category down */
  category: string | null;
  authorId: number | null;
  author: string | null;
  views: number;
  pendingComments: number;
  comments: number;
  /** Empty: every shop */
  shopIds: number[];
}

/** Row of GET /v1/blog/articles. */
export interface BlogArticleListItem extends BlogArticleSummary {
  /** Names of the shops */
  shops: string[];
}

/** GET /v1/blog/articles/{id}. */
export interface BlogArticle extends BlogArticleSummary {
  categoryActive: boolean;
  shortDescription: string;
  description: string;
  template: string;
  metaTitle: string;
  metaKeywords: string;
  metaDescription: string;
  tags: string[];
  mediaIds: number[];
  previewMediaId: number | null;
  /** Those of mediaIds that exist */
  media: Medium[];
  articleIds: number[];
  attributes: Record<string, FieldValue>;
  /** Address in every shop that shows the article; seo false: no SEO URL yet */
  addresses: Array<{ shopId: number; shop: string; url: string; seo: boolean }>;
  changed: string | null;
}

export interface BlogCategory {
  id: number;
  parentId: number;
  name: string;
  path: string;
  active: boolean;
  /** false: only on the way to a blog category */
  blog: boolean;
}

/** GET /v1/blog/form-options. */
export interface BlogFormOptions {
  categories: BlogCategory[];
  authors: Array<{ id: number; name: string }>;
  templates: Array<{ id: string; name: string }>;
  metaDescriptionLength: number;
}

/** Row of GET /v1/blog/comments. */
export interface BlogCommentListItem {
  id: number;
  blogId: number;
  blogTitle: string;
  name: string;
  headline: string;
  comment: string;
  created: string | null;
  active: boolean;
  /** 0 to 10, two for each star */
  points: number;
  shopId: number | null;
  shop: string | null;
}

/** GET /v1/blog/comments/{id}. */
export interface BlogComment extends BlogCommentListItem {
  email: string;
  changed: string | null;
}
