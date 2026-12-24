// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AttributeField, FieldValue } from './common';

/** Row of GET /v1/articles (schema ArticleListItem): one variant, as in the article overview of the Ext JS backend. */
export interface ArticleListItem {
  id: number;
  articleId: number;
  number: string;
  name: string;
  additionalText: string | null;
  supplier: { id: number; name: string } | null;
  active: boolean;
  variantActive: boolean;
  mainVariant: boolean;
  price: number | null;
  pseudoPrice: number | null;
  tax: { id: number; name: string; rate: number } | null;
  inStock: number;
  stockMin: number;
  lastStock: boolean;
  highlight: boolean;
  ean: string | null;
  supplierNumber: string | null;
  added: string | null;
  changed: string | null;
  releaseDate: string | null;
  configurator: boolean;
  hasImage: boolean;
  hasCategory: boolean;
  /** Free text fields asked for with the query parameter "attributes" (C3c13), by column, e.g. { attr1: 'blue' } */
  attributes?: Record<string, string | number | boolean | null>;
  /** Values of the columns of plugins, by prefix and name */
  ext?: Record<string, Record<string, unknown>>;
}

/** Free text field of s_articles_attributes that can be a column of the article list (C3c13). */
export interface ArticleAttributeColumn {
  /** "attr.<column>": name in the list schema and in the row editing */
  name: string;
  column: string;
  label: string;
  type: 'text' | 'textarea' | 'html' | 'select' | 'integer' | 'float' | 'boolean' | 'date' | 'datetime';
  /** Can also be changed in the row editing (not read-only, not legal information) */
  editable: boolean;
  maxLength?: number;
  options?: Array<{ value: string; label: string }>;
}

/** Answer of GET /v1/articles/filter-options. */
export interface ArticleFilterOptions {
  suppliers: Array<{ id: number; name: string }>;
  taxes: Array<{ id: number; name: string; rate: number }>;
  customerGroups: Array<{ key: string; name: string }>;
  /** Menu entry Article/Detail that opens one article for editing; null without article/read (decided 19.12.2026). */
  editModuleId: number | null;
  /** C3c13: free text fields that can be columns; whether the user may edit rows (editSingleArticle and article/save). */
  attributeColumns?: ArticleAttributeColumn[];
  canEditRows?: boolean;
  /** Nacharbeit C3c: whether the user may run a mass edit (doMultiEdit and article/save); without it the entries are hidden. */
  canMassEdit?: boolean;
  /** Whether the user may restore and delete runs of the mass edit (doBackup); keeps the list of runs reachable. */
  canManageRuns?: boolean;
}

/** Answer of PUT /v1/articles/rows/{id} (row editing of the article list, C3c13). */
export interface ArticleRowSaved {
  row: ArticleListItem | null;
  saved: boolean;
  warnings: Array<{ customerGroupKey: string; from: number; previousFrom: number; code: string }>;
}

/** Entry of GET /v1/articles/category-options. */
export interface CategoryOption {
  id: number;
  name: string;
  path: string[];
  active: boolean;
}

/** Answer of GET /v1/articles/form-options (article page, C3c2). */
export interface ArticleFormOptions {
  suppliers: Array<{ id: number; name: string }>;
  taxes: Array<{ id: number; name: string; rate: number }>;
  /** In the order of the price tabs of the Ext JS module; taxInput: prices entered gross. */
  customerGroups: Array<{ key: string; name: string; taxInput: boolean; requiresPrices: boolean }>;
  priceGroups: Array<{ id: number; name: string }>;
  units: Array<{ id: number; unit: string; name: string }>;
  templates: Array<{ value: string; label: string }>;
  numberSuggestion: string | null;
  attributes: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
  /** Menu entry of the classic article module for variants, images, categories and the other tabs. */
  classicModuleId: number | null;
}

/** Price row (schema ArticlePrice); amounts as the customer group enters them (gross with taxInput). */
export interface ArticlePrice {
  customerGroupKey: string;
  from: number;
  /** null for "beliebig"; computed from the next row */
  to: number | null;
  price: number;
  pseudoPrice: number | null;
  percent: number | null;
  regulationPrice: number | null;
}

/** Fields of the main variant (schema ArticleVariantFields). */
export interface ArticleVariant {
  id: number;
  number: string;
  additionalText: string | null;
  inStock: number;
  stockMin: number | null;
  lastStock: boolean;
  shippingTime: string | null;
  releaseDate: string | null;
  weight: number | null;
  width: number | null;
  height: number | null;
  length: number | null;
  ean: string | null;
  supplierNumber: string | null;
  purchasePrice: number;
  unitId: number | null;
  purchaseUnit: number | null;
  referenceUnit: number | null;
  packUnit: string | null;
  minPurchase: number;
  purchaseSteps: number | null;
  maxPurchase: number | null;
  shippingFree: boolean;
}

