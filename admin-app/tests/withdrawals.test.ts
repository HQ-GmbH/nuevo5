// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { orderFiltersFromQuery, orderOperatorFilters } from '../src/features/orders/orders';
import { withdrawalExtent, withdrawalState } from '../src/features/orders/withdrawals';

describe('withdrawals', () => {
  it('are open until marked as processed or settled by the order', () => {
    const open = { processedAt: null };
    expect(withdrawalState(open, { statusId: 0, paymentStatusId: 17 })).toBe('open');
    expect(withdrawalState(open, { statusId: 4, paymentStatusId: 17 })).toBe('settled');
    expect(withdrawalState(open, { statusId: 0, paymentStatusId: 20 })).toBe('settled');
    expect(withdrawalState({ processedAt: '2026-12-01 10:00:00' }, { statusId: 4, paymentStatusId: 20 })).toBe('processed');
  });

  it('filter the order list', () => {
    const state = orderFiltersFromQuery({ openWithdrawal: '1' });
    expect(orderOperatorFilters(state)).toEqual({ openWithdrawal: { eq: 'true' } });
    expect(orderOperatorFilters({ ...state, withdrawal: 'processed' })).toEqual({ processedWithdrawal: { eq: 'true' } });
    expect(orderOperatorFilters(orderFiltersFromQuery({}))).toEqual({});
  });

  it('means the whole order without positions and text', () => {
    expect(withdrawalExtent({ positions: [], scope: '  ' })).toEqual([]);
  });

  it('lists the chosen positions and the free text', () => {
    expect(withdrawalExtent({ positions: [{ id: 3, number: 'SW10001', name: 'Becher', quantity: 2 }], scope: 'nur die blaue Farbe' })).toEqual([
      '2 × Becher (SW10001)',
      'nur die blaue Farbe',
    ]);
  });
});
