// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shipping methods: form state, changes to send and example costs, without Vue.
import type { FieldValue } from '../../api/types/common';
import type { ShippingCalculation, ShippingMethod, ShippingType } from '../../api/types/shipping-methods';
import { amountText, parseAmount } from '../payment-methods/payment';

export const LIMITS = { name: 255, comment: 255, text: 65535 } as const;

export const TYPES: readonly ShippingType[] = [0, 1, 2, 3, 4];
export const CALCULATIONS: readonly ShippingCalculation[] = [0, 1, 2, 3];

/** Digits after the decimal separator the shop compares with: kilograms, money, pieces, own value */
const DECIMALS: Record<ShippingCalculation, number> = { 0: 3, 1: 2, 2: 0, 3: 2 };

/** Amounts and numbers are texts as the user types them */
export interface CostEdit {
  from: string;
  value: string;
  factor: string;
}

export interface ShippingEdit {
  name: string;
  description: string;
  comment: string;
  statusLink: string;
  active: boolean;
  position: string;
  type: ShippingType;
  calculation: ShippingCalculation;
  surchargeCalculation: number;
  taxId: number | null;
  shippingFreeFrom: string;
  shopId: number | null;
  customerGroupId: number | null;
  countryIds: number[];
  paymentIds: number[];
  categoryIds: number[];
  holidayIds: number[];
  bindShippingFree: number;
  bindInStock: number;
  bindLastStock: boolean;
  timeFrom: string;
  timeTo: string;
  weekdayFrom: number | null;
  weekdayTo: number | null;
  weightFrom: string;
  weightTo: string;
  priceFrom: string;
  priceTo: string;
  costs: CostEdit[];
  bindSql: string;
  calculationSql: string;
  attributes: Record<string, FieldValue>;
}

export type ShippingBody = Record<string, unknown>;

/** Number without thousands separators: "31,5" and "0.001"; null if it cannot be read. */
export function parseNumber(text: string | null): number | null {
  const value = (text ?? '').trim();

  return /^-?\d+(?:[.,]\d+)?$/.test(value) ? Number(value.replace(',', '.')) : null;
}

export function numberText(value: number | null, locale: string): string {
  const text = value === null ? '' : String(value);

  return locale.startsWith('de') ? text.replace('.', ',') : text;
}

/** Start of a cost row in the unit of the table. */
export function parseFrom(text: string | null, calculation: ShippingCalculation): number | null {
  return calculation === 1 ? parseAmount(text) : parseNumber(text);
}

function fromText(value: number, calculation: ShippingCalculation, locale: string): string {
  return calculation === 1 ? amountText(value, locale) : numberText(value, locale);
}

/** First row of an empty table: free of charge */
export function emptyCosts(calculation: ShippingCalculation, locale: string): CostEdit[] {
  return [{ from: fromText(calculation === 2 ? 1 : 0, calculation, locale), value: amountText(0, locale), factor: amountText(0, locale) }];
}

export function shippingState(data: ShippingMethod | null, locale: string): ShippingEdit {
  const calculation = data?.calculation ?? 0;

  return {
    name: data?.name ?? '',
    description: data?.description ?? '',
    comment: data?.comment ?? '',
    statusLink: data?.statusLink ?? '',
    active: data?.active ?? false,
    position: data ? String(data.position) : '',
    type: data?.type ?? 0,
    calculation,
    surchargeCalculation: data?.surchargeCalculation ?? 0,
    taxId: data?.taxId ?? null,
    shippingFreeFrom: amountText(data?.shippingFreeFrom ?? null, locale),
    shopId: data?.shopId ?? null,
    customerGroupId: data?.customerGroupId ?? null,
    countryIds: [...(data?.countryIds ?? [])],
    paymentIds: [...(data?.paymentIds ?? [])],
    categoryIds: [...(data?.categoryIds ?? [])],
    holidayIds: [...(data?.holidayIds ?? [])],
    bindShippingFree: data?.bindShippingFree ?? 0,
    bindInStock: data?.bindInStock ?? 0,
    bindLastStock: data?.bindLastStock ?? false,
    timeFrom: data?.timeFrom ?? '',
    timeTo: data?.timeTo ?? '',
    weekdayFrom: data?.weekdayFrom ?? null,
    weekdayTo: data?.weekdayTo ?? null,
    weightFrom: numberText(data?.weightFrom ?? null, locale),
    weightTo: numberText(data?.weightTo ?? null, locale),
    priceFrom: amountText(data?.priceFrom ?? null, locale),
    priceTo: amountText(data?.priceTo ?? null, locale),
    costs: data
      ? data.costs.map(({ from, value, factor }) => ({ from: fromText(from, calculation, locale), value: amountText(value, locale), factor: amountText(factor, locale) }))
      : emptyCosts(calculation, locale),
    bindSql: data?.bindSql ?? '',
    calculationSql: data?.calculationSql ?? '',
    attributes: { ...data?.attributes },
  };
}

