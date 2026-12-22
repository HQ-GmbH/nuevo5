// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it, vi } from 'vitest';
import type { MoveStep, TaxRule } from '../src/api/types/taxes-customer-groups';
import { copyDiscounts, discounted, errorKey, gross, losesOss, moveCustomers, placeOf, ruleScope, sortRules, tierPreview, toNumber } from '../src/features/taxes-customer-groups/groups';

function rule(values: Partial<TaxRule>): TaxRule {
  return {
    id: 1, name: 'rule', rate: 20, active: true, customerGroupId: 1, customerGroup: 'Shop', areaId: null, area: null, countryId: null, country: null,
    stateId: null, state: null, ossSuggestion: false, issue: null, changed: 'h:1', ...values,
  };
}

describe('tax rules', () => {
  it('names the most specific condition', () => {
    expect(ruleScope(rule({}))).toBe('everywhere');
    expect(ruleScope(rule({ areaId: 3 }))).toBe('area');
    expect(ruleScope(rule({ areaId: 3, countryId: 23 }))).toBe('country');
    expect(ruleScope(rule({ areaId: 3, countryId: 2, stateId: 5 }))).toBe('state');
  });

  it('sends only what the chosen place asks for', () => {
    const place = { areaId: 3, countryId: 23, stateId: 5 };
    expect(placeOf('everywhere', place)).toEqual({ areaId: null, countryId: null, stateId: null });
    expect(placeOf('area', place)).toEqual({ areaId: 3, countryId: null, stateId: null });
    // the zone follows from the country on the server
    expect(placeOf('country', place)).toEqual({ areaId: null, countryId: 23, stateId: null });
    expect(placeOf('state', place)).toEqual({ areaId: null, countryId: 23, stateId: 5 });
  });

  it('sorts by customer group and in the order the shop prefers', () => {
    const rules = [
      rule({ id: 1, customerGroupId: 2 }), rule({ id: 2 }), rule({ id: 3, areaId: 3, area: 'Europa' }),
      rule({ id: 4, areaId: 3, countryId: 9, country: 'Polen' }), rule({ id: 5, areaId: 3, countryId: 8, country: 'Belgien' }),
      rule({ id: 6, areaId: 1, countryId: 2, country: 'Deutschland', stateId: 3, state: 'Bayern' }),
    ];
    expect(sortRules(rules).map(({ id }) => id)).toEqual([6, 5, 4, 3, 2, 1]);
  });

  it('warns only if an OSS suggestion gets another country or customer group', () => {
    const oss = rule({ ossSuggestion: true, areaId: 3, countryId: 23 });
    expect(losesOss(oss, { countryId: 23, customerGroupId: 1 })).toBe(false);
    expect(losesOss(oss, { countryId: 24, customerGroupId: 1 })).toBe(true);
    expect(losesOss(oss, { countryId: 23, customerGroupId: 2 })).toBe(true);
    expect(losesOss({ ...oss, ossSuggestion: false }, { countryId: 24, customerGroupId: 1 })).toBe(false);
    expect(losesOss(null, { countryId: 24, customerGroupId: 1 })).toBe(false);
  });
});

describe('amounts', () => {
  it('reads number fields', () => {
    expect([toNumber('19'), toNumber('4,9'), toNumber(' 7.5 '), toNumber(0), toNumber(''), toNumber(null), toNumber('x'), toNumber(Number.NaN)]).toEqual([19, 4.9, 7.5, 0, null, null, null, null]);
  });

  it('calculates examples in cents', () => {
    expect(gross(100, 19)).toBe(119);
    expect(gross(19.99, 7)).toBe(21.39);
    expect(discounted(100, 2.5)).toBe(97.5);
    expect(discounted(9.99, 100)).toBe(0);
  });

  it('turns discounts into ranges', () => {
    expect(tierPreview([], 1, 1)).toEqual([]);
    expect(tierPreview([{ from: '10', discount: '5' }, { from: 5, discount: 3 }], 1, 1)).toEqual([
      { from: 1, to: 4, discount: 0 }, { from: 5, to: 9, discount: 3 }, { from: 10, to: null, discount: 5 },
    ]);
    expect(tierPreview([{ from: 0, discount: 1 }, { from: 100, discount: 2 }], 0, 0.01)).toEqual([
      { from: 0, to: 99.99, discount: 1 }, { from: 100, to: null, discount: 2 },
    ]);
    // incomplete, repeated and too small rows are left out
    expect(tierPreview([{ from: null, discount: 1 }, { from: 1, discount: 2 }, { from: 1, discount: 9 }, { from: 0, discount: 9 }], 1, 1)).toEqual([{ from: 1, to: null, discount: 2 }]);
  });

  it('copies the discounts of a customer group', () => {
    const rows = [{ customerGroupId: 1, from: 5 }, { customerGroupId: 2, from: 7 }, { customerGroupId: 1, from: 9 }];
    expect(copyDiscounts(rows, 1, [1, 2, 3], (row, customerGroupId) => ({ ...row, customerGroupId }))).toEqual([
      { customerGroupId: 1, from: 5 }, { customerGroupId: 1, from: 9 },
      { customerGroupId: 2, from: 5 }, { customerGroupId: 2, from: 9 },
      { customerGroupId: 3, from: 5 }, { customerGroupId: 3, from: 9 },
    ]);
  });
});

describe('moving customers', () => {
  const step = (values: Partial<MoveStep>): MoveStep => ({ moved: 0, failed: [], lastId: 0, remaining: 0, finished: false, ...values });

  it('repeats with the last id until everything is done', async () => {
    const request = vi.fn()
      .mockResolvedValueOnce(step({ moved: 49, failed: [{ id: 7, number: '20007' }], lastId: 60, remaining: 3 }))
      .mockResolvedValueOnce(step({ moved: 3, lastId: 64, finished: true }));
    const progress = vi.fn();
    expect(await moveCustomers(request, progress)).toEqual({ moved: 52, failed: [{ id: 7, number: '20007' }] });
    expect(request.mock.calls).toEqual([[0], [60]]);
    expect(progress.mock.calls).toEqual([[49, 3], [52, 0]]);
  });

  it('stops if a step does not get ahead', async () => {
    const request = vi.fn().mockResolvedValue(step({ remaining: 5 }));
    await moveCustomers(request, () => undefined);
    expect(request).toHaveBeenCalledTimes(1);
  });
});

it('prefers the error texts of this module', () => {
  const known = ['groupForm.error.key_in_use', 'groupForm.error.duplicate', 'form.error.duplicate', 'form.error.min'];
  expect(['key_in_use', 'duplicate', 'min', 'strange'].map((code) => errorKey(code, (key) => known.includes(key))))
    .toEqual(['groupForm.error.key_in_use', 'groupForm.error.duplicate', 'form.error.min', 'form.error.invalid']);
});
