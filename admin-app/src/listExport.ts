// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Export of any list as CSV or XLSX (docs/backend/list-exports.md), used by components/ListExportButton.vue.
import type { FieldError } from './api/client';
import type { BackgroundRunFields } from './backgroundRuns';

export type ListExportFormat = 'csv' | 'xlsx';

export interface ListExportColumn {
  name: string;
  title: string;
}

/** Export of a list (GET /v1/list-exports/{id}). */
export interface ListExport extends BackgroundRunFields {
  id: number;
  list: string;
  format: ListExportFormat;
  status: 'open' | 'done';
  total: number;
  done: number;
  fileReady: boolean;
  personalData: boolean;
  createdAt: string;
  expiresAt: string;
}

export interface ListExportInput {
  list: string;
  query: string;
  format: ListExportFormat;
  language: 'de' | 'en';
  columns?: ListExportColumn[];
}

/** Column of a list as shown (ResourceList), with the fields of the export if they differ. */
export interface ListExportSource {
  key: string;
  title: string;
  /**
   * Fields of the rows to export instead of "key", e.g. a column "lastname" that is only the sort name and shows the
   * customer, or an amount with its currency
   */
  exportColumns?: ReadonlyArray<{ key: string; title: string }>;
}

/** Parameters of the page shown; an export has all rows. */
const PAGING = ['limit', 'page', 'after'];

/** Body of POST /v1/list-exports. Columns without a title (buttons of the row) are left out. */
export function exportInput(
  resource: string,
  query: URLSearchParams | string,
  columns: readonly ListExportSource[],
  format: ListExportFormat,
  locale: string,
): ListExportInput {
  const parameters = new URLSearchParams(query);
  PAGING.forEach((name) => parameters.delete(name));
  const named = columns
    .flatMap((column) => column.exportColumns ?? [column])
    .filter((column) => column.title.trim() !== '')
    .map((column) => ({ name: column.key, title: column.title }));
  return {
    list: resource,
    query: parameters.toString(),
    format,
    language: locale.toLowerCase().startsWith('en') ? 'en' : 'de',
    ...(named.length > 0 ? { columns: named } : {}),
  };
}

/**
 * The input without the columns the list does not know, e.g. a column the page calculates itself; null if the answer
 * 422 has other reasons or no column would be left.
 */
export function withoutUnknownColumns(input: ListExportInput, errors: readonly FieldError[]): ListExportInput | null {
  const unknown = new Set<number>();
  for (const error of errors) {
    const match = /^columns\.(\d+)\.name$/.exec(error.field);
    if (match === null || error.code !== 'unknown') {
      return null;
    }
    unknown.add(Number(match[1]));
  }
  const columns = (input.columns ?? []).filter((_, index) => !unknown.has(index));
  return unknown.size === 0 || columns.length === 0 ? null : { ...input, columns };
}

/** Titles of the columns that are not in the file, so that the page can name them. */
export function leftOutColumns(input: ListExportInput, reduced: ListExportInput): string[] {
  const kept = new Set((reduced.columns ?? []).map((column) => column.name));
  return (input.columns ?? []).filter((column) => !kept.has(column.name)).map((column) => column.title);
}

/** The exports with a new state of one of them; one the user has deleted meanwhile does not come back. */
export function withRun(runs: readonly ListExport[], run: ListExport, deleted: ReadonlySet<number>): ListExport[] {
  if (deleted.has(run.id)) {
    return [...runs];
  }
  return runs.some((item) => item.id === run.id) ? runs.map((item) => (item.id === run.id ? run : item)) : [run, ...runs];
}

/** Progress in percent. */
export function exportPercent(run: Pick<ListExport, 'done' | 'total' | 'status'>): number {
  return run.status === 'done' ? 100 : Math.min(99, Math.floor((run.done / Math.max(1, run.total)) * 100));
}
