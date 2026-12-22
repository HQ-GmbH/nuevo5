// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Risk rules: form state, search terms and the changes to send, without Vue.
import type { RiskCondition, RiskIssue, RiskOption, RiskRule, RiskRuleCatalog, RiskRuleSet, RiskValueKind } from '../../api/types/payment-methods';
import { parsePrice } from '../manufacturers/manufacturers';

export const EMPTY_ZIP = '-1';

export interface ConditionEdit {
  rule: string;
  value: string;
  /** Name of the record in the value, from the server or from the choice of the user */
  label: string | null;
  known: boolean;
  issue: RiskIssue | null;
  /** The user has changed it; other conditions are sent back exactly as they came */
  touched: boolean;
}

export interface RuleEdit {
  /** Key in the page, also of new rules */
  key: string;
  id: number | null;
  first: ConditionEdit | null;
  second: ConditionEdit | null;
}

const condition = (data: RiskCondition | null): ConditionEdit | null => (data === null ? null : { ...data, touched: false });

export function ruleState(set: RiskRuleSet | null): RuleEdit[] {
  return (set?.rules ?? []).map((rule) => ({ key: `r${rule.id}`, id: rule.id, first: condition(rule.first), second: condition(rule.second) }));
}

export function newCondition(rule = ''): ConditionEdit {
  return { rule, value: '', label: null, known: true, issue: null, touched: true };
}

function conditionBody(edit: ConditionEdit | null, kinds: ReadonlyMap<string, RiskValueKind>): { rule: string; value: string } | null {
  if (edit === null) {
    return null;
  }
  // an amount as the user types it: "1.000,50"
  const amount = edit.touched && kinds.get(edit.rule) === 'amount' ? parsePrice(edit.value) : null;

  return { rule: edit.rule, value: amount === null ? edit.value : String(amount) };
}

export function rulesBody(rules: RuleEdit[], catalog: RiskRuleCatalog): { rules: unknown[] } {
  const kinds = new Map(catalog.rules.map((rule) => [rule.name, rule.kind]));

  return { rules: rules.map((rule) => ({ ...(rule.id === null ? {} : { id: rule.id }), first: conditionBody(rule.first, kinds), second: conditionBody(rule.second, kinds) })) };
}

/** Records a value of this kind can name; null: something else is entered. */
export function optionsOf(kind: RiskValueKind, catalog: RiskRuleCatalog): RiskOption[] | null {
  switch (kind) {
    case 'customer_group': return catalog.options.customerGroups;
    case 'country':
    case 'countries': return catalog.options.countries;
    case 'zone': return catalog.options.zones;
    case 'shop': return catalog.options.shops;
    case 'currency': return catalog.options.currencies;
    case 'article_attribute': return catalog.options.articleAttributes;
    case 'customer_attribute': return catalog.options.customerAttributes;
    default: return null;
  }
}

/**
 * Entries to choose from, with the stored ones that are no option. The server has a label for a value it can read in
 * another way, e.g. "eur" or "DE|AT"; without it the record is gone.
 */
export function choiceItems(options: RiskOption[], selected: string[], label: string | null, missing: (value: string) => string): Array<{ value: string; title: string }> {
  const others = selected.filter((value) => value !== '' && !options.some((option) => option.value === value));

  return [
    ...options.map((option) => ({ value: option.value, title: option.label })),
    ...others.map((value) => ({ value, title: (selected.length === 1 ? label : null) ?? missing(value) })),
  ];
}

/** Codes of "DE|AT"; null for another pattern, which cannot be shown as a choice. */
export function countryCodes(value: string): string[] | null {
  return value === '' ? [] : /^[A-Z]{2}(\|[A-Z]{2})*$/.test(value) ? value.split('|') : null;
}

/** Field and value of "attr1|5"; the shop reads only the first two parts. Old rules name article fields by number. */
export function attributeValue(kind: RiskValueKind, value: string): { field: string; value: string } {
  const [field = '', text = ''] = value.split('|');

  return { field: kind === 'article_attribute' && /^\d+$/.test(field) ? `attr${field}` : field, value: text };
}

const SPECIAL = /[.*+?^${}()|[\]\\/]/gu;

/**
 * Search terms as the pattern the shop needs. It only turns A-Z into lower case, so letters like "ä" are written in
 * both forms.
 */
export function termsToPattern(terms: string[]): string {
  return terms.map((term) => term.trim()).filter((term) => term !== '').map((term) => [...term].map((letter) => {
    const lower = letter.toLowerCase();
    const upper = letter.toUpperCase();
    if (lower !== upper && letter.charCodeAt(0) > 127 && [...upper].length === 1) {
      return `(?:${lower}|${upper})`;
    }

    return letter.replace(SPECIAL, '\\$&');
  }).join('')).join('|');
}

