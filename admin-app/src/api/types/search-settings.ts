// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { ProductCondition, ProductConditionOptions } from './product-streams';

/** Where the search looks (schema SearchField). */
export interface SearchField {
  id: number;
  name: string;
  relevance: number;
  tableId: number;
  table: string;
  field: string;
  doNotSplit: boolean;
}

export interface SearchFieldDetail extends SearchField {
  changed: string;
  /** Only after saving: the index has to be built again */
  rebuildNeeded?: boolean;
}

export interface SearchTable {
  id: number;
  table: string;
  columns: Array<{ name: string; text: boolean; label: string | null }>;
}

export interface SearchIndexStatus {
  lastUpdate: string | null;
  runId: number | null;
  elasticsearch: boolean;
  enterpriseSearch: boolean;
}

export type FacetMode = 'value_list' | 'radio' | 'boolean' | 'range';

export interface ArticleField {
  name: string;
  label: string;
  help: string | null;
  input: 'text' | 'number' | 'date' | 'datetime' | 'boolean' | 'select' | 'entity';
  modes: FacetMode[];
}

export type NewFacetType = 'attribute' | 'combined';

interface FacetBase {
  id: number;
  name: string;
  active: boolean;
  displayInCategories: boolean;
  deletable: boolean;
  /** e.g. "price"; "unknown" for a filter of a plugin */
  type: string;
  className: string | null;
}

export interface FacetSummary extends FacetBase {
  label: string | null;
  field: string | null;
  mode: string | null;
  categoryCount: number;
  inSearch: boolean;
}

/** Only the settings of the type are there (docs/admin-api/search-settings.md). */
export interface FacetSettings {
  label?: string;
  depth?: number | null;
  suffix?: string;
  digits?: number | null;
  groupIds?: number[];
  expandGroupIds?: number[];
  field?: string;
  mode?: string;
  parameter?: string;
  template?: string | null;
  streamId?: number | null;
  conditions?: ProductCondition[];
  unsupportedConditions?: string[];
}

export interface Facet extends FacetBase {
  changed: string;
  defaultLabel: string | null;
  settings: FacetSettings;
}

export interface PreviewContextOptions {
  currencies: Array<{ id: number; name: string }>;
  customerGroups: Array<{ key: string; name: string }>;
}

interface Choice {
  id: number;
  name: string;
}

export interface FacetFormOptions extends PreviewContextOptions {
  attributeFields: ArticleField[];
  conditions: ProductConditionOptions;
  variantGroups: Choice[];
  streams: Choice[];
}

export interface PreviewArticles {
  items: Array<{ id: number; number: string; name: string; stock: number; price: number | null }>;
  total: number;
  currency: string;
}

export interface FacetView {
  kind: 'list' | 'radio' | 'checkbox' | 'range' | 'tree' | 'rating' | 'other';
  label: string;
  values: string[];
  valueCount: number;
  min: number | null;
  max: number | null;
  suffix: string;
  digits: number;
}

export interface FacetPreview {
  /** false: the shop cannot create the filter, e.g. because its plugin is not active */
  available: boolean;
  facets: FacetView[];
  articles: PreviewArticles | null;
}

export type SortDirection = 'ASC' | 'DESC';

export interface SortingCriterion {
  type: string;
  direction?: SortDirection;
  /** Free text field, only for "attribute" */
  field?: string;
  /** Stored class name, only for "unknown" */
  key?: string;
}

interface SortingBase {
  id: number;
  label: string;
  /** Delivered text, which the shop translates itself */
  defaultLabel: boolean;
  active: boolean;
  displayInCategories: boolean;
  criteria: SortingCriterion[];
}

export interface SortingSummary extends SortingBase {
  categoryCount: number;
  inSearch: boolean;
}

export interface Sorting extends SortingBase {
  changed: string;
  streamCount: number;
}

export interface SortingFormOptions extends PreviewContextOptions {
  criteria: Array<{ type: string; directions: SortDirection[] }>;
  attributeFields: ArticleField[];
}
