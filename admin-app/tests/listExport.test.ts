// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { exportInput, exportPercent, withoutUnknownColumns } from '../src/listExport';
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
