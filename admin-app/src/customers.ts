// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Customers (C3a1): helpers for the customer list.

/** A date without time ("2026-01-15") in the language of the user; "–" if there is none. */
export function formatDate(value: string | null, locale: string): string {
  const match = value === null ? null : /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  if (match === null) {
    return '–';
  }
  // local date: new Date("2026-01-15") would be UTC and can show the previous day
  const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));

  return new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(date);
}

/** Text filters of the filter panel, as in the Ext JS backend ("contains"). */
export const TEXT_FILTERS = ['number', 'email', 'company', 'title', 'firstname', 'lastname', 'zipcode', 'city'] as const;

export interface CustomerFilterState {
  text: Partial<Record<(typeof TEXT_FILTERS)[number], string>>;
  customerGroupId: number | null;
  shopId: number | null;
  countryId: number | null;
  firstLoginFrom: string;
  lastLoginFrom: string;
  lockedUntilTo: string;
  birthdayFrom: string;
  birthdayTo: string;
}

export function emptyFilters(): CustomerFilterState {
  return { text: {}, customerGroupId: null, shopId: null, countryId: null, firstLoginFrom: '', lastLoginFrom: '', lockedUntilTo: '', birthdayFrom: '', birthdayTo: '' };
}

/** Filter panel to operator filters of the list schema. */
export function operatorFilters(state: CustomerFilterState): Record<string, Record<string, string | number | null>> {
  const filters: Record<string, Record<string, string | number | null>> = {};
  for (const key of TEXT_FILTERS) {
    const value = state.text[key]?.trim() ?? '';
    if (value !== '') {
      filters[key] = { contains: value };
    }
  }
  const ids = { customerGroupId: state.customerGroupId, shopId: state.shopId, countryId: state.countryId };
  for (const [key, value] of Object.entries(ids)) {
    if (value !== null) {
      filters[key] = { eq: value };
    }
  }
  const range = (key: string, operator: string, value: string): void => {
    if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
      filters[key] = { ...filters[key], [operator]: value };
    }
  };
  range('firstLogin', 'gte', state.firstLoginFrom);
  range('lastLogin', 'gte', state.lastLoginFrom);
  range('lockedUntil', 'lte', state.lockedUntilTo);
  range('birthday', 'gte', state.birthdayFrom);
  range('birthday', 'lte', state.birthdayTo);

  return filters;
}
