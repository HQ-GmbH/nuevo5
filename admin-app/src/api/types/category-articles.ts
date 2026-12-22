// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Answers of /v1/categories/{id}/… of the module "category-articles" (docs/admin-api/category-articles.md)

export interface CategoryArticle extends Record<string, unknown> {
  id: number;
  name: string;
  number: string;
  supplier: string | null;
  supplierId: number | null;
  active: boolean;
  /** Path of the preview image */
  image: string | null;
}

/** Sorting or filter a listing can offer */
export interface ListingEntry {
  id: number;
  name: string;
  active: boolean;
  /** Part of the choice of the shop */
  inCategories: boolean;
  /** Sortings only: goes by the positions set by hand */
  manual?: boolean;
}

export interface CategoryListing {
  id: number;
  hideSortings: boolean;
  /** Empty: as the shop */
  sortingIds: number[];
  hideFilter: boolean;
  facetIds: number[];
  changed: string | null;
  subcategoryCount: number;
  sortings: ListingEntry[];
  defaultSortingIds: number[];
  facets: ListingEntry[];
  defaultFacetIds: number[];
}

export interface OrderedArticle {
  id: number;
  name: string;
  /** Number and manufacturer */
  description: string | null;
  image: string | null;
  price: number | null;
  /** Place in the list */
  place: number;
  /** Set by hand; null: by the sorting */
  position: number | null;
}

export interface ManualOrder {
  data: OrderedArticle[];
  meta: {
    total: number;
    page: number;
    limit: number;
    /** null: the category has no active sorting */
    sortingId: number | null;
    /** Articles with a position set by hand */
    fixed: number;
    /** The default sorting of the category goes by the positions */
    usedByDefault: boolean;
    /** At least one sorting of the category does */
    offered: boolean;
  };
  sortings: Array<{ id: number; name: string }>;
}

export interface CategoryCopy {
  id: number;
  /** Run of the type "category_copy" that finishes the copy; null: complete */
  runId: number | null;
}
