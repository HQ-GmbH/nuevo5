// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Partner program: form state, changes to send, life time of the cookie and the chart, without Vue.
import type { Partner, PartnerInterval } from '../../api/types/banners-partners';
import type { FieldValue } from '../../api/types/common';
import type { ChartCategory } from '../../charts';
import { formatDate } from '../../format';
import { parsePrice } from '../manufacturers/manufacturers';
import { changedFields, type RecordBody, textOf } from './bodies';

/** Longest texts, as on the server */
export const LIMITS = {
  company: 255, trackingCode: 255, contact: 255, street: 255, zipCode: 15, city: 255, country: 255, phone: 50, fax: 50, email: 100, web: 255, profile: 60000,
} as const;
export type PartnerText = keyof typeof LIMITS;
const TEXTS = Object.keys(LIMITS) as PartnerText[];

/** Codes that begin like this belong to newsletters */
const RESERVED = 'scampaign';

const DAY = 86400;
/** Days offered for the cookie; 0: until the browser is closed */
export const COOKIE_DAYS = [0, 1, 7, 14, 30, 60, 90, 180, 365, 730] as const;

export interface PartnerEdit extends Record<PartnerText, string> {
  active: boolean;
  /** As the user types it */
  percent: string;
  cookieLifeTime: number;
  customerId: number | null;
  attributes: Record<string, FieldValue>;
}

export function partnerState(data: Partner | null, locale: string): PartnerEdit {
  const percent = String(data?.percent ?? 0).replace('.', locale.startsWith('de') ? ',' : '.');

  return {
    ...(Object.fromEntries(TEXTS.map((name) => [name, data?.[name] ?? ''])) as Record<PartnerText, string>),
    active: data?.active ?? true,
    percent,
    cookieLifeTime: data?.cookieLifeTime ?? 30 * DAY,
    customerId: data?.customerId ?? null,
    attributes: { ...data?.attributes },
  };
}

function fields(edit: PartnerEdit): Record<string, FieldValue> {
  const percent = edit.percent ?? '';

  return {
    ...Object.fromEntries(TEXTS.map((name) => [name, textOf(edit[name])])),
    active: edit.active,
    // one that cannot be read is sent as typed, so that the field gets the error
    percent: percent.trim() === '' ? null : parsePrice(percent) ?? percent,
    cookieLifeTime: edit.cookieLifeTime,
    customerId: edit.customerId,
  };
}

export function partnerBody(stored: PartnerEdit | null, edit: PartnerEdit): RecordBody {
  return changedFields(stored && fields(stored), fields(edit), stored?.attributes ?? null, edit.attributes);
}

export function isReserved(code: string | null): boolean {
  return (code ?? '').trim().toLowerCase().startsWith(RESERVED);
}

/** Choices for the cookie, with the stored value if it is another one. */
export function cookieChoices(stored: number): Array<{ value: number; days: number }> {
  const values = COOKIE_DAYS.map((days) => days * DAY);

  return [...new Set([...values, stored])].sort((a, b) => a - b).map((value) => ({ value, days: value / DAY }));
}

/** Months as "2026-03", weeks with their first day. */
export function stepCategories(steps: ReadonlyArray<{ start: string }>, interval: PartnerInterval, locale: string, week: (day: string) => string): ChartCategory[] {
  return steps.map(({ start }) => {
    if (interval === 'week') {
      const day = formatDate(start, locale);
      return { key: start, label: week(day), short: day };
    }
    const date = new Date(`${start}T00:00:00`);
    return {
      key: start,
      label: new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(date),
      short: new Intl.DateTimeFormat(locale, { month: 'short', year: '2-digit' }).format(date),
    };
  });
}

/** The last twelve months including the current one. */
export function lastYear(today: Date = new Date()): { from: string; to: string } {
  const text = (date: Date): string => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');

  return { from: text(new Date(today.getFullYear(), today.getMonth() - 11, 1)), to: text(today) };
}
