// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Payment methods: form state and changes to send, without Vue.
import type { FieldValue } from '../../api/types/common';
import type { PaymentMethod } from '../../api/types/payment-methods';
import { parsePrice } from '../manufacturers/manufacturers';

export const LIMITS = { name: 255, table: 70, additionalDescription: 65535 } as const;

/** Amounts and numbers are texts as the user types them */
export interface PaymentEdit {
  description: string;
  additionalDescription: string;
  name: string;
  active: boolean;
  position: string;
  esdActive: boolean;
  mobileInactive: boolean;
  surcharge: string;
  debitPercent: string;
  /** false: in all countries, whatever is chosen below */
  limitCountries: boolean;
  countryIds: number[];
  limitShops: boolean;
  shopIds: number[];
  countrySurcharges: Array<{ iso: string | null; amount: string }>;
  class: string;
  template: string;
  table: string;
  embedIFrame: string;
  attributes: Record<string, FieldValue>;
}

export type PaymentBody = Record<string, unknown>;

/** Amount with an optional minus (a discount); null if it cannot be read. */
export function parseAmount(text: string | null): number | null {
  const match = /^\s*([-\u2212])?\s*(.+)$/u.exec(text ?? '');
  const amount = parsePrice(match?.[2] ?? '');

  return amount === null ? null : match?.[1] && amount !== 0 ? -amount : amount;
}

export function amountText(value: number | null, locale: string): string {
  if (value === null) {
    return '';
  }
  // Old values can have more decimals; they must not change by looking at them
  const digits = /\.(\d+)$/.exec(String(value))?.[1]?.length ?? 0;
  // ... and three decimals would read as a thousands separator, so they get a fourth
  const text = digits <= 2 ? value.toFixed(2) : digits === 3 ? `${value}0` : String(value);

  return locale.startsWith('de') ? text.replace('.', ',') : text;
}

export function paymentState(data: PaymentMethod | null, locale: string): PaymentEdit {
  return {
    description: data?.description ?? '',
    additionalDescription: data?.additionalDescription ?? '',
    name: data?.name ?? '',
    active: data?.active ?? false,
    position: data ? String(data.position) : '',
    esdActive: data?.esdActive ?? false,
    mobileInactive: data?.mobileInactive ?? false,
    surcharge: amountText(data?.surcharge ?? 0, locale),
    debitPercent: amountText(data?.debitPercent ?? 0, locale),
    limitCountries: (data?.countryIds.length ?? 0) > 0,
    countryIds: [...(data?.countryIds ?? [])],
    limitShops: (data?.shopIds.length ?? 0) > 0,
    shopIds: [...(data?.shopIds ?? [])],
    countrySurcharges: (data?.countrySurcharges ?? []).map(({ iso, amount }) => ({ iso, amount: amountText(amount, locale) })),
    class: data?.class ?? '',
    template: data?.template ?? '',
    table: data?.table ?? '',
    embedIFrame: data?.embedIFrame ?? '',
    attributes: { ...data?.attributes },
  };
}

/** Number to send; a text that cannot be read is sent as typed, so that the field gets the error. */
function amountOf(text: string | null): number | string | null {
  return (text ?? '').trim() === '' ? 0 : parseAmount(text) ?? text;
}

function fields(edit: PaymentEdit): Record<string, unknown> {
  // a cleared input can be null
  const text = (value: string | null): string => (value ?? '').trim();
  const position = text(edit.position);

  return {
    description: text(edit.description),
    additionalDescription: edit.additionalDescription,
    name: text(edit.name),
    active: edit.active,
    position: /^-?\d{1,6}$/.test(position) ? Number(position) : position === '' ? null : position,
    esdActive: edit.esdActive,
    mobileInactive: edit.mobileInactive,
    surcharge: amountOf(edit.surcharge),
    debitPercent: amountOf(edit.debitPercent),
    countryIds: edit.limitCountries ? edit.countryIds : [],
    shopIds: edit.limitShops ? edit.shopIds : [],
    countrySurcharges: edit.countrySurcharges.map(({ iso, amount }) => ({ iso: iso ?? '', amount: text(amount) === '' ? null : parseAmount(amount) ?? amount })),
    class: text(edit.class),
    template: text(edit.template),
    table: text(edit.table),
    embedIFrame: text(edit.embedIFrame),
  };
}

/** Only the changed fields, so the server checks no old values. */
export function paymentBody(stored: PaymentEdit, edit: PaymentEdit, isNew: boolean): PaymentBody {
  const before = fields(stored);
  const body: PaymentBody = Object.fromEntries(Object.entries(fields(edit)).filter(([name, value]) => (isNew && (name === 'description' || name === 'name'))
    || JSON.stringify(value) !== JSON.stringify(before[name])));
  const attributes = Object.entries(edit.attributes).filter(([name, value]) => isNew || JSON.stringify(value) !== JSON.stringify(stored.attributes[name]));
  if (attributes.length > 0) {
    body.attributes = Object.fromEntries(attributes);
  }

  return body;
}

/** "Nur in ausgewählten" without a choice would mean everywhere; the page asks for a choice instead. */
export function missingChoice(edit: PaymentEdit): { countries: boolean; shops: boolean } {
  return { countries: edit.limitCountries && edit.countryIds.length === 0, shops: edit.limitShops && edit.shopIds.length === 0 };
}

const LETTERS: Record<string, string> = { ä: 'ae', ö: 'oe', ü: 'ue', ß: 'ss' };

/** Technical name from the shown one: "Kauf auf Rechnung" => "kauf_auf_rechnung". */
export function suggestName(description: string): string {
  return description.toLowerCase().replace(/[äöüß]/gu, (letter) => LETTERS[letter] ?? letter).normalize('NFD').replace(/[^a-z0-9]+/gu, '_').replace(/^_+|_+$/gu, '').slice(0, 60);
}

/** Surcharge for an example cart, as the shop adds it to the shipping costs. */
export function exampleSurcharge(edit: PaymentEdit, cart: number): number | null {
  const fixed = amountOf(edit.surcharge);
  const percent = amountOf(edit.debitPercent);

  return typeof fixed === 'number' && typeof percent === 'number' ? Math.round((fixed + cart * percent / 100) * 100) / 100 : null;
}
