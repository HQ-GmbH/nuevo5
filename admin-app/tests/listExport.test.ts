// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { exportInput, exportPercent, leftOutColumns, type ListExport, withoutUnknownColumns, withRun } from '../src/listExport';
import { amountExportColumns, customerExportColumns } from '../src/features/orders/orders';
import listExport from '../src/i18n/listExport';

const COLUMNS = [{ key: 'number', title: 'Nummer' }, { key: 'sum', title: 'Summe' }, { key: 'id', title: '' }];

describe('list export', () => {
  it('takes filters, search and sort, but not the page, and only columns with a title', () => {
    expect(exportInput('/customers', 'limit=25&page=3&sort=-id&q=a%26b&filter%5Bactive%5D=true', COLUMNS, 'csv', 'de')).toEqual({
      list: '/customers',
      query: 'sort=-id&q=a%26b&filter%5Bactive%5D=true',
      format: 'csv',
      language: 'de',
      columns: [{ name: 'number', title: 'Nummer' }, { name: 'sum', title: 'Summe' }],
    });
    expect(exportInput('/plugins', new URLSearchParams(), [], 'xlsx', 'en-GB')).toEqual({ list: '/plugins', query: '', format: 'xlsx', language: 'en' });
  });

  it('leaves out columns the list does not know, but no other error', () => {
    const input = exportInput('/customers', '', COLUMNS, 'csv', 'de');
    expect(withoutUnknownColumns(input, [{ field: 'columns.1.name', code: 'unknown' }])?.columns).toEqual([{ name: 'number', title: 'Nummer' }]);
    expect(withoutUnknownColumns(input, [{ field: 'columns.0.name', code: 'unknown' }, { field: 'columns.1.name', code: 'unknown' }])).toBeNull();
    expect(withoutUnknownColumns(input, [{ field: 'columns.1.name', code: 'unknown' }, { field: 'list', code: 'unknown' }])).toBeNull();
    expect(withoutUnknownColumns(input, [])).toBeNull();
  });

  it('names the columns that are not in the file', () => {
    const input = exportInput('/customers', '', COLUMNS, 'csv', 'de');
    const reduced = withoutUnknownColumns(input, [{ field: 'columns.1.name', code: 'unknown' }]);
    expect(reduced === null ? null : leftOutColumns(input, reduced)).toEqual(['Summe']);
  });

  it('exports other fields where the column of the page is only the name to sort by', () => {
    const t = (key: string): string => key;
    const columns = [
      { key: 'number', title: 'Nummer' },
      { key: 'lastname', title: 'Kunde', exportColumns: customerExportColumns(t) },
      { key: 'invoiceAmount', title: 'Betrag', exportColumns: amountExportColumns(t) },
      { key: 'actions', title: 'Aktionen', exportColumns: [] },
    ];
    expect(exportInput('/orders', '', columns, 'xlsx', 'de').columns?.map((column) => column.name)).toEqual([
      'number', 'customer.company', 'customer.firstname', 'customer.lastname', 'invoiceAmount', 'currency',
    ]);
  });

  it('does not bring back a deleted export when an answer arrives late', () => {
    const run = (id: number, done: number): ListExport => ({
      id, done, list: '/customers', format: 'csv', status: 'open', total: 9, fileReady: false, personalData: true, createdAt: '', expiresAt: '', background: true, backgroundError: null,
    });
    expect(withRun([run(1, 0)], run(1, 5), new Set())).toEqual([run(1, 5)]);
    expect(withRun([run(1, 0)], run(2, 0), new Set()).map((item) => item.id)).toEqual([2, 1]);
    expect(withRun([run(1, 0)], run(2, 5), new Set([2]))).toEqual([run(1, 0)]);
  });

  it('shows 100 percent only when the file is written', () => {
    expect(exportPercent({ status: 'open', done: 50, total: 200 })).toBe(25);
    expect(exportPercent({ status: 'open', done: 200, total: 200 })).toBe(99);
    expect(exportPercent({ status: 'open', done: 0, total: 0 })).toBe(0);
    expect(exportPercent({ status: 'done', done: 3, total: 3 })).toBe(100);
  });

  it('has the same texts in German and English', () => {
    const keys = (value: object): string[] => Object.entries(value).flatMap(([key, item]) => (typeof item === 'object' ? keys(item as object).map((child) => `${key}.${child}`) : [key]));
    expect(keys(listExport.en)).toEqual(keys(listExport.de));
  });
});
