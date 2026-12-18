// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { emptyFilters, formatDate, operatorFilters } from '../src/customers';

describe('formatDate', () => {
  it('shows the date of the value, not of UTC', () => {
    expect(formatDate('2026-01-15', 'de-DE')).toBe('15.01.2026');
    expect(formatDate(null, 'de-DE')).toBe('–');
    expect(formatDate('2026-01-15T10:00:00+00:00', 'de-DE')).toBe('–');
  });
});

describe('operatorFilters', () => {
  it('is empty without input', () => {
    expect(operatorFilters(emptyFilters())).toEqual({});
  });

  it('maps the filter panel to the list schema', () => {
    const state = { ...emptyFilters(), text: { city: ' Ham ', email: '' }, countryId: 2, shopId: null, birthdayFrom: '1980-01-01', birthdayTo: '1989-12-31', lockedUntilTo: '2026-13', firstLoginFrom: '2026-01-01' };
    expect(operatorFilters(state)).toEqual({
      city: { contains: 'Ham' },
      countryId: { eq: 2 },
      firstLogin: { gte: '2026-01-01' },
      birthday: { gte: '1980-01-01', lte: '1989-12-31' },
    });
  });
});
