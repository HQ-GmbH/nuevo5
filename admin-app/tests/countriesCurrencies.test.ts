// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it, vi } from 'vitest';
import type { NumberCheck } from '../src/api/types/countries-currencies';
import { checkText, errorKey, formatRate, groupConsequences, localeParts, moduleProblemKey, priceExample, rangePurpose, standardName, symbolText, toNumber, zoneName } from '../src/features/countries-currencies/helpers';
import messages from '../src/features/countries-currencies/i18n';
import { useConsequences } from '../src/features/countries-currencies/record';

describe('currencies', () => {
  it('shows the symbol the shop puts out as HTML', () => {
    expect(symbolText('&euro;')).toBe('€');
    expect(symbolText('&#8364;')).toBe('€');
    expect(symbolText('&#x20AC;')).toBe('€');
    expect(symbolText('CHF')).toBe('CHF');
    expect(symbolText('&unknown; <b>')).toBe('&unknown; <b>');
    expect(symbolText('&#0;')).toBe('&#0;');
    expect(symbolText('&constructor;')).toBe('&constructor;');
  });

  it('puts it where the currency says, or as usual in the language', () => {
    expect(priceExample(11.2, '$', 16, 'de')).toBe('11,20 $');
    expect(priceExample(11.2, '$', 32, 'de')).toBe('$ 11,20');
    expect(priceExample(11.2, '&euro;', 0, 'de')).toBe('11,20 €');
    expect(priceExample(1100, '$', 0, 'en')).toBe('$ 1,100.00');
  });

  it('shows rates with the decimals they have', () => {
    expect(formatRate(1, 'de')).toBe('1');
    expect(formatRate(1.3625, 'de')).toBe('1,3625');
    expect(formatRate(0.0000001, 'de')).toBe('0,0000001');
    expect(toNumber('1,5')).toBe(1.5);
    expect(toNumber('')).toBeNull();
    expect(toNumber('x')).toBeNull();
  });
});

describe('names', () => {
  it('come from the browser for known codes', () => {
    expect(standardName('region', 'CH', 'de')).toBe('Schweiz');
    expect(standardName('currency', 'USD', 'de')).toBe('US-Dollar');
    expect(standardName('language', 'de', 'en')).toBe('German');
    expect(standardName('region', 'x', 'de')).toBeNull();
    expect(standardName('currency', 'QXB', 'de')).toBeNull();
  });

  it('are split from the code of a locale', () => {
    expect(localeParts('de_AT')).toEqual({ language: 'de', territory: 'AT' });
    expect(localeParts('de-AT')).toBeNull();
    expect(localeParts('de')).toBeNull();
    expect(zoneName('europa')).toBe('Europa');
    expect(zoneName('')).toBe('');
  });
});

describe('number ranges', () => {
  const check = (values: Partial<NumberCheck>): NumberCheck => ({ number: 100, next: 101, nextLabel: '101', highest: 100, issuedAbove: 0, nextTaken: false, complete: true, decision: 'allowed', ...values });

  it('explains what a value means', () => {
    expect(checkText(check({}), 100)).toBe('unchanged');
    expect(checkText(check({ number: 200 }), 100)).toBe('fine');
    expect(checkText(check({ number: 50, decision: 'refused' }), 100)).toBe('refused');
    expect(checkText(check({ number: 50, decision: 'confirm', issuedAbove: 2 }), 100)).toBe('confirm');
    expect(checkText(check({ number: 50, decision: 'confirm', complete: false }), 100)).toBe('unverified');
    expect(checkText(check({ nextTaken: true }), 100)).toBe('taken');
  });

  it('names the documents a range is for', () => {
    const t = (key: string, values: Record<string, string>): string => `${key} ${values.types}`;
    expect(rangePurpose({ kind: 'documents', documentTypes: [{ name: 'Rechnung' }, { name: 'Korrektur' }] }, t)).toBe('numberRanges.kind.documents Rechnung, Korrektur');
    expect(rangePurpose({ kind: 'orders', documentTypes: [{ name: 'Rechnung' }] }, t)).toBe('numberRanges.kind.orders Rechnung, numberRanges.kind.documents Rechnung');
    expect(rangePurpose({ kind: 'orders', documentTypes: [] }, t)).toBe('numberRanges.kind.orders ');
  });
});

describe('consequences', () => {
  const consequence = (type: string, effect: 'adjusted' | 'check' | 'info') => ({ type, effect, count: 1, examples: [] });

  it('start with what the user has to check', () => {
    const groups = groupConsequences([consequence('orders', 'info'), consequence('risk_rules', 'adjusted'), consequence('leaves_eu', 'check'), consequence('oss_rules', 'check')]);
    expect(groups.map(({ effect, items }) => [effect, items.length])).toEqual([['check', 2], ['adjusted', 1], ['info', 1]]);
    expect(groupConsequences([])).toEqual([]);
  });

  it('are asked for once, and only the second attempt is confirmed', async () => {
    const { question, take, confirmed } = useConsequences();
    const attempt = vi.fn((agreed: boolean) => {
      if (!agreed) {
        take({ type: '', title: '', status: 409, code: 'confirm_changes', consequences: [consequence('orders', 'info')] } as never);
      }

      return Promise.resolve(agreed);
    });
    const saved = confirmed(attempt);
    await vi.waitFor(() => expect(question.value?.consequences).toHaveLength(1));
    question.value!.answer(true);
    expect(await saved).toBe(true);
    expect(attempt.mock.calls).toEqual([[false], [true]]);
    expect(question.value).toBeNull();

    attempt.mockClear();
    const cancelled = confirmed(attempt);
    await vi.waitFor(() => expect(question.value).not.toBeNull());
    question.value!.answer(false);
    expect(await cancelled).toBe(false);
    expect(attempt).toHaveBeenCalledTimes(1);
  });

  it('are not asked for after other errors', async () => {
    const { question, take, confirmed } = useConsequences();
    expect(await confirmed(() => {
      take({ type: '', title: '', status: 409, code: 'changed' });

      return Promise.resolve(false);
    })).toBe(false);
    expect(question.value).toBeNull();
  });
});

describe('texts', () => {
  it('exist for every consequence, problem and error of the API', () => {
    const types = ['risk_rules', 'risk_rules_check', 'payment_surcharges', 'seller_country', 'leaves_eu', 'joins_eu', 'oss_rules', 'product_exports', 'orders', 'tax_rules', 'zone_tax_rules', 'zone_risk_rules', 'zone_inactive'];
    expect(Object.keys(messages.de.baseData.consequences.type)).toEqual(types);
    for (const code of Object.keys(messages.de.baseData.problem)) {
      expect(moduleProblemKey({ code })).toBe(`baseData.problem.${code}`);
    }
    expect(moduleProblemKey({ code: 'other' })).toBeNull();
    expect(moduleProblemKey({})).toBeNull();
    expect(errorKey('taken', (key) => key === 'baseData.error.taken')).toBe('baseData.error.taken');
    expect(errorKey('nothing', () => false)).toBe('form.error.invalid');
  });

  it('have the same keys in both languages', () => {
    const keys = (value: unknown, path = ''): string[] => (typeof value === 'object' && value !== null
      ? Object.entries(value).flatMap(([key, child]) => keys(child, `${path}.${key}`))
      : [path]);
    expect(keys(messages.en)).toEqual(keys(messages.de));
  });
});
