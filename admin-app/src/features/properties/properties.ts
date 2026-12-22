// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Properties without Vue, so it can be tested: sorting as the shop does, input of the pages, new values.
import type { PropertySortMode } from '../../api/types/properties';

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

/** Copy of the values in the order the shop shows them; equal ones keep their order. */
export function sortValues<T extends { value: string; position?: number }>(values: readonly T[], mode: PropertySortMode): T[] {
  return [...values].sort((a, b) => {
    switch (mode) {
      case SORT_POSITION:
        return (a.position ?? 0) - (b.position ?? 0);
      case SORT_NUMERIC:
        return leadingNumber(a.value) - leadingNumber(b.value);
      default:
        return a.value.localeCompare(b.value, undefined, { numeric: true, sensitivity: 'base' });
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
