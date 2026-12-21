// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it, vi } from 'vitest';
import { addressBody, addressState, attributeFormFields, axisTicks, bankDataState, changedFields, countCustomerFilters, editState, emptyFilters, formatDate, formatMoney, formatMonth, formatTick, generatePassword, isShopUrl, openShopAsCustomer, operatorFilters, paymentChanges, splitErrors } from '../src/features/customers/customers';
import type { CustomerDetail } from '../src/api/types/customers';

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

describe('customer form (C3a2)', () => {
  const stored = editState({
    id: 1, number: 'K1', email: 'a@example.org', active: true, guest: false, customerGroupKey: 'EK', languageShopId: 1,
    languageShop: 'Deutsch', shopId: 1, shop: 'Deutsch', language: 'Deutsch', salutation: 'mr', title: null,
    firstname: 'Max', lastname: 'Probe', birthday: null, internalComment: '', newsletter: false, lockedUntil: null,
    firstLogin: null, lastLogin: null, changed: '2026-12-17 10:00:00',
    stats: { orderCount: 0, amount: 0, paymentFailureAmount: 0 }, streams: [], defaultBillingAddress: null,
    defaultShippingAddress: null, paymentId: 5, paymentData: [], attributes: {}, canLoginAs: false,
  });

  it('sends only changed fields, an empty birthday as null', () => {
    expect(changedFields(stored, { ...stored, firstname: 'Moritz', birthday: '' })).toEqual({ firstname: 'Moritz' });
    expect(changedFields({ ...stored, birthday: '1990-01-01' }, { ...stored, birthday: '' })).toEqual({ birthday: null });
  });

  it('sends all filled fields for a new customer', () => {
    const fresh = { ...editState(null), email: 'b@example.org', customerGroupKey: 'EK', languageShopId: 2 };
    expect(changedFields(null, fresh)).toEqual({ email: 'b@example.org', active: true, customerGroupKey: 'EK', languageShopId: 2 });
  });

  it('splits field errors by part of the form', () => {
    expect(splitErrors([
      { field: 'email', code: 'taken' },
      { field: 'attributes.color', code: 'type' },
      { field: 'billingAddress.street', code: 'required' },
    ])).toEqual({ customer: { email: 'taken' }, attributes: { color: 'type' }, address: { street: 'required' } });
  });

  it('turns free text fields into form fields with values', () => {
    const fields = attributeFormFields([
      { name: 'color', type: 'text', label: 'Farbe', help: null, required: false, scope: 'record', default: null, readOnly: false, translatable: false },
      { name: 'vip', type: 'boolean', label: 'VIP', help: null, required: false, scope: 'record', default: null, readOnly: false, translatable: false },
    ], { color: 'rot' });
    expect(fields.map((field) => field.value)).toEqual(['rot', false]);
  });

  it('generates passwords of at least 12 characters from the given random source', () => {
    const password = generatePassword(8, (array) => { array.fill(0); });
    expect(password).toBe('aaaaaaaaaaaa');
    expect(generatePassword(16)).toMatch(/^[a-zA-Z2-9]{16}$/);
  });
});

describe('addresses (C3a3)', () => {
  it('starts with the default country and keeps text fields as strings', () => {
    const state = addressState(null, 2);
    expect(state.countryId).toBe(2);
    expect(state.street).toBe('');
    expect(addressState({ street: 'Weg 1', countryId: 5, stateId: 7, company: null }).company).toBe('');
  });

  it('leaves empty fields out and takes the name of the person if the address has none', () => {
    const state = { ...addressState(null, 2), street: ' Weg 1 ', city: 'Leipzig', zipcode: '04109' };
    expect(addressBody(state, { salutation: 'mr', firstname: 'Max', lastname: 'Probe', title: '' })).toEqual({
      salutation: 'mr', firstname: 'Max', lastname: 'Probe', street: 'Weg 1', zipcode: '04109', city: 'Leipzig', countryId: 2,
    });
    expect(addressBody({ ...state, firstname: 'Lea' }, { firstname: 'Max' }).firstname).toBe('Lea');
  });
});

describe('orders (C3a4)', () => {
  it('divides the value axis into clean steps', () => {
    expect(axisTicks(0)).toEqual([0]);
    expect(axisTicks(100.5)).toEqual([0, 50, 100, 150]);
    expect(axisTicks(20)).toEqual([0, 5, 10, 15, 20]);
    expect(axisTicks(1234)).toEqual([0, 500, 1000, 1500]);
    for (const max of [1, 7, 99, 12345, 987654]) {
      const ticks = axisTicks(max);
      expect(ticks[ticks.length - 1]).toBeGreaterThanOrEqual(max);
      expect(ticks.length).toBeLessThanOrEqual(6);
    }
  });

  it('formats money, months and ticks', () => {
    expect(formatMoney(1234.5, 'EUR', 'de-DE').replace(/\s/g, ' ')).toBe('1.234,50 €');
    expect(formatMoney(1234.5, 'xx', 'de-DE')).toBe('1.234,50');
    expect(formatMonth('2026-03', 'de-DE', 'long')).toBe('März 2026');
    expect(formatMonth('kaputt', 'de-DE')).toBe('kaputt');
    expect(formatTick(2000, 4000, 'de-DE')).toBe('2.000');
    expect(formatTick(20000, 40000, 'en-GB')).toMatch(/^20k$/i);
  });
});

