// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Articles (C3c1): helpers for the article list (article overview of the Ext JS backend).
import { formatNumber } from '../../format';
import type { ArticleListItem, CategoryOption } from '../../api/types/articles';

/** Yes/no filters of the filter panel; null means "all". */
export const FLAG_FILTERS = ['active', 'variantActive', 'lastStock', 'highlight', 'configurator', 'hasImage', 'hasCategory', 'hasBlockPrices', 'belowStockMin'] as const;

export type ArticleFlag = (typeof FLAG_FILTERS)[number];

export interface ArticleFilterState {
  /** As the category tree of the Ext JS module: without "show variants" only main variants are listed. */
  showVariants: boolean;
  supplierId: number | null;
  taxId: number | null;
  categoryId: number | null;
  /** Customer group keys with own prices, e.g. dealer prices */
  priceGroups: string[];
  flags: Partial<Record<ArticleFlag, boolean | null>>;
  /** Stock at most, e.g. "0" for "not in stock"; text fields are null after "clear" */
  inStockMax: string | null;
  ean: string | null;
  supplierNumber: string | null;
  addedFrom: string;
  addedTo: string;
}

export function emptyFilters(): ArticleFilterState {
  return {
    showVariants: false,
    supplierId: null,
    taxId: null,
    categoryId: null,
    priceGroups: [],
    flags: {},
    inStockMax: '',
    ean: '',
    supplierNumber: '',
    addedFrom: '',
    addedTo: '',
  };
}

/** Manufacturer of the address "/articles?manufacturer=5", null without a valid one. */
export function manufacturerFilter(value: unknown): number | null {
  return typeof value === 'string' && /^[1-9]\d{0,9}$/.test(value) ? Number(value) : null;
}

/** Number of filters set, for the filter button; "show variants" is a view option, not counted. */
export function countFilters(state: ArticleFilterState): number {
  return Object.keys(operatorFilters(state)).filter((key) => key !== 'mainVariant').length;
}

/** Filter panel to operator filters of the list schema (GET /v1/articles). */
export function operatorFilters(state: ArticleFilterState): Record<string, Record<string, string | number | null>> {
  const filters: Record<string, Record<string, string | number | null>> = {};
  if (!state.showVariants) {
    filters.mainVariant = { eq: 'true' };
  }
  const ids = { supplierId: state.supplierId, taxId: state.taxId, categoryId: state.categoryId };
  for (const [key, value] of Object.entries(ids)) {
    if (value !== null && Number.isInteger(value) && value > 0) {
      filters[key] = { eq: value };
    }
  }
  const groups = state.priceGroups.filter((key) => key !== '' && !key.includes(','));
  if (groups.length > 0) {
    filters.priceGroup = { in: groups.slice(0, 100).join(',') };
  }
  for (const key of FLAG_FILTERS) {
    const value = state.flags[key];
    if (value === true || value === false) {
      filters[key] = { eq: String(value) };
    }
  }
  const stock = (state.inStockMax ?? '').trim();
  if (/^-?\d{1,9}$/.test(stock)) {
    filters.inStock = { lte: Number.parseInt(stock, 10) };
  }
  for (const key of ['ean', 'supplierNumber'] as const) {
    const value = (state[key] ?? '').trim();
    if (value !== '') {
      filters[key] = { contains: value.slice(0, 255) };
    }
  }
  const range = (operator: string, value: string): void => {
    if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
      filters.added = { ...filters.added, [operator]: value };
    }
  };
  range('gte', state.addedFrom);
  range('lte', state.addedTo);

  return filters;
}

/** Name as the Ext JS list shows it: with the text of the variant ("Shirt – red XL"). */
export function displayName(item: Pick<ArticleListItem, 'name' | 'additionalText'>): string {
  return item.additionalText ? `${item.name} – ${item.additionalText}` : item.name;
}

/** Gross price of the customer group EK with two decimals and without currency, as in the Ext JS list; "–" without price. */
export function formatPrice(value: number | null, locale: string): string {
  return formatNumber(value, 2, locale);
}

/** Hints of the info column of the Ext JS list (keys of the texts under "articles."). */
export function infoHints(item: Pick<ArticleListItem, 'hasImage' | 'configurator' | 'hasCategory'>): string[] {
  const hints: string[] = [];
  if (!item.hasImage) {
    hints.push('noImage');
  }
  if (item.configurator) {
    hints.push('hasConfigurator');
  }
  if (!item.hasCategory) {
    hints.push('noCategory');
  }
  return hints;
}

/** Category with the names of its parents, e.g. "Deutsch › Genuss › Tees". */
export function categoryLabel(category: Pick<CategoryOption, 'name' | 'path'>): string {
  return [...category.path, category.name].join(' › ');
}

/** Columns the user can add to the list, as the column menu of the Ext JS list (a selection of its fields). */
export const OPTIONAL_COLUMNS = ['id', 'pseudoPrice', 'stockMin', 'ean', 'supplierNumber', 'lastStock', 'highlight', 'added', 'releaseDate'] as const;

export type OptionalColumn = (typeof OPTIONAL_COLUMNS)[number];

/** Key in the browser storage for the chosen columns (like the stateful grid of the Ext JS list). */
export const COLUMNS_STORAGE_KEY = 'nuevo5.articles.columns';

/** Chosen optional columns from the browser storage; anything unknown is dropped. */
export function parseColumns(value: string | null): OptionalColumn[] {
  if (value === null) {
    return [];
  }
  try {
    const parsed: unknown = JSON.parse(value);
    if (!Array.isArray(parsed)) {
      return [];
    }
    return OPTIONAL_COLUMNS.filter((column) => parsed.includes(column));
  } catch {
    return [];
  }
}
