// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { listQuery } from '../src/lists';
import { activeFilterCount, customerName, emptyOrderFilters, nextDay, orderOperatorFilters, positionMode } from '../src/orders';

describe('orders', () => {
  it('sends no filters for an empty panel', () => {
    expect(orderOperatorFilters(emptyOrderFilters())).toEqual({});
    expect(activeFilterCount(emptyOrderFilters())).toBe(0);
  });

  it('includes the whole last day of the range', () => {
    expect(nextDay('2026-02-28')).toBe('2026-03-01');
    expect(nextDay('2028-02-28')).toBe('2028-02-29');
    expect(nextDay('2026-12-31')).toBe('2027-01-01');
    expect(nextDay('31.12.2026')).toBeNull();
    expect(nextDay('')).toBeNull();
  });

  it('turns the panel into operator filters', () => {
    const state = { ...emptyOrderFilters(), from: '2026-01-01', to: '2026-01-31', orderStatusId: 0, paymentId: 5, customerGroupKey: 'EK', partnerId: 'abc', articleNumber: ' SW10001 ' };
    const filters = orderOperatorFilters(state);
    expect(filters).toEqual({
      // the API reads a date as midnight of that day
      orderTime: { gte: '2026-01-01', lt: '2026-02-01' },
      // status 0 ("open") is a real filter value, not "empty"
      orderStatusId: { eq: 0 },
      paymentId: { eq: 5 },
      customerGroupKey: { eq: 'EK' },
      partnerId: { eq: 'abc' },
      articleNumber: { contains: 'SW10001' },
    });
    expect(activeFilterCount(state)).toBe(7);
    expect(new URLSearchParams(listQuery({ page: 1, itemsPerPage: 25, sortBy: [], operatorFilters: filters })).get('filter[orderTime][lt]')).toBe('2026-02-01');
  });

  it('ignores invalid dates', () => {
    expect(orderOperatorFilters({ ...emptyOrderFilters(), from: '2026-1-1', to: 'x' })).toEqual({});
  });

  it('names position kinds and customers', () => {
    expect(positionMode(0)).toBe('product');
    expect(positionMode(4)).toBe('surcharge');
    expect(positionMode(10)).toBe('other');
    expect(customerName({ company: 'ACME', firstname: 'Max', lastname: 'Muster' })).toBe('Muster, Max');
    expect(customerName({ company: 'ACME', firstname: '', lastname: '' })).toBe('ACME');
    expect(customerName({ company: '', firstname: '', lastname: '' })).toBe('–');
    // the API sends empty texts as null
    expect(customerName({ company: null, firstname: '', lastname: '' })).toBe('–');
  });
});
