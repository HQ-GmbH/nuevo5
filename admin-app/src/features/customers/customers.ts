// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Customers (C3a1, C3a2): helpers for the customer list and the customer form.
import type { FieldError } from '../../api/client';
import type { AttributeField, ConfigField, FieldValue } from '../../api/types/common';
import type { CustomerDetail, CustomerLoginLink, PaymentKind } from '../../api/types/customers';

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

/** Number of filled fields of the filter panel, shown on its button. */
export function countCustomerFilters(state: CustomerFilterState): number {
  const texts = TEXT_FILTERS.filter((key) => (state.text[key]?.trim() ?? '') !== '').length;
  const ids = [state.customerGroupId, state.shopId, state.countryId].filter((value) => value !== null).length;
  const dates = [state.firstLoginFrom, state.lastLoginFrom, state.lockedUntilTo, state.birthdayFrom, state.birthdayTo].filter((value) => /^\d{4}-\d{2}-\d{2}$/.test(value)).length;

  return texts + ids + dates;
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

// Customer detail (C3a2)

/** Editable fields of the customer form, as PUT/POST /v1/customers accept them. */
export interface CustomerEdit {
  email: string;
  active: boolean;
  customerGroupKey: string | null;
  languageShopId: number | null;
  number: string;
  salutation: string;
  title: string;
  firstname: string;
  lastname: string;
  birthday: string;
  internalComment: string;
}

export const EDIT_FIELDS = ['email', 'active', 'customerGroupKey', 'languageShopId', 'number', 'salutation', 'title', 'firstname', 'lastname', 'birthday', 'internalComment'] as const;

export function editState(customer: CustomerDetail | null): CustomerEdit {
  return {
    email: customer?.email ?? '',
    active: customer?.active ?? true,
    customerGroupKey: customer?.customerGroupKey ?? null,
    languageShopId: customer?.languageShopId ?? null,
    number: customer?.number ?? '',
    salutation: customer?.salutation ?? '',
    title: customer?.title ?? '',
    firstname: customer?.firstname ?? '',
    lastname: customer?.lastname ?? '',
    birthday: customer?.birthday ?? '',
    internalComment: customer?.internalComment ?? '',
  };
}

/** Fields that differ from the stored customer; for a new customer all fields with a value. */
export function changedFields(original: CustomerEdit | null, edited: CustomerEdit): Record<string, string | number | boolean | null> {
  const changes: Record<string, string | number | boolean | null> = {};
  for (const name of EDIT_FIELDS) {
    const value = edited[name];
    if (original !== null && value === original[name]) {
      continue;
    }
    if (original === null && (value === '' || value === null)) {
      continue;
    }
    changes[name] = name === 'birthday' && value === '' ? null : value;
  }

  return changes;
}

// Payment method and bank data (C3a7)

/** Bank data fields of the form; which of them count depends on the kind of the payment method. */
export interface BankDataEdit {
  iban: string;
  bic: string;
  bankName: string;
  useBillingData: boolean;
  accountNumber: string;
  bankCode: string;
  accountHolder: string;
}

export const BANK_FIELDS: Readonly<Record<PaymentKind, ReadonlyArray<keyof BankDataEdit>>> = {
  sepa: ['iban', 'bic', 'bankName', 'useBillingData'],
  debit: ['accountNumber', 'bankCode', 'bankName', 'accountHolder'],
};

/** Stored bank data of the customer for a payment method, empty fields if there are none. */
export function bankDataState(customer: CustomerDetail | null, paymentId: number | null): BankDataEdit {
  const stored = customer?.paymentData.find((entry) => entry.paymentId === paymentId);

  return {
    iban: stored?.iban ?? '',
    bic: stored?.bic ?? '',
    bankName: stored?.bankName ?? '',
    useBillingData: stored?.useBillingData ?? false,
    accountNumber: stored?.accountNumber ?? '',
    bankCode: stored?.bankCode ?? '',
    accountHolder: stored?.accountHolder ?? '',
  };
}

/**
 * Body parts for the payment method: "paymentId" when it differs from the stored one (always for a new customer
 * with a chosen method), "paymentData" with the fields of its kind when they differ from the stored bank data of
 * that method or the method changed.
 */
export function paymentChanges(
  customer: CustomerDetail | null,
  paymentId: number | null,
  kind: PaymentKind | null,
  data: BankDataEdit,
): { paymentId?: number; paymentData?: Partial<BankDataEdit> } {
  const result: { paymentId?: number; paymentData?: Partial<BankDataEdit> } = {};
  if (paymentId === null) {
    return result;
  }
  const methodChanged = customer === null || customer.paymentId !== paymentId;
  if (methodChanged) {
    result.paymentId = paymentId;
  }
  if (kind === null) {
    return result;
  }
  const stored = bankDataState(customer, paymentId);
  const fields = BANK_FIELDS[kind];
  const dataChanged = fields.some((field) => data[field] !== stored[field]);
  const empty = fields.every((field) => data[field] === '' || data[field] === false);
  if (dataChanged || (methodChanged && !empty)) {
    const part: Partial<BankDataEdit> = {};
    for (const field of fields) {
      (part as Record<string, string | boolean>)[field] = data[field];
    }
    result.paymentData = part;
  }

  return result;
}

/** Free text fields as fields of the generic form, with the values of the customer. */
export function attributeFormFields(fields: readonly AttributeField[], values: Readonly<Record<string, FieldValue>>): ConfigField[] {
  return fields.map((field) => ({ ...field, value: values[field.name] ?? (field.type === 'boolean' ? false : null), inherited: false }));
}

/**
 * Field errors of a 422 answer, split by part of the form: "attributes.x" and "billingAddress.x" lose their
 * prefix; other fields stay as they are.
 */
export function splitErrors(errors: readonly FieldError[] | undefined): { customer: Record<string, string>; attributes: Record<string, string>; address: Record<string, string> } {
  const result = { customer: {} as Record<string, string>, attributes: {} as Record<string, string>, address: {} as Record<string, string> };
  for (const error of errors ?? []) {
    if (error.field.startsWith('attributes.')) {
      result.attributes[error.field.slice(11)] = error.code;
    } else if (error.field.startsWith('billingAddress.')) {
      result.address[error.field.slice(15)] = error.code;
    } else {
      result.customer[error.field] = error.code;
    }
  }

  return result;
}

const PASSWORD_ALPHABET = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** Random password from the cryptographic generator of the browser (the Ext JS backend used Math.random). */
export function generatePassword(length: number, random: (array: Uint32Array<ArrayBuffer>) => void = (array) => { crypto.getRandomValues(array); }): string {
  const size = Math.max(length, 12);
  const values = new Uint32Array(size);
  random(values);
  let password = '';
  for (const value of values) {
    password += PASSWORD_ALPHABET[value % PASSWORD_ALPHABET.length];
  }

  return password;
}

/** Amount in the format of the language (without currency: the amounts are sums over orders of all currencies). */
export function formatAmount(value: number, locale: string): string {
  return new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value);
}

