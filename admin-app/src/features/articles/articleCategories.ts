// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Categories of the article page (C3c4): types of the Admin API and helpers without Vue, so they can be tested.

/** Node of GET /v1/articles/category-tree (one level, loaded on demand). */
export interface CategoryNode {
  id: number;
  name: string;
  active: boolean;
  blog: boolean;
  childCount: number;
}

/** Answer of GET /v1/articles/category-tree. */
export interface CategoryTreeLevel {
  parent: number;
  items: CategoryNode[];
  total: number;
  offset: number;
  limit: number;
}

/** Category with its parents (schema ArticleCategory); path and pathIds from the top, without the root. */
export interface ArticleCategory {
  id: number;
  name: string;
  path: string[];
  pathIds: number[];
  active: boolean;
  blog: boolean;
}

export interface ArticleCategoryShop {
  id: number;
  name: string;
  mainId: number | null;
  /** Main category of the shop; SEO categories must lie below it. */
  categoryId: number | null;
}

export interface SeoCategory {
  shopId: number;
  categoryId: number;
}

/** Answer of GET/PUT /v1/articles/{id}/categories (schema ArticleCategories). */
export interface ArticleCategories {
  articleId: number;
  changed: string | null;
  categories: ArticleCategory[];
  seoCategories: SeoCategory[];
  shops: ArticleCategoryShop[];
  canSave: boolean;
}

/** "Deutsch › Getränke › Tee": the parents and the name, for lists and screen readers. */
export function categoryLabel(category: Pick<ArticleCategory, 'name' | 'path'>): string {
  return [...category.path, category.name].join(' › ');
}

/** Whether a category lies in the category tree of a shop (the shop's category itself or below it). */
export function inShopTree(category: Pick<ArticleCategory, 'id' | 'pathIds'>, shop: Pick<ArticleCategoryShop, 'categoryId'>): boolean {
  return shop.categoryId !== null && (category.id === shop.categoryId || category.pathIds.includes(shop.categoryId));
}

/** Assigned categories that can be the SEO category of a shop. */
export function seoChoices(categories: ArticleCategory[], shop: ArticleCategoryShop): ArticleCategory[] {
  return categories.filter((category) => inShopTree(category, shop));
}

function byLabel(a: ArticleCategory, b: ArticleCategory): number {
  return a.name.localeCompare(b.name) || a.id - b.id;
}

/** Adds a category once; the list stays sorted by name as the API returns it. */
export function addCategory(categories: ArticleCategory[], category: ArticleCategory): ArticleCategory[] {
  if (categories.some((item) => item.id === category.id)) {
    return categories;
  }
  return [...categories, category].sort(byLabel);
}

/** Removes a category; SEO categories that pointed to it are removed as well. */
export function removeCategory(categories: ArticleCategory[], seo: SeoCategory[], id: number): { categories: ArticleCategory[]; seo: SeoCategory[] } {
  return {
    categories: categories.filter((category) => category.id !== id),
    seo: seo.filter((entry) => entry.categoryId !== id),
  };
}

/** Sets or clears (categoryId null) the SEO category of a shop. */
export function setSeoCategory(seo: SeoCategory[], shopId: number, categoryId: number | null): SeoCategory[] {
  const rest = seo.filter((entry) => entry.shopId !== shopId);
  return categoryId === null ? rest : [...rest, { shopId, categoryId }].sort((a, b) => a.shopId - b.shopId);
}

/** Body of PUT /v1/articles/{id}/categories without "changed". */
export function categoriesBody(categories: ArticleCategory[], seo: SeoCategory[]): { categories: number[]; seoCategories: SeoCategory[] } {
  const ids = new Set(categories.map((category) => category.id));
  return {
    categories: categories.map((category) => category.id).sort((a, b) => a - b),
    seoCategories: seo.filter((entry) => ids.has(entry.categoryId)).map((entry) => ({ shopId: entry.shopId, categoryId: entry.categoryId })).sort((a, b) => a.shopId - b.shopId),
  };
}

/** Child of a tree node as an assignable category: the path is the path of the parent plus its name. */
export function childCategory(node: CategoryNode, parent: Pick<ArticleCategory, 'name' | 'path' | 'pathIds' | 'id'> | null): ArticleCategory {
  return {
    id: node.id,
    name: node.name,
    path: parent ? [...parent.path, parent.name] : [],
    pathIds: parent ? [...parent.pathIds, parent.id] : [],
    active: node.active,
    blog: node.blog,
  };
}

/** Node of the category tree on the page; children are loaded when the node is opened. */
export interface TreeEntry {
  category: ArticleCategory;
  childCount: number;
  open: boolean;
  loading: boolean;
  children: TreeEntry[];
  /** Number of children on the server; more than children.length: "load more". */
  total: number;
}

export function treeEntry(category: ArticleCategory, childCount: number): TreeEntry {
  return { category, childCount, open: false, loading: false, children: [], total: 0 };
}
