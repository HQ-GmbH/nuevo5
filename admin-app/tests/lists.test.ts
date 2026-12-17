// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { listQuery } from '../src/lists';

describe('list query', () => {
  it('builds limit, page, sort, search and filters', () => {
    const query = new URLSearchParams(listQuery({
      page: 2,
      itemsPerPage: 50,
      sortBy: [{ key: 'active', order: 'desc' }, { key: 'label', order: 'asc' }],
      search: '  pay ',
      filters: { active: true, source: '', installed: null },
    }));
    expect(query.get('limit')).toBe('50');
    expect(query.get('page')).toBe('2');
    expect(query.get('sort')).toBe('-active,label');
    expect(query.get('q')).toBe('pay');
    expect(query.get('filter[active]')).toBe('true');
    expect(query.has('filter[source]')).toBe(false);
    expect(query.has('filter[installed]')).toBe(false);
  });

  it('keeps within the limits of the API', () => {
    const query = new URLSearchParams(listQuery({
      page: 0,
      itemsPerPage: -1,
      sortBy: [{ key: 'a' }, { key: 'b' }, { key: 'c' }, { key: 'd' }],
    }));
    expect(query.get('limit')).toBe('500');
    expect(query.get('page')).toBe('1');
    expect(query.get('sort')).toBe('a,b,c');
    expect(query.has('q')).toBe(false);
    expect(new URLSearchParams(listQuery({ page: 1, itemsPerPage: 1000, sortBy: [] }, 200)).get('limit')).toBe('200');
  });

  it('adds filters with operators and skips empty ones', () => {
    const query = new URLSearchParams(listQuery({
      page: 1,
      itemsPerPage: 25,
      sortBy: [],
      operatorFilters: { city: { contains: ' ham ' }, firstLogin: { gte: '2026-01-01', lte: '' }, countryId: { eq: 2 }, zipcode: { contains: null } },
    }));
    expect(query.get('filter[city][contains]')).toBe('ham');
    expect(query.get('filter[firstLogin][gte]')).toBe('2026-01-01');
    expect(query.has('filter[firstLogin][lte]')).toBe(false);
    expect(query.get('filter[countryId][eq]')).toBe('2');
    expect(query.has('filter[zipcode][contains]')).toBe(false);
  });
});
