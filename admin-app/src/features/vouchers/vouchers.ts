// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Vouchers: form state, changes to send and patterns of individual codes, without Vue.
import type { FieldValue } from '../../api/types/common';
import type { Voucher, VoucherCodeCounts, VoucherMode, VoucherStatus, VoucherType } from '../../api/types/vouchers';
import type { DateRangeValue } from '../../lists';
import { parsePrice } from '../manufacturers/manufacturers';

export const LIMITS = { description: 255, code: 100, pattern: 255, articles: 500, codesPerRun: 1000000 } as const;

export const STATUS_COLORS: Record<VoucherStatus, string> = { active: 'success', planned: 'info', expired: 'secondary', exhausted: 'warning', no_codes: 'warning' };

/** Amounts and numbers are texts as the user types them */
export interface VoucherEdit {
  description: string;
  type: VoucherType;
  mode: VoucherMode;
  voucherCode: string;
  orderCode: string;
  numberOfUnits: string;
  perCustomer: string;
  percental: boolean;
  value: string;
  minimumCharge: string;
  shippingFree: boolean;
  validity: DateRangeValue;
  tax: string;
  manufacturerId: number | null;
  strict: boolean;
  articleNumbers: string[];
  shopId: number | null;
  customerGroupId: number | null;
  customerStreamIds: number[];
  attributes: Record<string, FieldValue>;
}

export type VoucherBody = Partial<Record<string, FieldValue | Record<string, FieldValue>>>;

export function voucherState(data: Voucher | null, locale: string): VoucherEdit {
  const amount = (value: number): string => value.toFixed(2).replace('.', locale.startsWith('de') ? ',' : '.');

  return {
    description: data?.description ?? '',
    type: data?.type ?? 'discount',
    mode: data?.mode ?? 'general',
    voucherCode: data?.voucherCode ?? '',
    orderCode: data?.orderCode ?? '',
    numberOfUnits: data ? String(data.numberOfUnits) : '',
    perCustomer: String(data?.perCustomer ?? 1),
    percental: data?.percental ?? false,
    value: data ? amount(data.value) : '',
    minimumCharge: data ? amount(data.minimumCharge) : '',
    shippingFree: data?.shippingFree ?? false,
    validity: { from: data?.validFrom ?? null, to: data?.validTo ?? null },
    tax: data?.tax ?? 'default',
    manufacturerId: data?.manufacturerId ?? null,
    strict: data?.strict ?? false,
    articleNumbers: [...(data?.articleNumbers ?? [])],
    shopId: data?.shopId ?? null,
    customerGroupId: data?.customerGroupId ?? null,
    customerStreamIds: [...(data?.customerStreamIds ?? [])],
    attributes: { ...data?.attributes },
  };
}

/** Everything of the voucher except what has to be unique. */
export function copyState(data: Voucher, description: string, locale: string): VoucherEdit {
  return {
    ...voucherState(data, locale),
    description: description.slice(0, LIMITS.description),
    voucherCode: '',
    orderCode: '',
    numberOfUnits: data.mode === 'general' ? String(data.numberOfUnits) : '',
  };
}

/** Amount to send; one that cannot be read is sent as typed, so that the field gets the error. */
function amountOf(text: string): FieldValue {
  return text.trim() === '' ? null : parsePrice(text) ?? text;
}

function numberOf(text: string): FieldValue {
  const value = text.trim();

  return value === '' ? null : /^\d{1,9}$/.test(value) ? Number(value) : value;
}