/** Answer of GET /v1/articles/{id} (schema ArticleDetail). */
export interface ArticleDetail {
  id: number;
  changed: string | null;
  name: string;
  supplierId: number | null;
  supplierName: string | null;
  taxId: number | null;
  taxRate: number;
  active: boolean;
  highlight: boolean;
  description: string | null;
  descriptionLong: string;
  keywords: string | null;
  metaTitle: string | null;
  added: string | null;
  pseudoSales: number;
  notification: boolean;
  template: string;
  priceGroupId: number | null;
  priceGroupActive: boolean;
  hiddenForCustomerGroups: string[];
  configurator: boolean;
  variantCount: number;
  mainVariant: ArticleVariant | null;
  prices: ArticlePrice[];
  /** Hints, not errors: steps not lower than the step before (saving stays possible). */
  priceWarnings: Array<{ customerGroupKey: string; from: number; previousFrom: number; code: 'not_lower' }>;
  attributes: Record<string, FieldValue>;
  canSave: boolean;
}

/** Answer of GET /v1/articles/{id}/price-history (R7, read only). */
export interface ArticlePriceHistory {
  taxRate: number;
  periodDays: number;
  groups: Array<{
    customerGroupKey: string;
    name: string;
    taxInput: boolean;
    steps: Array<{ from: number; current: number | null; lowest: number | null }>;
    history: Array<{ from: number; price: number | null; pseudoPrice: number | null; validFrom: string | null; validUntil: string | null; reduction: boolean; seed: boolean }>;
  }>;
}

// Variants and configurator of an article (C3c6)

/** Option of a configurator group (shared by all articles). */
export interface ConfiguratorOption {
  id: number;
  groupId: number;
  name: string;
  position: number;
}

export interface ConfiguratorGroup {
  id: number;
  name: string;
  description: string | null;
  position: number;
  options: ConfiguratorOption[];
}

export interface ConfiguratorDependency {
  parentId: number;
  childId: number;
}

export interface ConfiguratorPriceVariation {
  options: number[];
  variation: number;
  isGross: boolean;
}

/** 0 standard, 1 selection, 2 picture. */
export type ConfiguratorType = 0 | 1 | 2;

/** Answer of GET /v1/articles/{id}/configurator. */
export interface ArticleConfigurator {
  articleId: number;
  set: { id: number; name: string; type: ConfiguratorType; public: boolean } | null;
  groups: ConfiguratorGroup[];
  dependencies: ConfiguratorDependency[];
  priceVariations: ConfiguratorPriceVariation[];
  taxRate: number;
  mainVariantId: number | null;
  variantCount: number;
  canSave: boolean;
  canDelete: boolean;
}

/** Stored configurator of GET /v1/articles/configurator/sets. */
export interface ConfiguratorSet {
  id: number;
  name: string;
  type: ConfiguratorType;
  groups: ConfiguratorGroup[];
}

export interface ArticleVariantOption {
  groupId: number;
  group: string;
  optionId: number;
  option: string;
}

/** Row of GET /v1/articles/{id}/variants. */
export interface ArticleVariantRow {
  id: number;
  number: string;
  additionalText: string | null;
  optionText: string;
  options: ArticleVariantOption[];
  mainVariant: boolean;
  active: boolean;
  inStock: number;
  /** First price step of the customer group "EK", as it is entered. */
  price: number | null;
  pseudoPrice: number | null;
  priceRows: number;
  ean: string | null;
  weight: number | null;
  shippingTime: string | null;
}

/** Answer of GET /v1/articles/{id}/variants/{variantId}. */
export interface ArticleVariantDetail extends ArticleVariant {
  articleId: number;
  mainVariant: boolean;
  active: boolean;
  options: ArticleVariantOption[];
  taxRate: number;
  prices: ArticlePrice[];
  priceWarnings: ArticleDetail['priceWarnings'];
  attributes: Record<string, FieldValue>;
  articleChanged: string | null;
  canSave: boolean;
}

/** Answer of GET /v1/articles/{id}/variants/generation. */
export interface VariantGenerationPlan {
  combinations: number;
  excluded: number | null;
  existing: number | null;
  otherVariants: number;
  outdatedVariants: number;
  mainVariantOutdated: boolean;
  confirmAbove: number;
  maxCombinations: number;
  tooMany: boolean;
}

/** Answer of one step (generate, numbers, apply-main-data). */
export interface VariantStep {
  offset: number;
  total: number;
  finished: boolean;
}

export interface VariantGenerateStep extends VariantStep {
  created: number[];
  mainVariant: number | null;
  skipped: number;
  errors: Array<{ index: number; code: string; number: string }>;
}

export interface VariantNumbersStep extends VariantStep {
  changed: number;
  errors: Array<{ variantId: number; number: string; code: string }>;
}

export interface VariantDeleteResult {
  deleted: number[];
  notFound: number[];
  refused: number[];
  remaining: number;
}
