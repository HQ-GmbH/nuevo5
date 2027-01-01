// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import {
  applyChart,
  caseLabel,
  centsOf,
  checkField,
  type DatevSettings,
  type DefaultAccount,
  errorsByField,
  exportFiles,
  fullSlotLabel,
  lines,
  messageText,
  missingNumbers,
  type NumberRange,
  ossColor,
  ossNeedsHint,
  ownAccounts,
  parseSlot,
  previousMonth,
  progress,
  slotsFor,
  switchChart,
  uncheckedNumbers,
  ossRuleRows,
  userLabel,
  type DatevOssRules,
} from '../src/features/datev/datev';
import texts from '../src/features/datev/i18n';

function entry(account: string, taxKey = ''): DefaultAccount {
  return { account, taxKey, label: 'Label', source: 'Quelle', note: '' };
}

const SKR03: Record<string, DefaultAccount> = {
  'revenue.domestic.19': entry('8400'),
  'revenue.domestic.7': entry('8300'),
  'revenue.oss': entry('8320', '10'),
  'voucher.singlePurpose': entry(''),
};
const SKR04: Record<string, DefaultAccount> = {
  'revenue.domestic.19': entry('4400'),
  'revenue.domestic.7': entry('4300'),
  'revenue.oss': entry('4320', '10'),
};

function settings(accounts: DatevSettings['accounts'], accountLength = 4): DatevSettings {
  return {
    active: true, consultantNumber: '', clientNumber: '', fiscalYearStart: '01-01', accountLength, chart: 'SKR03', dictationCode: '', batchLabel: '',
    debtorMode: 'collective', collectiveDebtor: '', debtorsByCountry: {}, debtorsByCustomerGroup: {}, debtorSource: 'customerNumber',
    debtorFrom: '10000', debtorTo: '69999', accounts, creditNotes: 'revenue', multiPurposeVouchers: [], singlePurposeVouchers: [],
    taxFreeVouchersMultiPurpose: false, serviceDate: false, includePdfs: true, includeDebtors: false, ossThreshold: 10000, ossWarnPercent: 80,
    ossVoluntary: false, retentionDays: 30, debtorsOnlyChanged: true, debtorBankAccount: false, documentLinks: true,
  };
}

describe('datev account slots', () => {
  it('parses slots', () => {
    expect(parseSlot('revenue.domestic.19')).toEqual({ purpose: 'revenue', case: 'domestic', rate: '19', country: null });
    expect(parseSlot('credit.oss.FR')).toEqual({ purpose: 'credit', case: 'oss', rate: null, country: 'FR' });
    expect(parseSlot('shipping.export')).toEqual({ purpose: 'shipping', case: 'export', rate: null, country: null });
    expect(parseSlot('voucher.multiPurpose')).toEqual({ purpose: 'voucher', case: 'multiPurpose', rate: null, country: null });
    expect(parseSlot('revenue.unknown')).toBeNull();
  });

  it('names the slots in words, with the purpose where several stand together', () => {
    const t = (key: string, values: Record<string, string>): string => {
      const text = key.split('.').reduce<unknown>((node, part) => (node as Record<string, unknown>)[part], texts.de);
      return String(text).replace(/{(\w+)}/g, (_, name: string) => values[name] ?? '');
    };
    expect([caseLabel('revenue.domestic.19', t), caseLabel('credit.oss.FR', t)]).toEqual(['Inland 19 %', 'OSS FR']);
    expect(['revenue.domestic.19', 'shipping.export', 'credit.oss.FR', 'voucher.multiPurpose', 'rounding.income'].map((slot) => fullSlotLabel(slot, t))).toEqual([
      'Erlöse: Inland 19 %', 'Versand: Ausfuhr in ein Drittland (steuerfrei)', 'Gutschriften: OSS FR', 'Mehrzweckgutscheine (Verkauf und Einlösung)', 'Rundungsertrag',
    ]);
    expect(fullSlotLabel('something.else', t)).toBe('something.else');
  });

  it('lists the slots of a purpose in a fixed order', () => {
    const slots = slotsFor('revenue', settings({ 'revenue.domestic.5.5': { account: '', taxKey: '' }, 'revenue.oss.AT': { account: '8321', taxKey: '10' } }), SKR03);
    expect(slots.slice(0, 3)).toEqual(['revenue.domestic.19', 'revenue.domestic.7', 'revenue.domestic.5.5']);
    expect(slots.indexOf('revenue.oss')).toBeLessThan(slots.indexOf('revenue.oss.AT'));
    expect(slots).toContain('revenue.reverseChargeDomestic');
    expect(slotsFor('shipping', settings({}), SKR03)).toContain('shipping.domestic.19');
  });
});

