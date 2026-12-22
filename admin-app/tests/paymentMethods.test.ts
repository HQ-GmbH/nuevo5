// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Payment methods: changes to send, amounts, and that "nowhere chosen" never becomes "everywhere" unnoticed.
import { describe, expect, it } from 'vitest';
import type { PaymentMethod } from '../src/api/types/payment-methods';
import { amountText, exampleSurcharge, missingChoice, parseAmount, paymentBody, paymentState, suggestName } from '../src/features/payment-methods/payment';

const METHOD: PaymentMethod = {
  id: 5, name: 'prepayment', description: 'Vorkasse', additionalDescription: '<p>Text</p>', active: true, position: 1, esdActive: false, mobileInactive: false,
  surcharge: -2.5, debitPercent: 1.125, countryIds: [2], shopIds: [], countrySurcharges: [{ iso: 'DE', amount: 3 }, { iso: 'ZZ', amount: null }],
  class: 'prepayment', template: 'prepayment.tpl', table: '', embedIFrame: '', owner: 'core', plugin: null, action: '', lockedFields: [], deletable: false,
  fallbackShops: [], shippingMethods: { count: 1, examples: ['Standard'] }, riskRuleCount: 0, currency: 'EUR', attributes: { attr1: 'a' }, changed: 'x',
};

describe('amounts', () => {
  it('reads discounts and keeps the decimals of old values', () => {
    expect(parseAmount('-2,50')).toBe(-2.5);
    expect(parseAmount('−1.000,5')).toBe(-1000.5);
    expect(parseAmount('abc')).toBeNull();
    expect(amountText(-2.5, 'de')).toBe('-2,50');
    expect(amountText(1.1, 'en')).toBe('1.10');
    expect(amountText(1.125, 'de')).toBe('1,1250');
    expect(amountText(null, 'de')).toBe('');
  });

  it('calculates the example of the summary', () => {
    const edit = { ...paymentState(null, 'de'), surcharge: '1,50', debitPercent: '-2' };
    expect(exampleSurcharge(edit, 100)).toBe(-0.5);
    expect(exampleSurcharge({ ...edit, surcharge: 'x' }, 100)).toBeNull();
  });
});

describe('payment method', () => {
  it('sends only what the user has changed', () => {
    const stored = paymentState(METHOD, 'de');
    const edit = paymentState(METHOD, 'de');
    expect(paymentBody(stored, edit, false)).toEqual({});
    edit.surcharge = '-3';
    edit.attributes.attr1 = 'b';
    expect(paymentBody(stored, edit, false)).toEqual({ surcharge: -3, attributes: { attr1: 'b' } });
  });

  it('sends a text that is no amount as typed, so that the server names the field', () => {
    const stored = paymentState(METHOD, 'de');
    expect(paymentBody(stored, { ...stored, surcharge: 'viel' }, false)).toEqual({ surcharge: 'viel' });
  });

  it('applies everywhere only if the user has chosen that', () => {
    const stored = paymentState(METHOD, 'de');
    expect(stored.limitCountries).toBe(true);
    expect(stored.limitShops).toBe(false);
    expect(paymentBody(stored, { ...stored, limitCountries: false }, false)).toEqual({ countryIds: [] });
    expect(missingChoice({ ...stored, countryIds: [] })).toEqual({ countries: true, shops: false });
    expect(missingChoice({ ...stored, countryIds: [], limitCountries: false })).toEqual({ countries: false, shops: false });
  });

  it('names a new one', () => {
    const stored = paymentState(null, 'de');
    expect(paymentBody(stored, { ...stored, description: ' Rechnung ', name: 'invoice2' }, true)).toEqual({ description: 'Rechnung', name: 'invoice2' });
    expect(suggestName('Kauf auf Rechnung (für Geschäftskunden)')).toBe('kauf_auf_rechnung_fuer_geschaeftskunden');
  });
});