describe('payment (C3a7)', () => {
  const sepa = { paymentId: 6, kind: 'sepa' as const, iban: 'DE89370400440532013000', bic: '', bankName: 'Bank', useBillingData: true, accountNumber: '', bankCode: '', accountHolder: '' };
  const customer = { paymentId: 5, paymentData: [sepa] } as unknown as CustomerDetail;

  it('takes the stored bank data of the chosen payment method', () => {
    expect(bankDataState(customer, 6).iban).toBe('DE89370400440532013000');
    expect(bankDataState(customer, 5)).toEqual({ iban: '', bic: '', bankName: '', useBillingData: false, accountNumber: '', bankCode: '', accountHolder: '' });
  });

  it('sends only what changed', () => {
    expect(paymentChanges(customer, 5, null, bankDataState(customer, 5))).toEqual({});
    expect(paymentChanges(customer, 6, 'sepa', bankDataState(customer, 6))).toEqual({
      paymentId: 6,
      paymentData: { iban: 'DE89370400440532013000', bic: '', bankName: 'Bank', useBillingData: true },
    });
    const withSepa = { ...customer, paymentId: 6 } as CustomerDetail;
    expect(paymentChanges(withSepa, 6, 'sepa', bankDataState(withSepa, 6))).toEqual({});
    expect(paymentChanges(withSepa, 6, 'sepa', { ...bankDataState(withSepa, 6), bic: 'COBADEFFXXX' }).paymentData?.bic).toBe('COBADEFFXXX');
  });

  it('sends the method of a new customer, bank data only when filled in', () => {
    expect(paymentChanges(null, null, null, bankDataState(null, null))).toEqual({});
    expect(paymentChanges(null, 7, 'debit', bankDataState(null, 7))).toEqual({ paymentId: 7 });
    const data = { ...bankDataState(null, 7), accountNumber: '123', bankCode: '370', bankName: 'B', accountHolder: 'A' };
    expect(paymentChanges(null, 7, 'debit', data)).toEqual({ paymentId: 7, paymentData: { accountNumber: '123', bankCode: '370', bankName: 'B', accountHolder: 'A' } });
  });
});

describe('log in as customer (C3a8)', () => {
  const link = { url: 'https://shop.example.org/en/loginascustomer?customerId=7&token=nv5cl_x', expiresIn: 60, shop: { id: 2, name: 'English' } };

  interface FakeTab {
    opener: unknown;
    replaced: string[];
    closed: boolean;
    location: { replace: (url: string) => void };
    close: () => void;
  }

  function fakeTab(): Window & FakeTab {
    const tab: FakeTab = {
      opener: {},
      replaced: [],
      closed: false,
      location: { replace: (url: string) => { tab.replaced.push(url); } },
      close: () => { tab.closed = true; },
    };
    return tab as unknown as Window & FakeTab;
  }

  it('accepts only http(s) addresses', () => {
    expect(isShopUrl(link.url)).toBe(true);
    expect(isShopUrl('http://localhost/loginascustomer')).toBe(true);
    expect(isShopUrl('javascript:alert(1)')).toBe(false);
    expect(isShopUrl('/relative')).toBe(false);
  });

  it('opens the tab first, without opener, then loads the link', async () => {
    const tab = fakeTab();
    const calls: string[] = [];
    const open = vi.fn((url: string, target: string) => { calls.push(`open ${url} ${target}`); return tab; });
    const request = vi.fn(async () => { calls.push('request'); return link; });

    await expect(openShopAsCustomer(request, open)).resolves.toBe(true);
    expect(calls).toEqual(['open about:blank _blank', 'request']);
    expect(tab.opener).toBeNull();
    expect(tab.replaced).toEqual([link.url]);
    expect(tab.closed).toBe(false);
  });

  it('asks for no link when the tab is blocked', async () => {
    const request = vi.fn(async () => link);
    await expect(openShopAsCustomer(request, () => null)).resolves.toBe(false);
    expect(request).not.toHaveBeenCalled();
  });

  it('closes the tab when the request fails or the address is not valid', async () => {
    const failing = fakeTab();
    await expect(openShopAsCustomer(async () => { throw new Error('403'); }, () => failing)).rejects.toThrow('403');
    expect(failing.closed).toBe(true);
    expect(failing.replaced).toEqual([]);

    const invalid = fakeTab();
    await expect(openShopAsCustomer(async () => ({ ...link, url: 'javascript:alert(1)' }), () => invalid)).rejects.toThrow();
    expect(invalid.closed).toBe(true);
    expect(invalid.replaced).toEqual([]);
  });
});

describe('countCustomerFilters', () => {
  it('counts the filled fields of the filter panel', () => {
    expect(countCustomerFilters(emptyFilters())).toBe(0);
    expect(countCustomerFilters({ ...emptyFilters(), text: { city: ' Berlin ', email: '  ' }, shopId: 1, birthdayFrom: '2000-01-01', birthdayTo: '2000-1' })).toBe(3);
  });
});