// Addresses (C3a3)

/** Edit state of an address; text fields are never null in the form. */
export interface AddressEdit {
  company: string;
  department: string;
  vatId: string;
  salutation: string;
  title: string;
  firstname: string;
  lastname: string;
  street: string;
  additionalAddressLine1: string;
  additionalAddressLine2: string;
  zipcode: string;
  city: string;
  countryId: number | null;
  stateId: number | null;
  phone: string;
}

export const ADDRESS_TEXT_FIELDS = ['company', 'department', 'vatId', 'salutation', 'title', 'firstname', 'lastname', 'street', 'additionalAddressLine1', 'additionalAddressLine2', 'zipcode', 'city', 'phone'] as const;

export function addressState(address: Partial<Record<keyof AddressEdit, string | number | null>> | null, countryId: number | null = null): AddressEdit {
  const text = (name: (typeof ADDRESS_TEXT_FIELDS)[number]): string => {
    const value = address?.[name];
    return typeof value === 'string' ? value : '';
  };
  const id = (value: unknown): number | null => (typeof value === 'number' ? value : null);

  return {
    company: text('company'), department: text('department'), vatId: text('vatId'), salutation: text('salutation'),
    title: text('title'), firstname: text('firstname'), lastname: text('lastname'), street: text('street'),
    additionalAddressLine1: text('additionalAddressLine1'), additionalAddressLine2: text('additionalAddressLine2'),
    zipcode: text('zipcode'), city: text('city'), countryId: id(address?.countryId) ?? countryId, stateId: id(address?.stateId),
    phone: text('phone'),
  };
}

