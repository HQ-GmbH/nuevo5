// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shipping methods without a page: fields to send, cost table, days and holidays.
import { describe, expect, it } from 'vitest';
import type { ShippingMethod } from '../src/api/types/shipping-methods';
import { easterSunday, nextDates } from '../src/features/shipping-methods/holidays';
import texts from '../src/features/shipping-methods/i18n';
import { emptyCosts, endOf, errorKey, exampleCosts, hiddenErrors, offeredWeekdays, shippingBody, shippingState, sortCosts } from '../src/features/shipping-methods/shipping';

const METHOD = {
  id: 9, name: 'Standard', description: '', comment: '', statusLink: '', active: true, position: 1, type: 0, calculation: 0, surchargeCalculation: 0, taxId: null, shippingFreeFrom: null,
  shopId: null, customerGroupId: null, countryIds: [2, 3], paymentIds: [5], categoryIds: [], holidayIds: [], bindShippingFree: 0, bindInStock: 0, bindLastStock: false, timeFrom: null, timeTo: null,
  weekdayFrom: null, weekdayTo: null, weightFrom: null, weightTo: 31.5, priceFrom: null, priceTo: null,
  costs: [{ from: 0, to: 9.999, value: 4.9, factor: 0 }, { from: 10, to: null, value: 9.9, factor: 1.5 }],
  bindSql: null, calculationSql: null, hasBindSql: true, hasCalculationSql: false, sqlEditable: false, shopMissing: false, customerGroupMissing: false, currency: 'EUR', attributes: {}, changed: 'v1',
} as ShippingMethod;

describe('fields to send', () => {
  it('sends nothing for an unchanged shipping method, also not the hidden SQL', () => {
    const stored = shippingState(METHOD, 'de');
    expect(stored.weightTo).toBe('31,5');
    expect(shippingBody(stored, shippingState(METHOD, 'de'), false)).toEqual({});
    // another order of the same countries is no change
    expect(shippingBody(stored, { ...stored, countryIds: [3, 2] }, false)).toEqual({});
  });

  it('sends changed fields as numbers and unreadable ones as typed', () => {
    const stored = shippingState(METHOD, 'de');
    const edit = { ...shippingState(METHOD, 'de'), weightTo: '0,001', priceTo: 'abc', shippingFreeFrom: '1.000,50', timeFrom: '08:00' };
    expect(shippingBody(stored, edit, false)).toEqual({ weightTo: 0.001, priceTo: 'abc', shippingFreeFrom: 1000.5, timeFrom: '08:00' });
    expect(shippingBody(stored, { ...edit, weightTo: '', priceTo: '', shippingFreeFrom: '', timeFrom: '' }, false)).toEqual({ weightTo: null });
  });

  it('sends the costs with a new unit and for a new shipping method', () => {
    const stored = shippingState(METHOD, 'de');
    expect(shippingBody(stored, { ...stored, calculation: 1 }, false)).toEqual({ calculation: 1, costs: [{ from: 0, value: 4.9, factor: 0 }, { from: 10, value: 9.9, factor: 1.5 }] });
    const empty = shippingState(null, 'de');
    expect(shippingBody(empty, { ...empty, name: 'DHL' }, true)).toEqual({ name: 'DHL', costs: [{ from: 0, value: 0, factor: 0 }] });
  });
});

describe('cost table', () => {
  const rows = [{ from: '10', value: '9,90', factor: '10' }, { from: '0', value: '4,90', factor: '' }];

  it('ends a row where the next one starts', () => {
    expect([endOf(rows, 0, 1), endOf(rows, 1, 1)]).toEqual([null, 10]);
    expect(sortCosts(rows, 1).map(({ from }) => from)).toEqual(['0', '10']);
    expect(emptyCosts(2, 'de')[0]?.from).toBe('1');
  });

  it('calculates an example like the shop', () => {
    expect(exampleCosts(rows, 1, 9.99)).toBe(4.9);
    expect(exampleCosts(rows, 1, 100)).toBe(19.9);
    expect(exampleCosts([{ from: '5', value: '1', factor: '0' }], 0, 4)).toBeNull();
    // weights have three decimals: 9.9999 kg are 10 kg
    expect(exampleCosts(rows, 0, 9.9999)).toBe(10.9);
    // Below zero the shop charges nothing; a surcharge can be negative
    const negative = [{ from: '0', value: '5', factor: '-10' }];
    expect([exampleCosts(negative, 1, 20), exampleCosts(negative, 1, 100), exampleCosts(negative, 1, 100, 2)]).toEqual([3, 0, -5]);
  });
});

describe('errors', () => {
  it('names fields with an error that the type hides', () => {
    expect(hiddenErrors(1, ['weightTo', 'weightFrom', 'bindSql', 'name'])).toEqual(['weight', 'bindSql']);
    expect(hiddenErrors(2, ['description', 'weightTo'])).toEqual(['description']);
    expect(hiddenErrors(0, ['bindSql'])).toEqual([]);
    const known: Record<string, unknown> = texts.de.shippingMethod.field;
    for (const name of [...hiddenErrors(1, ['countryIds', 'paymentIds', 'shopId', 'customerGroupId', 'weekdayFrom', 'timeFrom', 'priceFrom', 'categoryIds', 'holidayIds']), ...hiddenErrors(3, ['statusLink', 'taxId'])]) {
      expect(known[name], name).toBeTypeOf('string');
    }
  });
});

describe('days', () => {
  it('names the days as the shop reads them', () => {
    expect(offeredWeekdays(null, null)).toHaveLength(7);
    expect(offeredWeekdays(1, 5)).toEqual([1, 2, 3, 4, 5]);
    expect(offeredWeekdays(6, null)).toEqual([6, 7]);
    // From Friday to Monday the shop leaves out both of them
    expect(offeredWeekdays(5, 1)).toEqual([6, 7]);
    expect(offeredWeekdays(7, 1)).toEqual([]);
  });

  it('knows the next dates of a holiday', () => {
    expect([2024, 2025, 2026, 2038].map((year) => easterSunday(year).toDateString().slice(4, 10))).toEqual(['Mar 31', 'Apr 20', 'Apr 05', 'Apr 25']);
    const today = new Date(2026, 11, 24);
    const text = (dates: Date[]): string[] => dates.map((date) => `${date.getFullYear()}-${date.getMonth() + 1}-${date.getDate()}`);
    expect(text(nextDates({ type: 'fixed', month: 12, day: 24 }, 2, today))).toEqual(['2026-12-24', '2027-12-24']);
    expect(text(nextDates({ type: 'easter', offset: -2 }, 2, today))).toEqual(['2027-3-26', '2028-4-14']);
    expect(nextDates({ type: 'other' }, 2, today)).toEqual([]);
  });
});

describe('texts', () => {
  it('has a text for every error of the table, the rules and the trial', () => {
    const keys = new Set(Object.keys(texts.de.shippingMethod.error).map((code) => `shippingMethod.error.${code}`));
    for (const code of ['starts_late', 'order', 'gap', 'overlap', 'open_end', 'below_from', 'time', 'decimals', 'language_shop', 'sql_privilege', 'sql_faulty', ...Object.keys(texts.de.shippingMethod.sql.problem).map((name) => `sql_${name}`)]) {
      expect(errorKey('shippingMethod', code, (key) => keys.has(key))).toBe(`shippingMethod.error.${code}`);
    }
    expect(errorKey('holiday', 'unknown', () => false)).toBe('form.error.invalid');
  });
});
