// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Risk rules: sentences in both languages, search terms as patterns, and unknown rules that stay as they are.
import { describe, expect, it } from 'vitest';
import type { RiskCondition, RiskRule, RiskRuleCatalog, RiskRuleSet } from '../src/api/types/payment-methods';
import texts from '../src/features/payment-methods/i18n';
import { attributeValue, choiceItems, conditionText, countryCodes, newCondition, patternToTerms, rulesBody, ruleState, ruleText, type SentenceTexts, termsToPattern } from '../src/features/payment-methods/riskRules';

const rule = (name: string, kind: RiskRule['kind'], extra: Partial<RiskRule> = {}): RiskRule => ({ name, kind, group: 'order', label: null, sentence: null, ...extra });
const CATALOG: RiskRuleCatalog = {
  currency: 'EUR',
  rules: [
    rule('ORDERVALUEMORE', 'amount'), rule('NEWCUSTOMER', 'none'), rule('LANDIS', 'countries'), rule('PREGSTREET', 'pattern'), rule('ATTRIS', 'article_attribute'), rule('ZIPCODE', 'zip'),
    rule('ARTICLESFROM', 'category'),
    rule('ACMESCORE', 'integer', { group: 'plugin', label: { de: 'Bonität', en: 'Score' }, sentence: { de: 'die Bonität {value} ist', en: 'the score is {value}' } }),
  ],
  options: { customerGroups: [], countries: [{ value: 'DE', label: 'Deutschland' }, { value: 'AT', label: 'Österreich' }], zones: [], shops: [], currencies: [], articleAttributes: [{ value: 'attr1', label: 'Sperrgut' }], customerAttributes: [] },
};
const condition = (name: string, value = '', extra: Partial<RiskCondition> = {}): RiskCondition => ({ rule: name, value, label: null, known: true, issue: null, ...extra });
const set = (first: RiskCondition | null, second: RiskCondition | null = null): RiskRuleSet => ({
  payment: { id: 5, name: 'invoice', description: 'Rechnung', active: true, fallbackShops: [] }, rules: [{ id: 7, first, second }], changed: 'x',
});

/** t() without vue-i18n: the text of a key with its values */
const inLanguage = (language: 'de' | 'en'): SentenceTexts => ({
  language,
  money: (amount, currency) => `${amount} ${currency}`,
  t: (key, values = {}) => {
    const text = key.split('.').reduce<unknown>((node, part) => (node as Record<string, unknown>)[part], texts[language]);

    return Object.entries(values).reduce((result, [name, value]) => result.replaceAll(`{${name}}`, value), String(text));
  },
});
const sentence = (first: RiskCondition | null, second: RiskCondition | null = null, language: 'de' | 'en' = 'de'): string | null => ruleText(ruleState(set(first, second))[0]!, CATALOG, inLanguage(language));

describe('sentences', () => {
  it('joins two conditions', () => {
    expect(sentence(condition('NEWCUSTOMER'), condition('ORDERVALUEMORE', '200'))).toBe('der Kunde neu ist (Konto von heute oder kein Konto) und der Warenwert mindestens 200 EUR beträgt');
    expect(sentence(null, condition('NEWCUSTOMER'))).toBeNull();
  });

  it('names records instead of codes', () => {
    expect(sentence(condition('LANDIS', 'DE|AT'))).toBe('das Lieferland Deutschland oder Österreich ist');
    expect(sentence(condition('ARTICLESFROM', '12', { label: 'Möbel' }), null, 'en')).toBe('an article of the category “Möbel” is in the cart');
    expect(sentence(condition('ATTRIS', '1|ja'))).toBe('ein Artikel im Warenkorb liegt, dessen Feld „Sperrgut“ den Wert „ja“ hat');
    expect(sentence(condition('ZIPCODE', '-1'))).toBe('die Postleitzahl der Lieferadresse leer ist');
    expect(sentence(condition('PREGSTREET', 'packstation|(?:ü|Ü)ber'))).toBe('die Straße der Lieferadresse „packstation“ oder „über“ enthält');
  });

  it('uses the texts of plugins and names rules nobody describes', () => {
    expect(sentence(condition('ACMESCORE', '3'), null, 'en')).toBe('the score is 3');
    expect(sentence(condition('N5GONE', 'a|b', { known: false }))).toBe('die Regel „N5GONE“ einer Erweiterung mit dem Wert „a|b“ zutrifft');
  });

  it('has texts for a rule that is not chosen yet', () => {
    expect(conditionText(newCondition(), CATALOG, inLanguage('de'))).toContain('…');
  });
});

describe('changes to send', () => {
  it('returns untouched conditions exactly as they came', () => {
    const rules = ruleState(set(condition('N5GONE', ' a|b ', { known: false }), condition('ORDERVALUEMORE', '1.000')));
    expect(rulesBody(rules, CATALOG)).toEqual({ rules: [{ id: 7, first: { rule: 'N5GONE', value: ' a|b ' }, second: { rule: 'ORDERVALUEMORE', value: '1.000' } }] });
  });

  it('turns a typed amount into a number', () => {
    const first = { ...newCondition('ORDERVALUEMORE'), value: '1.000,50' };
    expect(rulesBody([{ key: 'n1', id: null, first, second: null }], CATALOG)).toEqual({ rules: [{ first: { rule: 'ORDERVALUEMORE', value: '1000.5' }, second: null }] });
  });
});

describe('values', () => {
  it('turns search terms into a pattern and back', () => {
    const pattern = termsToPattern(['Packstation', ' Straße ', 'Köln', 'a/b (1.)', '']);
    expect(pattern).toBe('Packstation|Straße|K(?:ö|Ö)ln|a\\/b \\(1\\.\\)');
    expect(patternToTerms(pattern)).toEqual(['Packstation', 'Straße', 'Köln', 'a/b (1.)']);
    expect(patternToTerms('')).toEqual([]);
  });

  it('knows patterns that are no list of terms', () => {
    for (const pattern of ['^pack', 'a.b', 'a||b', '(a|b)', 'a\\d']) {
      expect(patternToTerms(pattern), pattern).toBeNull();
    }
  });

  it('names stored values that are no option', () => {
    const euro = [{ value: 'EUR', label: 'Euro' }];
    const titles = (selected: string[], label: string | null): string[] => choiceItems(euro, selected, label, (value) => `${value}?`).map((item) => item.title);
    expect(titles(['EUR'], 'Euro')).toEqual(['Euro']);
    expect(titles(['eur'], 'Euro')).toEqual(['Euro', 'Euro']);
    expect(titles(['XXX'], null)).toEqual(['Euro', 'XXX?']);
    expect(titles([''], null)).toEqual(['Euro']);
  });

  it('reads country codes and free text fields', () => {
    expect(countryCodes('DE|AT')).toEqual(['DE', 'AT']);
    expect(countryCodes('D.')).toBeNull();
    expect(attributeValue('article_attribute', '3|x')).toEqual({ field: 'attr3', value: 'x' });
    expect(attributeValue('customer_attribute', 'attr1|x|y')).toEqual({ field: 'attr1', value: 'x' });
  });
});