/**
 * Body of an address for the Admin API: empty text fields are left out (PUT empties fields not sent); null ids too.
 * Salutation, title and name default to the given person (new customer: its personal data).
 */
export function addressBody(address: AddressEdit, person: Partial<Pick<AddressEdit, 'salutation' | 'title' | 'firstname' | 'lastname'>> = {}): Record<string, string | number> {
  const body: Record<string, string | number> = {};
  for (const name of ADDRESS_TEXT_FIELDS) {
    const value = address[name].trim() || (name in person ? (person[name as keyof typeof person] ?? '').trim() : '');
    if (value !== '') {
      body[name] = value;
    }
  }
  if (address.countryId !== null) {
    body.countryId = address.countryId;
  }
  if (address.stateId !== null) {
    body.stateId = address.stateId;
  }

  return body;
}

// Orders (C3a4)

/** Amount with currency code; without a valid code only the number. */
export function formatMoney(value: number, currency: string, locale: string): string {
  if (/^[A-Z]{3}$/.test(currency)) {
    try {
      return new Intl.NumberFormat(locale, { style: 'currency', currency }).format(value);
    } catch {
      // unknown code: plain number below
    }
  }
  return formatAmount(value, locale);
}

/** "2026-03" as short month and year in the language of the user, e.g. "März 26". */
export function formatMonth(month: string, locale: string, style: 'short' | 'long' = 'short'): string {
  const [year, monthNumber] = month.split('-').map((part) => Number.parseInt(part, 10));
  if (!year || !monthNumber) {
    return month;
  }
  return new Intl.DateTimeFormat(locale, { month: style, year: style === 'short' ? '2-digit' : 'numeric', timeZone: 'UTC' }).format(
    new Date(Date.UTC(year, monthNumber - 1, 1)),
  );
}

/** Ticks of the value axis from 0: a clean step (1, 2 or 5 times a power of ten), at most five steps up to max. */
export function axisTicks(max: number): number[] {
  if (!(max > 0)) {
    return [0];
  }
  const rough = max / 4;
  const power = 10 ** Math.floor(Math.log10(rough));
  const step = [1, 2, 5, 10].map((factor) => factor * power).find((candidate) => candidate >= rough) ?? 10 * power;
  const ticks: number[] = [];
  for (let value = 0; value < max + step; value += step) {
    ticks.push(value);
  }
  return ticks;
}

/** Tick label: in full under 10,000, compact above. */
export function formatTick(value: number, max: number, locale: string): string {
  return new Intl.NumberFormat(locale, max >= 10000 ? { notation: 'compact', maximumFractionDigits: 1 } : { maximumFractionDigits: 0 }).format(value);
}

/** Texts of the sales chart instead of those of the customer orders (article statistic, C3c11); already translated. */
export interface SalesChartTexts {
  amount: string;
  count: string;
  countText: (count: number) => string;
  chartLabel: (total: string) => string;
}

/** Only http(s) addresses are opened as shop links (C3a8). */
export function isShopUrl(url: string): boolean {
  try {
    const parsed = new URL(url);
    return parsed.protocol === 'https:' || parsed.protocol === 'http:';
  } catch {
    return false;
  }
}

/**
 * "Log in as customer" (C3a8): opens the shop signed in as the customer in a new tab. The tab is opened before the
 * request, while the click still counts for pop-up blockers, and loses its opener, so the shop cannot reach the
 * backend window. Returns false without request if the browser blocked the tab; closes the tab if the request fails.
 */
export async function openShopAsCustomer(
  request: () => Promise<CustomerLoginLink>,
  open: (url: string, target: string) => Window | null,
): Promise<boolean> {
  const tab = open('about:blank', '_blank');
  if (tab === null) {
    return false;
  }
  tab.opener = null;
  try {
    const link = await request();
    if (!isShopUrl(link.url)) {
      throw new Error('The shop address is not valid.');
    }
    tab.location.replace(link.url);
    return true;
  } catch (error) {
    tab.close();
    throw error;
  }
}
