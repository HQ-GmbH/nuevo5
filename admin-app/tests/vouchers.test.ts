// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Vouchers: form state, changes to send, patterns of codes and texts.
import { describe, expect, it } from 'vitest';
import type { Voucher } from '../src/api/types/vouchers';
import texts from '../src/features/vouchers/i18n';
import module from '../src/features/vouchers/module';
import { copyState, endedValidity, exampleCode, patternProblem, replacePlan, voucherBody, voucherState } from '../src/features/vouchers/vouchers';

const voucher: Voucher = {
  id: 5, description: 'Sommer', type: 'none', mode: 'general', voucherCode: 'SOMMER10', orderCode: 'GS-1', numberOfUnits: 100, perCustomer: 1, percental: false, value: 10, minimumCharge: 49.9,
  shippingFree: false, validFrom: '2026-06-01', validTo: null, tax: 'default', manufacturerId: null, strict: false, articleNumbers: ['SW1'], shopId: null, customerGroupId: null,
  customerStreamIds: [], currency: 'EUR', redeemed: 3, status: 'active', codes: null, run: null, attributes: { attr1: 'x' }, changed: 'h:1',
};

function keys(value: unknown, prefix = ''): string[] {
  return typeof value === 'object' && value !== null ? Object.entries(value).flatMap(([key, child]) => keys(child, `${prefix}.${key}`)) : [prefix];
}

describe('vouchers', () => {
  it('sends only the changed fields', () => {
    const stored = voucherState(voucher, 'de');
    expect(stored.minimumCharge).toBe('49,90');
    expect(voucherBody(stored, voucherState(voucher, 'de'))).toEqual({});
    const edit = { ...voucherState(voucher, 'de'), value: '12,50', numberOfUnits: '', validity: { from: null, to: '2026-12-31' }, attributes: { attr1: 'y' } };
    expect(voucherBody(stored, edit)).toEqual({ value: 12.5, numberOfUnits: null, validFrom: null, validTo: '2026-12-31', attributes: { attr1: 'y' } });
    // cannot be read: the server names the field
    expect(voucherBody(stored, { ...stored, value: 'zehn', perCustomer: '1,5' })).toEqual({ value: 'zehn', perCustomer: '1,5' });
  });

  it('leaves out what belongs to a general code', () => {
    const edit = { ...voucherState(null, 'de'), description: ' Karte ', mode: 'individual' as const, voucherCode: 'X', orderCode: 'GS-2', value: '5' };
    const body = voucherBody(null, edit);
    expect(body).toMatchObject({ description: 'Karte', type: 'discount', mode: 'individual', orderCode: 'GS-2', value: 5 });
    expect(Object.keys(body)).not.toEqual(expect.arrayContaining(['voucherCode']));
    expect(body).not.toHaveProperty('numberOfUnits');
    expect(body).not.toHaveProperty('minimumCharge');
  });

  it('copies everything except code and order number', () => {
    const copy = copyState(voucher, 'Kopie von Sommer', 'en');
    expect(copy).toMatchObject({ type: 'none', description: 'Kopie von Sommer', voucherCode: '', orderCode: '', numberOfUnits: '100', value: '10.00', articleNumbers: ['SW1'], attributes: { attr1: 'x' } });
    expect(copyState({ ...voucher, mode: 'individual', voucherCode: null }, 'K', 'en').numberOfUnits).toBe('');
  });

  it('ends a voucher yesterday, also a planned one', () => {
    const today = new Date(2026, 0, 1);
    expect(endedValidity({ from: '2025-06-01', to: null }, today)).toEqual({ from: '2025-06-01', to: '2025-12-31' });
    expect(endedValidity({ from: '2026-06-01', to: '2026-07-01' }, today)).toEqual({ from: '2025-12-31', to: '2025-12-31' });
  });

  it('checks patterns as the server does', () => {
    expect(patternProblem('SUMMER-%s%s%s%s%d%d', 100)).toBeNull();
    expect(patternProblem('%S%D%d%d%d', 26)).toBeNull();
    expect(patternProblem('%d%d%d%d', 1)).toBeNull();
    expect(patternProblem('%d%d%d%d', 2)).toBe('too_simple');
    for (const pattern of ['SUMMER', '%d%d%d%d%d %d', '%x%d%d%d%d%d', 'Ü%d%d%d%d%d', '%d'.repeat(101)]) {
      expect(patternProblem(pattern, 1), pattern).toBe('invalid');
    }
    expect(patternProblem('', 1000000)).toBeNull();
  });

  it('shows examples of the codes', () => {
    expect(exampleCode('A-%s%d')).toMatch(/^A-[A-Z][0-9]$/);
    expect(exampleCode()).toMatch(/^[A-HJ-NP-Z2-9]{10}$/);
    expect(exampleCode('Ü')).toBe('');
  });

  it('keeps codes in carts when replacing', () => {
    expect(replacePlan({ total: 10, free: 6, reserved: 1, redeemed: 3, inCart: 2 })).toEqual({ removed: 4, kept: 6 });
  });

  it('loads the texts of the background processing, also without the list of codes', async () => {
    const files = await Promise.all(module.messages.map((load) => load()));
    const known = files.flatMap((file) => keys(file.default.de));
    expect(known).toContain('.backgroundRuns.staleTitle');
    expect(known).toContain('.backgroundRuns.errors.codes_exhausted');
    expect(known).toContain('.run.stop');
  });

  it('has the same texts in both languages and replaces the classic module', () => {
    expect(keys(texts.en).sort()).toEqual(keys(texts.de).sort());
    expect(module.classicPages).toEqual([{ controller: 'Voucher', action: 'Index', route: 'vouchers' }]);
  });
});