// a cleared input can be null
const trimmed = (value: string | null): string => (value ?? '').trim();

/** Number to send, $empty for an empty field; a text that cannot be read is sent as typed, so that the field gets the error. */
function send(text: string | null, parsed: number | null, empty: number | null): number | string | null {
  return trimmed(text) === '' ? empty : parsed ?? text;
}

function fields(edit: ShippingEdit): Record<string, unknown> {
  const position = trimmed(edit.position);

  return {
    name: trimmed(edit.name),
    description: edit.description,
    comment: trimmed(edit.comment),
    statusLink: trimmed(edit.statusLink),
    active: edit.active,
    position: /^-?\d{1,6}$/.test(position) ? Number(position) : position === '' ? null : position,
    type: edit.type,
    calculation: edit.calculation,
    surchargeCalculation: edit.surchargeCalculation,
    taxId: edit.taxId,
    shippingFreeFrom: send(edit.shippingFreeFrom, parseAmount(edit.shippingFreeFrom), null),
    shopId: edit.shopId,
    customerGroupId: edit.customerGroupId,
    // The API sends them sorted; another order is no change
    ...Object.fromEntries((['countryIds', 'paymentIds', 'categoryIds', 'holidayIds'] as const).map((name) => [name, [...edit[name]].sort((a, b) => a - b)])),
    bindShippingFree: edit.bindShippingFree,
    bindInStock: edit.bindInStock,
    bindLastStock: edit.bindLastStock,
    timeFrom: trimmed(edit.timeFrom) || null,
    timeTo: trimmed(edit.timeTo) || null,
    weekdayFrom: edit.weekdayFrom,
    weekdayTo: edit.weekdayTo,
    weightFrom: send(edit.weightFrom, parseNumber(edit.weightFrom), null),
    weightTo: send(edit.weightTo, parseNumber(edit.weightTo), null),
    priceFrom: send(edit.priceFrom, parseAmount(edit.priceFrom), null),
    priceTo: send(edit.priceTo, parseAmount(edit.priceTo), null),
    costs: edit.costs.map((row) => ({
      from: send(row.from, parseFrom(row.from, edit.calculation), null),
      value: send(row.value, parseAmount(row.value), 0),
      factor: send(row.factor, parseAmount(row.factor), 0),
    })),
    bindSql: trimmed(edit.bindSql) || null,
    calculationSql: trimmed(edit.calculationSql) || null,
  };
}

/** Only the changed fields, so the server checks no old values. A new unit always comes with its costs. */
export function shippingBody(stored: ShippingEdit, edit: ShippingEdit, isNew: boolean): ShippingBody {
  const before = fields(stored);
  const changed = (value: unknown, old: unknown): boolean => JSON.stringify(value) !== JSON.stringify(old);
  const body: ShippingBody = Object.fromEntries(Object.entries(fields(edit)).filter(([name, value]) => changed(value, before[name])
    || (name === 'costs' && (isNew || edit.calculation !== stored.calculation)) || (isNew && name === 'name')));
  const attributes = Object.entries(edit.attributes).filter(([name, value]) => isNew || changed(value, stored.attributes[name]));
  if (attributes.length > 0) {
    body.attributes = Object.fromEntries(attributes);
  }

  return body;
}

