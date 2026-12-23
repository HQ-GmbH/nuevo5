// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Reports (docs/admin-api/reports.md)

export type ReportValueType = 'day' | 'month' | 'week' | 'weekday' | 'hour' | 'text' | 'integer' | 'decimal' | 'money' | 'percent' | 'url';
export type ReportValue = string | number | boolean | null;
export type ReportRow = Record<string, ReportValue>;

export interface ReportEntry {
  name: string;
  plugin: string | null;
  label: string;
  hint: string;
  note: string | null;
  group: string;
  /** Can be limited to shops */
  shops: boolean;
  /** Gross or net can be chosen */
  amounts: boolean;
  maxDays: number;
  /** false: only opened from a row of another report */
  listed: boolean;
  /** Rows can be limited by a text */
  searchable?: boolean;
}

export interface ReportGroup {
  name: string;
  label: string;
  reports: ReportEntry[];
}

export interface ReportColumn {
  name: string;
  type: ReportValueType;
  label: string;
  help: string | null;
  shopId: number | null;
  sortable: boolean;
  /** Key in the rows with the id of the article */
  article: string | null;
}

export interface ReportMeasure {
  label: string;
  valueType: ReportValueType;
  series: Array<{ name: string; label: string; values: Array<number | null> }>;
  /** label null: the sum of all others */
  shares: Array<{ label: string | null; value: number }>;
}

export interface ReportChart {
  type: 'lines' | 'columns' | 'shares';
  categoryType: ReportValueType;
  categoryLabel: string;
  categories: Array<string | number>;
  measures: ReportMeasure[];
}

export interface ReportDrill {
  report: string;
  label: string;
  /** Key in the rows with the value for "parent" */
  key: string;
  /** Key in the rows that is true if the row can be opened; null: every row */
  when: string | null;
}

export interface ReportData {
  report: ReportEntry;
  from: string;
  to: string;
  shops: number[];
  amount: 'gross' | 'net' | null;
  currency: string;
  columns: ReportColumn[];
  rows: ReportRow[];
  totals: Record<string, number | null>;
  sort: string | null;
  chart: ReportChart | null;
  drills: ReportDrill[];
  path: Array<{ parent: string; label: string }>;
  page: number;
  limit: number;
  total: number;
}