describe('datev chart of accounts', () => {
  it('fills empty accounts with the defaults, padded to the account length', () => {
    expect(applyChart({ 'revenue.domestic.19': { account: '84001', taxKey: '' } }, SKR03, 5, false)).toEqual({
      'revenue.domestic.19': { account: '84001', taxKey: '' },
      'revenue.domestic.7': { account: '83000', taxKey: '' },
      'revenue.oss': { account: '83200', taxKey: '10' },
    });
    expect(applyChart({ 'revenue.domestic.19': { account: '8401', taxKey: '' } }, SKR03, 4, true)['revenue.domestic.19']).toEqual({ account: '8400', taxKey: '' });
  });

  it('finds own entries and keeps them when the chart is switched', () => {
    const current = settings({ 'revenue.domestic.19': { account: '8400', taxKey: '' }, 'revenue.domestic.7': { account: '8301', taxKey: '' }, 'revenue.oss': { account: '8320', taxKey: '10' } });
    expect(ownAccounts(current, SKR03)).toEqual(['revenue.domestic.7']);
    expect(switchChart(current, SKR03, SKR04, true)).toEqual({
      'revenue.domestic.19': { account: '4400', taxKey: '' },
      'revenue.domestic.7': { account: '8301', taxKey: '' },
      'revenue.oss': { account: '4320', taxKey: '10' },
    });
    expect(switchChart(current, SKR03, SKR04, false)['revenue.domestic.7']).toEqual({ account: '4300', taxKey: '' });
  });
});

describe('datev checks at the field', () => {
  const limits = { accountLength: 4, debtorFrom: '10000', debtorTo: '69999' };

  it('checks numbers and formats', () => {
    expect(checkField('consultantNumber', '1234567', limits)).toBeNull();
    expect(checkField('consultantNumber', '0123', limits)).toBe('datev.error.consultantNumber');
    expect(checkField('clientNumber', '123456', limits)).toBe('datev.error.clientNumber');
    expect(checkField('fiscalYearStart', '07-01', limits)).toBeNull();
    expect(checkField('fiscalYearStart', '02-30', limits)).toBe('datev.error.fiscalYearStart');
    expect(checkField('ledger', '8400', limits)).toBeNull();
    expect(checkField('ledger', '84000', limits)).toBe('datev.error.ledger_length');
    expect(checkField('debtor', '10000', limits)).toBeNull();
    expect(checkField('debtor', '70000', limits)).toBe('datev.error.debtor_range');
    expect(checkField('debtorBound', '100000', limits)).toBe('datev.error.personal_length');
    expect(checkField('batchLabel', 'Ausgangsrechnungen Shop', limits)).toBeNull();
    expect(checkField('taxKey', '12345', limits)).toBe('datev.error.taxKey');
  });

  it('maps errors of the server to fields', () => {
    expect(errorsByField([{ field: 'accounts.revenue.domestic.19', code: 'ledger_length' }, { field: 'x', code: 'new_code' }])).toEqual({
      'accounts.revenue.domestic.19': 'datev.error.ledger_length',
      x: 'datev.error.type',
    });
  });
});

describe('datev export helpers', () => {
  it('computes the previous month', () => {
    expect(previousMonth(new Date(2026, 0, 15))).toEqual({ from: '2025-12-01', to: '2025-12-31' });
    expect(previousMonth(new Date(2026, 2, 31))).toEqual({ from: '2026-02-01', to: '2026-02-28' });
  });

  it('shows progress and OSS state', () => {
    expect(progress({ total: 200, processed: 50, status: 'open' })).toBe(25);
    expect(progress({ total: 0, processed: 0, status: 'done' })).toBe(100);
    expect(ossColor('warning')).toBe('warning');
    expect(ossColor('reached')).toBe('error');
    expect(ossNeedsHint('ok')).toBe(false);
    expect(ossNeedsHint('previousYear')).toBe(true);
    expect(ossNeedsHint('voluntary')).toBe(false);
  });

  it('splits lists', () => {
    expect(lines('GS1\n GS2 ,GS1\r\n\n')).toEqual(['GS1', 'GS2']);
  });
});

