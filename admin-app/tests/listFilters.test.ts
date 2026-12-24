// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it, vi } from 'vitest';
import type { ListColumnSchema } from '../src/api/types/common';
import { canFilter, cellText, delayByKey, filterConditions, filterType, type ListFilter, readListUrl, renameSort, tableLength, writeListUrl } from '../src/lists';

function column(name: string, type: ListColumnSchema['type'], filters: string[], more: Partial<ListColumnSchema> = {}): ListColumnSchema {
  return { name, type, filters, sortable: true, searchable: false, ...more };
}
const columns = [
  column('name', 'string', ['eq', 'contains']),
  column('active', 'boolean', ['eq']),
  column('created', 'datetime', ['gte', 'lt']),
  column('day', 'date', ['lt', 'lte', 'gt', 'gte', 'eq']),
  column('status', 'integer', ['eq', 'in'], { options: [{ value: 1, label: 'Offen' }, { value: 2, label: 'Bezahlt' }] }),
  column('shopId', 'integer', ['eq']),
  column('fileSize', 'integer', ['gt', 'lt']),
];
const byName = (name: string): ListColumnSchema | undefined => columns.find((item) => item.name === name);
const filters: ListFilter[] = [
  ...['name', 'active', 'created', 'day', 'status', 'fileSize', 'unknown'].map((key) => ({ key, title: key })),
  { key: 'shopId', title: 'Shop', entity: 'shop' },
];
const filter = (key: string): ListFilter => filters.find((item) => item.key === key)!;

describe('filter bar', () => {
  it('takes the kind of input from the column', () => {
    expect(filters.map((item) => filterType(item, byName(item.key)))).toEqual(['text', 'boolean', 'date-range', 'date-range', 'select', 'number', 'text', 'entity']);
    expect(filterType({ key: 'name', title: '', type: 'select' }, byName('name'))).toBe('select');
  });

  it('offers only what the API can filter', () => {
    expect(filters.filter((item) => canFilter(item, byName(item.key))).map((item) => item.key)).toEqual(['name', 'active', 'created', 'day', 'status', 'shopId']);
  });

  it('includes the last day of a range', () => {
    const range = { from: '2026-01-01', to: '2026-01-31' };
    expect(filterConditions(filter('created'), byName('created'), range)).toEqual({ gte: '2026-01-01', lt: '2026-02-01' });
    expect(filterConditions(filter('day'), byName('day'), range)).toEqual({ gte: '2026-01-01', lte: '2026-01-31' });
    expect(filterConditions(filter('created'), byName('created'), { from: null, to: null })).toEqual({});
  });

  it('uses only operators of the column', () => {
    expect(filterConditions(filter('name'), byName('name'), 'tuch')).toEqual({ contains: 'tuch' });
    expect(filterConditions(filter('active'), byName('active'), false)).toEqual({ eq: 'false' });
    expect(filterConditions(filter('status'), byName('status'), 2)).toEqual({ eq: 2 });
    expect(filterConditions(filter('fileSize'), byName('fileSize'), 5)).toBeNull();
  });
});

describe('list state in the address', () => {
  const defaults = { itemsPerPage: 25, sortBy: [{ key: 'created', order: 'desc' as const }] };
  const state = {
    page: 3,
    itemsPerPage: 50,
    sortBy: [{ key: 'name', order: 'asc' as const }],
    search: 'tuch',
    filters: { active: false, created: { from: '2026-01-01', to: null }, status: 2, shopId: 4, name: 'a&b' },
  };

  it('is read as it was written', () => {
    for (const prefix of ['', 'o']) {
      const query = writeListUrl({}, prefix, state, defaults);
      expect(readListUrl(query, prefix, defaults, filters, columns)).toEqual(state);
    }
  });

  it('leaves out defaults and keeps parameters of others', () => {
    const clean = { page: 1, ...defaults, search: '', filters: { active: null } };
    expect(writeListUrl({ tab: 'x', 'o-page': '4', 'o-f.name': 'b', page: '2' }, 'o', clean, defaults)).toEqual({ tab: 'x', page: '2' });
  });

  it('ignores what does not fit, so an old link still opens the list', () => {
    const query = { page: '-1', limit: '9999', sort: '-fake,name', 'f.status': '9', 'f.created': 'gestern..', 'f.active': 'ja', 'f.shopId': 'x', 'f.unknown': '1' };
    expect(readListUrl(query, '', defaults, filters, columns)).toEqual({ page: 1, itemsPerPage: 25, sortBy: [{ key: 'name', order: 'asc' }], search: '', filters: {} });
  });

  it('finds a sort column under its former name', () => {
    const renamed = (query: Record<string, string>, prefix = ''): unknown => renameSort(query, prefix, { name: 'title' }, { sortBy: [{ key: 'title', order: 'asc' }] });
    expect(renamed({ sort: '-name', q: 'x' })).toEqual({ sort: '-title', q: 'x' });
    expect(renamed({ 'o-sort': 'active,-name,title', sort: 'name' }, 'o')).toEqual({ 'o-sort': 'active,-title', sort: 'name' });
    expect(renamed({ sort: 'name' })).toEqual({});
    expect([renamed({ sort: '-interval' }), renamed({})]).toEqual([{ sort: '-interval' }, {}]);
  });
});

describe('cells', () => {
  const context = { locale: 'de', currency: 'EUR', yes: 'Ja', no: 'Nein' };
  it('formats values and leaves empty ones empty', () => {
    expect(cellText(null, 'money', context)).toBe('');
    expect(cellText(12.5, 'money', context)).toMatch(/^12,50.€$/);
    expect(cellText('2026-01-15', 'date', context)).toBe('15.01.2026');
    expect(cellText(false, 'boolean', context)).toBe('Nein');
    expect(cellText(0, undefined, context)).toBe('0');
  });
});

describe('list in the page', () => {
  it('keeps the page of the address until the number of rows is known', () => {
    expect(tableLength(0, false, 3, 25)).toBe(75);
    expect(tableLength(0, false, 1, 25)).toBe(0);
    expect(tableLength(0, false, 3, -1)).toBe(0);
    expect(tableLength(10, true, 3, 25)).toBe(10);
  });

  it('waits for each filter on its own', () => {
    vi.useFakeTimers();
    const done: string[] = [];
    const typing = delayByKey(300);
    typing.run('name', () => done.push('n'));
    typing.run('name', () => done.push('na'));
    vi.advanceTimersByTime(100);
    typing.run('city', () => done.push('b'));
    vi.advanceTimersByTime(300);
    expect(done).toEqual(['na', 'b']);
    typing.run('name', () => done.push('late'));
    typing.clear();
    vi.advanceTimersByTime(300);
    expect(done).toEqual(['na', 'b']);
    vi.useRealTimers();
  });
});
