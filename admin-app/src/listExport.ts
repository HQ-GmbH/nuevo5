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

/** Parameters of the page shown; an export has all rows. */
const PAGING = ['limit', 'page', 'after'];

/** Body of POST /v1/list-exports. Columns without a title (buttons of the row) are left out. */
export function exportInput(
  resource: string,
  query: URLSearchParams | string,
  columns: ReadonlyArray<{ key: string; title: string }>,
  format: ListExportFormat,
  locale: string,
): ListExportInput {
  const parameters = new URLSearchParams(query);
  PAGING.forEach((name) => parameters.delete(name));
  const named = columns.filter((column) => column.title.trim() !== '').map((column) => ({ name: column.key, title: column.title }));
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

/** Progress in percent. */
export function exportPercent(run: Pick<ListExport, 'done' | 'total' | 'status'>): number {
  return run.status === 'done' ? 100 : Math.min(99, Math.floor((run.done / Math.max(1, run.total)) * 100));
}