/** Rows by their start, as the shop reads them; rows that cannot be read stay at the end. */
export function sortCosts(costs: readonly CostEdit[], calculation: ShippingCalculation): CostEdit[] {
  const start = (row: CostEdit): number => parseFrom(row.from, calculation) ?? Number.POSITIVE_INFINITY;

  return [...costs].sort((a, b) => (start(a) === start(b) ? 0 : start(a) - start(b)));
}

/** Where a row ends: before the start of the next higher row. null: no end, or not to be told yet. */
export function endOf(costs: readonly CostEdit[], index: number, calculation: ShippingCalculation): number | null {
  const start = parseFrom(costs[index]?.from ?? null, calculation);
  const next = costs.map((row) => parseFrom(row.from, calculation)).filter((value): value is number => value !== null && start !== null && value > start);

  return next.length > 0 ? Math.min(...next) : null;
}

/**
 * Costs for a value (weight, price, quantity, own value) as the shop calculates them: the row with the highest start not
 * above the value, percent on top. A negative result means free of charge, except for surcharges and discounts. null: no
 * row applies or a number cannot be read.
 */
export function exampleCosts(costs: readonly CostEdit[], calculation: ShippingCalculation, value: number, type: ShippingType = 0): number | null {
  const rounded = Math.round(value * 10 ** DECIMALS[calculation]) / 10 ** DECIMALS[calculation];
  const row = sortCosts(costs, calculation).filter(({ from }) => (parseFrom(from, calculation) ?? Number.POSITIVE_INFINITY) <= rounded).at(-1);
  const fixed = row ? send(row.value, parseAmount(row.value), 0) : null;
  const percent = row ? send(row.factor, parseAmount(row.factor), 0) : null;

  if (typeof fixed !== 'number' || typeof percent !== 'number') {
    return null;
  }
  const result = Math.round((fixed + rounded * percent / 100) * 100) / 100;

  return type < 2 ? Math.max(0, result) : result;
}

/**
 * Days a shipping method is offered on, 1 Monday to 7 Sunday. If the first day is after the last one, the shop leaves
 * out both of them: from Friday to Monday means Saturday and Sunday.
 */
export function offeredWeekdays(from: number | null, to: number | null): number[] {
  const all = [1, 2, 3, 4, 5, 6, 7];
  if (from !== null && to !== null && from > to) {
    return all.filter((day) => day < to || day > from);
  }

  return all.filter((day) => day >= (from ?? 1) && day <= (to ?? 7));
}

/** Fields without a meaning for the type; their values are kept. */
export function usedFields(type: ShippingType): { scope: boolean; tax: boolean; customerTexts: boolean } {
  return {
    // The fallback ignores every condition
    scope: type !== 1,
    tax: type < 2,
    customerTexts: type < 2,
  };
}

/** Label of the fields that the page does not show for a type; an error there would not be seen. */
const HIDDEN_FALLBACK: Record<string, string> = {
  countryIds: 'countries', paymentIds: 'payments', shopId: 'shop', customerGroupId: 'customerGroup', weekdayFrom: 'weekdays', weekdayTo: 'weekdays', timeFrom: 'time', timeTo: 'time',
  weightFrom: 'weight', weightTo: 'weight', priceFrom: 'price', priceTo: 'price', categoryIds: 'categories', holidayIds: 'holidays', bindSql: 'bindSql',
};
const HIDDEN_SURCHARGE: Record<string, string> = { description: 'description', statusLink: 'statusLink', taxId: 'tax' };

/** Text keys (shippingMethod.field.…) of the fields with an error the page does not show for the type, each once. */
export function hiddenErrors(type: ShippingType, fields: readonly string[]): string[] {
  const hidden = type === 1 ? HIDDEN_FALLBACK : type > 1 ? HIDDEN_SURCHARGE : {};

  return [...new Set(fields.flatMap((field) => hidden[field] ?? []))];
}

/** Key of the text for an error code of a field: own ones of this module first. */
export function errorKey(section: 'shippingMethod' | 'holiday', code: string, exists: (key: string) => boolean): string {
  return [`${section}.error.${code}`, `form.error.${code}`].find(exists) ?? 'form.error.invalid';
}
