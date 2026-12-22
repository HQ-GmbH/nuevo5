// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Calculations and texts of the pages for countries, zones, currencies, locales, units and number ranges, without Vue.
import type { Consequence, NumberCheck, NumberRangeKind, SymbolPosition } from '../../api/types/countries-currencies';
import { currentLocale } from '../../format';

/** Value of a number field: Vuetify gives text while the user types. null if empty or no number. */
export function toNumber(value: unknown): number | null {
  if (typeof value === 'number') {
    return Number.isFinite(value) ? value : null;
  }
  if (typeof value !== 'string' || value.trim() === '') {
    return null;
  }
  const number = Number(value.trim().replace(',', '.'));

  return Number.isFinite(number) ? number : null;
}

/** Zones are stored in small letters ("europa"); the field for the name shows the exact value. */
export function zoneName(name: string): string {
  return name.charAt(0).toLocaleUpperCase() + name.slice(1);
}

const ENTITIES: Record<string, string> = { euro: '€', pound: '£', yen: '¥', cent: '¢', curren: '¤', fnof: 'ƒ', nbsp: ' ', amp: '&' };

/** The shop puts out the symbol as HTML; here it is only shown as text, never as HTML. */
export function symbolText(symbol: string): string {
  return symbol.replace(/&(?:#x([0-9a-f]{1,6})|#(\d{1,7})|([a-z]+));/gi, (entity, hex: string | undefined, decimal: string | undefined, name: string | undefined) => {
    if (name !== undefined) {
      return Object.hasOwn(ENTITIES, name) ? ENTITIES[name]! : entity;
    }
    const code = hex !== undefined ? parseInt(hex, 16) : Number(decimal);

    return code > 0 && code <= 0x10ffff ? String.fromCodePoint(code) : entity;
  });
}

/** An amount as the shop shows it, e.g. "11,20 $". */
export function priceExample(amount: number, symbol: string, position: SymbolPosition, locale: string = currentLocale()): string {
  const number = new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount);
  const first = position === 32 || (position === 0 && new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' }).formatToParts(1)[0]?.type === 'currency');

  return first ? `${symbolText(symbol)} ${number}` : `${number} ${symbolText(symbol)}`;
}

/** Usual name for a code in the language, e.g. "Schweiz" for "CH"; null if the code has none or no valid form. */
export function standardName(type: 'region' | 'language' | 'currency', code: string, locale: string = currentLocale()): string | null {
  try {
    return new Intl.DisplayNames([locale], { type, fallback: 'none' }).of(code.trim()) ?? null;
  } catch {
    return null;
  }
}

/** Language and country of a code like "de_AT". */
export function localeParts(code: string): { language: string; territory: string } | null {
  const [, language, territory] = /^([a-z]{2,3})_([A-Z]{2})$/.exec(code.trim()) ?? [];

  return language === undefined || territory === undefined ? null : { language, territory };
}

/** Consequences in the order of the question: carried along, to be checked, unchanged. Groups without any are left out. */
export function groupConsequences(consequences: readonly Consequence[]): Array<{ effect: Consequence['effect']; items: Consequence[] }> {
  return (['check', 'adjusted', 'info'] as const)
    .map((effect) => ({ effect, items: consequences.filter((consequence) => consequence.effect === effect) }))
    .filter(({ items }) => items.length > 0);
}

/** Key of the text for an error code: own ones of this module first. */
export function errorKey(code: string, exists: (key: string) => boolean): string {
  return [`baseData.error.${code}`, `form.error.${code}`].find(exists) ?? 'form.error.invalid';
}

const PROBLEMS = ['last_active', 'last_state', 'default_currency', 'base_locale', 'number_changed', 'numbers_issued', 'confirm_lower', 'confirm_changes', 'range_in_use'];

/** Key of the text for a problem of this module; null: the general text. */
export function moduleProblemKey(problem: { code?: string }): string | null {
  return problem.code !== undefined && PROBLEMS.includes(problem.code) ? `baseData.problem.${problem.code}` : null;
}

/** Which sentence explains the checked value of a number range. */
export function checkText(check: NumberCheck, current: number): 'refused' | 'confirm' | 'unverified' | 'taken' | 'unchanged' | 'fine' {
  if (check.decision !== 'allowed') {
    return check.decision === 'confirm' && check.issuedAbove === 0 ? 'unverified' : check.decision;
  }
  if (check.nextTaken) {
    return 'taken';
  }

  return check.number === current ? 'unchanged' : 'fine';
}

/** A rate with the decimals it has, at most ten. */
export function formatRate(factor: number, locale: string = currentLocale()): string {
  return new Intl.NumberFormat(locale, { maximumFractionDigits: 10 }).format(factor);
}

/** What a number range is for, e.g. "Belege: Rechnung" or "Bestellnummern, Belege: Rechnung". */
export function rangePurpose(range: { kind: NumberRangeKind; documentTypes: ReadonlyArray<{ name: string }> }, t: (key: string, values: Record<string, string>) => string): string {
  const types = range.documentTypes.map((type) => type.name).join(', ');
  const kinds = range.kind !== 'documents' && types !== '' ? [range.kind, 'documents'] : [range.kind];

  return kinds.map((kind) => t(`numberRanges.kind.${kind}`, { types })).join(', ');
}
