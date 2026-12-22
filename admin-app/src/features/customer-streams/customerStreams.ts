// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Customer streams (C3a6): conditions, freeze time and the body for saving.
import type { CustomerStreamAmountChart, CustomerStreamDetail, CustomerStreamFormOptions, StreamCondition } from '../../api/types/customer-streams';
import type { ChartSeries } from '../../charts';

/** Parameters whose values come from a list of the form options. */
export const PARAMETER_CHOICES: Readonly<Record<string, keyof CustomerStreamFormOptions>> = {
  countryIds: 'countries',
  ids: 'customerGroups',
  shopIds: 'shops',
  paymentIds: 'payments',
  dispatchIds: 'dispatches',
  manufacturerIds: 'manufacturers',
  salutations: 'salutations',
};

export { ATTRIBUTE_OPERATORS, COMPARE_OPERATORS, numberOrNull, OPERATOR_KEYS, valueForOperator } from '../../conditionValues';

/** Order of the condition types in the menu "Bedingung hinzufügen": grouped by topic. */
export const TYPE_GROUPS: ReadonlyArray<{ key: string; types: readonly string[] }> = [
  { key: 'customer', types: ['isInCustomerGroup', 'isNotInCustomerGroup', 'salutation', 'notSalutation', 'age', 'accountMode', 'isCustomerSince', 'registeredInShop', 'notRegisteredInShop', 'hasAddressWithCountry', 'hasNoAddressWithCountry', 'hasNewsletterRegistration', 'hasNoNewsletterRegistration', 'customerAttribute', 'searchTerm'] },
  { key: 'orders', types: ['hasOrderCount', 'hasTotalOrderAmount', 'orderedInLastDays', 'notOrderedInLastDays', 'orderedAtWeekday', 'orderedOnDevice', 'orderedInShop', 'notOrderedInShop', 'orderedWithPayment', 'notOrderedWithPayment', 'orderedWithDelivery', 'notOrderedWithDelivery', 'hasCanceledOrders', 'hasNoCanceledOrders'] },
  { key: 'products', types: ['orderedProduct', 'notOrderedProduct', 'orderedProductOfCategory', 'notOrderedProductOfCategory', 'orderedProductOfManufacturer', 'notOrderedProductOfManufacturer'] },
];

function today(): string {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

/** A new condition with sensible start values for each parameter. */
export function defaultCondition(type: string, parameters: Readonly<Record<string, string>>, attributeFields: readonly string[] = []): StreamCondition {
  const condition: StreamCondition = { type };
  for (const [name, kind] of Object.entries(parameters)) {
    const defaults: Record<string, unknown> = {
      ids: [],
      strings: [],
      weekdays: [],
      devices: [],
      count: 1,
      amount: 0,
      compare: '>=',
      date: today(),
      text: '',
      accountMode: 0,
      ageOperator: '>=',
      ageValue: 18,
      field: attributeFields[0] ?? '',
      attributeOperator: '=',
      attributeValue: '',
    };
    condition[name] = defaults[kind] ?? null;
  }
  return condition;
}

/** Freeze time from the date and time fields, in ISO 8601 with the offset of the browser; null without a date. */
export function freezeUpValue(date: string, time: string): string | null {
  if (date === '') {
    return null;
  }
  const local = new Date(`${date}T${time === '' ? '00:00' : time}:00`);
  if (Number.isNaN(local.getTime())) {
    return null;
  }
  const offset = -local.getTimezoneOffset();
  const sign = offset >= 0 ? '+' : '-';
  const hours = String(Math.floor(Math.abs(offset) / 60)).padStart(2, '0');
  const minutes = String(Math.abs(offset) % 60).padStart(2, '0');
  return `${date}T${time === '' ? '00:00' : time}:00${sign}${hours}:${minutes}`;
}

/** Date and time fields of a stored freeze time, in the time zone of the browser. */
export function splitFreezeUp(value: string | null): { date: string; time: string } {
  if (value === null) {
    return { date: '', time: '' };
  }
  const moment = new Date(value);
  if (Number.isNaN(moment.getTime())) {
    return { date: '', time: '' };
  }
  const pad = (number: number): string => String(number).padStart(2, '0');
  return { date: `${moment.getFullYear()}-${pad(moment.getMonth() + 1)}-${pad(moment.getDate())}`, time: `${pad(moment.getHours())}:${pad(moment.getMinutes())}` };
}

/** Edit state of a stream. */
export interface StreamEdit {
  name: string;
  description: string;
  static: boolean;
  freezeDate: string;
  freezeTime: string;
  conditions: StreamCondition[];
}

export function streamState(stream: CustomerStreamDetail | null): StreamEdit {
  const freeze = splitFreezeUp(stream?.freezeUp ?? null);
  return {
    name: stream?.name ?? '',
    description: stream?.description ?? '',
    static: stream?.static ?? false,
    freezeDate: freeze.date,
    freezeTime: freeze.time,
    conditions: structuredClone(stream?.conditions ?? []),
  };
}

/** Body for POST/PUT: only what changed (everything for a new stream). */
export function streamBody(original: StreamEdit | null, edited: StreamEdit): Record<string, unknown> {
  const body: Record<string, unknown> = {};
  for (const key of ['name', 'description', 'static'] as const) {
    if (original === null || original[key] !== edited[key]) {
      body[key] = edited[key];
    }
  }
  const freezeUp = edited.static ? freezeUpValue(edited.freezeDate, edited.freezeTime) : null;
  const originalFreezeUp = original === null ? null : original.static ? freezeUpValue(original.freezeDate, original.freezeTime) : null;
  if (freezeUp !== originalFreezeUp) {
    body.freezeUp = freezeUp;
  }
  if (original === null || JSON.stringify(original.conditions) !== JSON.stringify(edited.conditions)) {
    body.conditions = edited.conditions;
  }
  return body;
}

/** Sales per stream as series of a chart: every stream and the customers without a stream. */
export function amountSeries(chart: CustomerStreamAmountChart, unassigned: string): ChartSeries[] {
  return [
    ...chart.streams.map((stream) => ({ key: String(stream.id), name: stream.name, values: chart.months.map((month) => month.streams[String(stream.id)] ?? 0) })),
    { key: 'unassigned', name: unassigned, values: chart.months.map((month) => month.unassigned) },
  ];
}