function fields(edit: VoucherEdit): Record<string, FieldValue> {
  const general = edit.mode === 'general';
  // a cleared input can be null
  const text = (value: string | null): string => value ?? '';

  return {
    description: text(edit.description).trim(),
    type: edit.type,
    mode: edit.mode,
    ...(general ? { voucherCode: text(edit.voucherCode).trim() || null, numberOfUnits: numberOf(text(edit.numberOfUnits)), perCustomer: numberOf(text(edit.perCustomer)) } : {}),
    orderCode: text(edit.orderCode).trim(),
    percental: edit.percental,
    value: amountOf(text(edit.value)),
    minimumCharge: amountOf(text(edit.minimumCharge)),
    shippingFree: edit.shippingFree,
    validFrom: edit.validity.from,
    validTo: edit.validity.to,
    tax: edit.tax,
    manufacturerId: edit.manufacturerId,
    strict: edit.strict,
    articleNumbers: edit.articleNumbers,
    shopId: edit.shopId,
    customerGroupId: edit.customerGroupId,
    customerStreamIds: edit.customerStreamIds,
  };
}

/** Only the changed fields: a stored value that would not be accepted today does not block the others. */
export function voucherBody(stored: VoucherEdit | null, edit: VoucherEdit): VoucherBody {
  const now = fields(edit);
  const before = stored ? fields(stored) : {};
  const body: VoucherBody = Object.fromEntries(Object.entries(now).filter(([name, value]) => JSON.stringify(value) !== JSON.stringify(before[name])));
  if (stored === null && body.minimumCharge === null) {
    // the server takes the smallest possible one
    delete body.minimumCharge;
  }
  const attributes = Object.entries(edit.attributes).filter(([name, value]) => JSON.stringify(value) !== JSON.stringify(stored?.attributes[name]));
  if (attributes.length > 0) {
    body.attributes = Object.fromEntries(attributes);
  }

  return body;
}

/** "yesterday" as last day, so that nobody can redeem the voucher any more from now on. */
export function endedValidity(validity: DateRangeValue, today: Date = new Date()): DateRangeValue {
  const day = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 1);
  const to = [day.getFullYear(), String(day.getMonth() + 1).padStart(2, '0'), String(day.getDate()).padStart(2, '0')].join('-');

  return { from: validity.from !== null && validity.from > to ? to : validity.from, to };
}

// Codes: the same rules as on the server (Nuevo5\AdminApi\Voucher\CodePattern)

const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
const DIGITS = '0123456789';
/** Without 0 and O, 1 and I */
const CLEAR = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
const POSSIBILITIES_PER_CODE = 10000;

/** Alphabet of each character; null: other characters, too long or nothing random. */
function parts(pattern: string): string[] | null {
  if (pattern === '') {
    return Array<string>(10).fill(CLEAR);
  }
  const found: string[] = [];
  for (const [part] of pattern.matchAll(/%[sd]|[^]/gi)) {
    const kind = part.toLowerCase();
    if (kind === '%s' || kind === '%d') {
      found.push(kind === '%s' ? LETTERS : DIGITS);
    } else if (/^[A-Za-z0-9._+#*!:/-]$/.test(part)) {
      found.push(part);
    } else {
      return null;
    }
  }

  return found.length <= LIMITS.code && found.some((alphabet) => alphabet.length > 1) ? found : null;
}

export function patternProblem(pattern: string, codes: number): 'invalid' | 'too_simple' | null {
  const found = parts(pattern.trim());
  if (found === null) {
    return 'invalid';
  }

  return found.reduce((product, alphabet) => product * alphabet.length, 1) >= codes * POSSIBILITIES_PER_CODE ? null : 'too_simple';
}

/** Random character for each part. Real codes come from the server; this is for examples and suggestions. */
export function exampleCode(pattern = ''): string {
  const random = (size: number): number => crypto.getRandomValues(new Uint32Array(1))[0]! % size;

  return (parts(pattern.trim()) ?? []).map((alphabet) => alphabet[random(alphabet.length)]).join('');
}

/** What "replace" does with the codes of a voucher. */
export function replacePlan(codes: VoucherCodeCounts): { removed: number; kept: number } {
  const removed = Math.max(0, codes.free - codes.inCart);

  return { removed, kept: codes.total - removed };
}