/** Terms of a pattern made by termsToPattern() or of plain words; null for other patterns. */
export function patternToTerms(pattern: string): string[] | null {
  const terms: string[] = [];
  let term = '';
  let rest = pattern;
  while (rest !== '') {
    const letter = /^\(\?:(.)\|(.)\)/u.exec(rest);
    const escaped = /^\\([.*+?^${}()|[\]\\/])/u.exec(rest);
    if (letter && letter[1]!.toUpperCase() === letter[2]) {
      term += letter[1]!;
      rest = rest.slice(letter[0].length);
    } else if (escaped) {
      term += escaped[1]!;
      rest = rest.slice(2);
    } else if (rest.startsWith('|')) {
      terms.push(term);
      term = '';
      rest = rest.slice(1);
    } else if (/^[.*+?^${}()[\]\\/]/.test(rest)) {
      return null;
    } else {
      term += rest[0]!;
      rest = rest.slice(1);
    }
  }
  terms.push(term);

  // an empty part matches everything, that is no list of terms
  return terms.some((entry) => entry === '') ? (pattern === '' ? [] : null) : terms;
}

export interface SentenceTexts {
  t: (key: string, values?: Record<string, string>) => string;
  language: 'de' | 'en';
  money: (amount: number, currency: string) => string;
}

export function ruleLabel(rule: RiskRule, { t, language }: Pick<SentenceTexts, 't' | 'language'>): string {
  return rule.label?.[language] ?? t(`risk.rule.${rule.name}.label`);
}

/** Value as it stands in the sentence, e.g. "100,00 €" or "Deutschland oder Österreich". */
export function valueText(edit: ConditionEdit, kind: RiskValueKind, catalog: RiskRuleCatalog, { t, money }: SentenceTexts): string {
  const quoted = (text: string): string => t('risk.quoted', { text });
  const either = (texts: string[]): string => texts.join(` ${t('risk.or')} `);
  const nothing = t('risk.noValue');
  if (kind === 'none') {
    return '';
  }
  if (kind === 'article_attribute' || kind === 'customer_attribute') {
    return edit.value === '' ? nothing : quoted(attributeValue(kind, edit.value).value);
  }
  if (edit.value === '') {
    return nothing;
  }
  const options = optionsOf(kind, catalog);
  if (options !== null) {
    const codes = kind === 'countries' || kind === 'country' ? countryCodes(edit.value) : [edit.value];
    if (codes === null) {
      return t('risk.pattern', { text: edit.value });
    }

    return either(codes.map((code) => options.find((option) => option.value === code)?.label ?? (codes.length === 1 ? edit.label : null) ?? quoted(code)));
  }
  switch (kind) {
    case 'amount': {
      const amount = edit.touched ? parsePrice(edit.value) : Number(edit.value);

      return amount === null || Number.isNaN(amount) ? quoted(edit.value) : money(amount, catalog.currency);
    }
    case 'pattern': {
      const terms = patternToTerms(edit.value);

      return terms === null ? t('risk.pattern', { text: edit.value }) : either(terms.map(quoted));
    }
    case 'zip':
      return edit.value === EMPTY_ZIP ? t('risk.emptyValue') : quoted(edit.value);
    case 'category':
      return quoted(edit.label ?? edit.value);
    case 'integer':
      return edit.value;
    default:
      return quoted(edit.value);
  }
}

/** Part of the sentence "Block the payment method if …". */
export function conditionText(edit: ConditionEdit, catalog: RiskRuleCatalog, texts: SentenceTexts): string {
  const rule = catalog.rules.find((entry) => entry.name === edit.rule);
  if (edit.rule === '') {
    return texts.t('risk.incomplete');
  }
  if (rule === undefined) {
    return texts.t(edit.value === '' ? 'risk.unknown' : 'risk.unknownValue', { name: edit.rule, value: edit.value });
  }
  const value = valueText(edit, rule.kind, catalog, texts);
  if (rule.sentence !== null) {
    return rule.sentence[texts.language].replaceAll('{value}', value);
  }
  const name = attributeValue(rule.kind, edit.value).field;
  const field = optionsOf(rule.kind, catalog)?.find((option) => option.value === name)?.label ?? (name === '' ? texts.t('risk.noValue') : name);

  return texts.t(`risk.rule.${rule.name}.sentence`, { value, field });
}

/** End of the sentence for a whole rule; null: the shop ignores the rule. */
export function ruleText(rule: RuleEdit, catalog: RiskRuleCatalog, texts: SentenceTexts): string | null {
  if (rule.first === null) {
    return null;
  }

  return [rule.first, rule.second].filter((part) => part !== null).map((part) => conditionText(part, catalog, texts)).join(` ${texts.t('risk.and')} `);
}
