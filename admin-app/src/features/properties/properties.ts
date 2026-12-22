// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Properties without Vue, so it can be tested: sorting as the shop does, input of the pages, new values.
import type { PropertyNumberReason, PropertySortMode } from '../../api/types/properties';

export const SORT_ALPHANUMERIC = 0;
export const SORT_NUMERIC = 1;
export const SORT_POSITION = 3;
export const SORT_MODES: readonly PropertySortMode[] = [SORT_ALPHANUMERIC, SORT_NUMERIC, SORT_POSITION];

/** Values up to which the whole list can be put in order; longer ones are sorted and moved one by one. */
export const MAX_SORTABLE = 200;

/** Key of the text of a sort mode; a mode of a plugin has none. */
export function sortModeKey(mode: PropertySortMode): 'alphanumeric' | 'numeric' | 'position' | 'other' {
  switch (mode) {
    case SORT_ALPHANUMERIC:
      return 'alphanumeric';
    case SORT_NUMERIC:
      return 'numeric';
    case SORT_POSITION:
      return 'position';
    default:
      return 'other';
  }
}

/** Number at the start of the text with comma or point, else 0, as PHP reads it. */
function leadingNumber(text: string): number {
  const number = Number.parseFloat(text.replaceAll(',', '.'));

  return Number.isNaN(number) ? 0 : number;
}

/** Digits as one part, every other character alone, without blanks and with small letters A to Z, as strnatcasecmp() does. */
function naturalParts(text: string): string[] {
  return text.replaceAll(/[A-Z]/g, (letter) => letter.toLowerCase()).match(/\d+|\S/gu) ?? [];
}

/** Order of the shop, strnatcasecmp() of PHP: 9 before 10, letters with accents and umlauts after z. */
function compareAsShop(a: string, b: string): number {
  const left = naturalParts(a);
  const right = naturalParts(b);
  for (const [index, part] of left.entries()) {
    const other = right[index];
    if (other === undefined) {
      return 1;
    }
    const bothNumbers = /^\d/.test(part) && /^\d/.test(other);
    const result = bothNumbers ? Number(part) - Number(other) : (part.codePointAt(0) ?? 0) - (other.codePointAt(0) ?? 0);
    if (result !== 0) {
      return result;
    }
  }

  return left.length - right.length;
}

/** Copy in alphabetical order as in a dictionary (Ä next to A), to start an own order of the values with. */
export function sortAlphabetically<T extends { value: string }>(values: readonly T[]): T[] {
  return [...values].sort((a, b) => a.value.localeCompare(b.value, undefined, { numeric: true, sensitivity: 'base' }));
}

/** Copy of the values in the order the shop shows them; equal ones keep their order. */
export function sortValues<T extends { value: string; position?: number }>(values: readonly T[], mode: PropertySortMode): T[] {
  return [...values].sort((a, b) => {
    switch (mode) {
      case SORT_POSITION:
        return (a.position ?? 0) - (b.position ?? 0);
      case SORT_NUMERIC:
        return leadingNumber(a.value) - leadingNumber(b.value);
      default:
        return compareAsShop(a.value, b.value);
    }
  });
}

/** Whole number of a text field from $min to $max, else null. */
export function wholeNumber(input: string, min: number, max: number): number | null {
  if (!/^\d{1,10}$/.test(input.trim())) {
    return null;
  }
  const number = Number(input);

  return number >= min && number <= max ? number : null;
}

/** New values from a text with one per line: trimmed, without empty lines and repetitions. */
export function valuesFromText(text: string): string[] {
  const seen = new Set<string>();

  return text.split(/\r?\n/).map((line) => line.trim()).filter((line) => {
    const key = line.toLowerCase();
    if (line === '' || seen.has(key)) {
      return false;
    }
    seen.add(key);

    return true;
  });
}

/** Decimals of a slider at most */
export const MAX_SLIDER_DIGITS = 4;

/** Input of the slider of a property; "step" as typed */
export interface SliderInput {
  on: boolean;
  unit: string;
  digits: number | null;
  step: string;
}

/** Number of a text field with comma or point and up to four decimals; null: empty, undefined: no number. */
export function decimalNumber(input: string): number | null | undefined {
  const text = input.trim().replace('\u2212', '-');
  if (text === '') {
    return null;
  }

  return /^-?\d{1,12}([.,]\d{1,4})?$/.test(text) ? Number(text.replace(',', '.')) : undefined;
}

/** Text of a number for a text field, with the decimal separator of the language. */
export function numberInput(value: number | null, locale: string): string {
  if (value === null) {
    return '';
  }
  const text = String(value);

  return locale.startsWith('de') ? text.replace('.', ',') : text;
}

/** What is wrong with the step size: no number above 0, or more decimals than the slider shows; null: nothing. */
export function stepProblem(step: string, digits: number | null): 'invalid' | 'decimals' | null {
  const value = decimalNumber(step);
  if (value === null) {
    return null;
  }
  if (value === undefined || value <= 0) {
    return 'invalid';
  }

  return Number(value.toFixed(digits ?? 0)) === value ? null : 'decimals';
}

/** Key of the text for a reason; a newer server may have others. */
export function reasonKey(reason: PropertyNumberReason | null): PropertyNumberReason {
  return reason === 'ambiguous' || reason === 'unit' ? reason : 'none';
}