describe('proof of a final export', () => {
  it('reads amounts as people type them', () => {
    expect(['1.234,50', '1234.5', '1,234.50', '-12,05 €', '1234', '1.234', '0', '−5'].map(centsOf)).toEqual([123450, 123450, 123450, -1205, 123400, 123400, 0, -500]);
    expect(['', 'abc', '1,2,3', '1.23.4'].map(centsOf)).toEqual([null, null, null, null]);
  });

  it('names missing numbers and counts those it cannot check', () => {
    const range = (values: Partial<NumberRange>): NumberRange => ({ range: 'doc_0', types: ['invoice'], checkable: true, documents: 5, unreadable: 0, previous: null, first: 1, last: 9, missing: 0, gaps: [], ...values });
    expect(missingNumbers([range({ missing: 3, gaps: [{ from: 2, to: 2 }, { from: 4, to: 5 }] }), range({ types: ['credit'], missing: 1, gaps: [{ from: 7, to: 7 }] })], (type) => type)).toEqual({ list: 'invoice 2, 4–5; credit 7', missing: 4, complete: true });
    expect(missingNumbers([range({ missing: 9, gaps: [{ from: 2, to: 2 }] })], String).complete).toBe(false);
    expect(uncheckedNumbers([range({ unreadable: 2 }), range({ checkable: false })])).toBe(7);
  });

  it('still names the booking batch if the run was deleted', () => {
    const entry = { fileName: 'EXTF.csv', sha256: 'abc' } as Parameters<typeof exportFiles>[0]['export'];
    const file = { key: 'extf', name: 'a.csv', size: 5, sha256: 'def' };
    expect(exportFiles({ export: entry, evidence: null, files: [] })).toEqual([{ key: 'extf', name: 'EXTF.csv', size: null, sha256: 'abc' }]);
    expect(exportFiles({ export: entry, evidence: null, files: [file] })).toEqual([file]);
    expect(exportFiles({ export: { ...entry, fileName: '' }, evidence: null, files: [] })).toEqual([]);
  });

  it('shows log and hints in the language of the user, old entries as they are', () => {
    const te = (key: string): boolean => key === 'datev.message.printed_date' || key === 'datev.message.confirmation';
    const t = (key: string, values: Record<string, string>): string => (key.startsWith('datev.proof.kind.') ? key.split('.').pop()! : `${key} ${Object.values(values).join('|')}`);
    expect(messageText(null, 'Alt', 'en', t, te)).toBe('Alt');
    expect(messageText({ code: 'later', values: {} }, 'Neu', 'en', t, te)).toBe('Neu');
    expect(messageText({ code: 'printed_date', values: { printed: '2026-12-09', created: '2026-12-10' } }, 'Auf dem Beleg', 'en', t, te)).toBe('datev.message.printed_date Dec 9, 2026|Dec 10, 2026');
    expect(messageText({ code: 'confirmation', values: { count: 3, countKind: 'documents', sumCents: null, sumKind: null } }, '', 'en', t, te)).toContain('3 documents');
    expect(userLabel('Konsole', t)).toBe('datev.user.console ');
    expect(userLabel('Meier', t)).toBe('Meier');
    expect(Object.keys(texts.en.datev.message)).toEqual(Object.keys(texts.de.datev.message));
  });

  it('calls only the accounting side "festgeschrieben"', () => {
    expect(JSON.stringify(texts.de.datev.export)).not.toMatch(/festgeschrieben|Festschreibung/);
    expect(texts.de.datev.intro).toContain('Die Buchungen schreibt deine Buchhaltung fest.');
  });
});

describe('datev OSS tax rules', () => {
  const group = (status: 'ok' | 'different', kind: 'standard' | 'reduced' = 'standard') => ({
    taxGroupId: kind === 'standard' ? 1 : 4, taxGroupName: kind, taxGroupRate: kind === 'standard' ? 19 : 7, kind, expected: kind === 'standard' ? 20 : null,
    suggestions: kind === 'standard' ? [] : [13, 10], status, canApply: status !== 'ok', rules: [],
  });
  const rules: DatevOssRules = {
    source: 'Test', sourceDate: '2026-07-13', sellerCountry: 'DE', prefilled: 2, prefilledActive: 0, applied: false,
    countries: [
      { country: 'AT', name: 'Österreich', standard: 20, lowerRates: [13, 10], groups: [group('ok'), group('different', 'reduced')] },
      { country: 'BE', name: 'Belgien', standard: 21, lowerRates: [12, 6], groups: [group('different')] },
    ],
  };

  it('shows only differences when asked', () => {
    expect(ossRuleRows(rules, false)).toHaveLength(3);
    expect(ossRuleRows(rules, true).map((row) => `${row.country}-${row.group.kind}`)).toEqual(['AT-reduced', 'BE-standard']);
  });
});
