// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { withdrawalExtent } from '../src/features/orders/withdrawals';

describe('withdrawals', () => {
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
