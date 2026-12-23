// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Dates, amounts and sizes in the language of the user. Without a locale the language of the new backend is used, which
// is reactive in templates. null is shown as "–"; a value that cannot be read is shown as it is.
import { i18n } from './i18n';

const NONE = '–';

type Maybe<T> = T | null | undefined;

export function currentLocale(): string {
  return i18n.global.locale.value;
}

/**
 * Local date of "2026-01-15", "2026-01-15 08:05:00" or a time with offset. Not new Date("2026-01-15"): that would be
 * midnight in UTC and can show the previous day.
 */
function parse(value: string): Date | null {
  const day = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  const date = day ? new Date(Number(day[1]), Number(day[2]) - 1, Number(day[3])) : new Date(value.replace(' ', 'T'));
  if (Number.isNaN(date.getTime()) || (day && date.getDate() !== Number(day[3]))) {
    return null;
  }

  return date;
}

function dateText(value: Maybe<string>, options: Intl.DateTimeFormatOptions, locale: string): string {
  if (value === null || value === undefined || value === '') {
    return NONE;
  }
  const date = parse(value);

  return date === null ? value : new Intl.DateTimeFormat(locale, options).format(date);
}

/** "15.01.2026"; the time of a value with time is left out. */
export function formatDate(value: Maybe<string>, locale: string = currentLocale()): string {
  return dateText(value, { dateStyle: 'medium' }, locale);
}

/** "15.01.2026, 08:05" */
export function formatDateTime(value: Maybe<string>, locale: string = currentLocale(), timeStyle: 'short' | 'medium' = 'short'): string {
  return dateText(value, { dateStyle: 'medium', timeStyle }, locale);
}

/** "01.01.2026 – 31.01.2026", for a single day only this day. */
export function formatDateRange(from: Maybe<string>, to: Maybe<string>, locale: string = currentLocale()): string {
  const [first, last] = [formatDate(from, locale), formatDate(to, locale)];

  return first === last ? first : `${first} – ${last}`;
}

/** Value of any kind, e.g. of a setting: days and times ("2026-01-15 08:05:00") readable, everything else as it is. */
export function formatStored(value: unknown, locale: string = currentLocale()): string {
  const text = String(value);
  if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
    return formatDate(text, locale);
  }

  return /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(text) ? formatDateTime(text, locale) : text;
}

function numberText(value: Maybe<number>, options: Intl.NumberFormatOptions, locale: string): string {
  return value === null || value === undefined || !Number.isFinite(value) ? NONE : new Intl.NumberFormat(locale, options).format(value);
}

/** Number with the given decimals; without digits up to three. */
export function formatNumber(value: Maybe<number>, digits?: number, locale: string = currentLocale()): string {
  return numberText(value, digits === undefined ? {} : { minimumFractionDigits: digits, maximumFractionDigits: digits }, locale);
}

/** Amount with currency; without a valid ISO code only the number with two decimals. */
export function formatMoney(value: Maybe<number>, currency: string | null, locale: string = currentLocale()): string {
  if (currency !== null && /^[A-Z]{3}$/.test(currency)) {
    try {
      return numberText(value, { style: 'currency', currency }, locale);
    } catch {
      // unknown code: plain number below
    }
  }

  return formatNumber(value, 2, locale);
}

/** "19 %" for 19 (not for 0.19), up to two decimals. */
export function formatPercent(value: Maybe<number>, locale: string = currentLocale()): string {
  return numberText(value === null || value === undefined ? value : value / 100, { style: 'percent', maximumFractionDigits: 2 }, locale);
}

const SIZE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB'] as const;

/** File size for people: 980 B, 1,5 KB, 12 MB. */
export function formatFileSize(bytes: Maybe<number>, locale: string = currentLocale()): string {
  if (bytes === null || bytes === undefined || !Number.isFinite(bytes)) {
    return NONE;
  }
  let value = bytes;
  let unit = 0;
  while (value >= 1024 && unit < SIZE_UNITS.length - 1) {
    value /= 1024;
    unit += 1;
  }

  return `${numberText(value, { maximumFractionDigits: unit === 0 ? 0 : 1 }, locale)} ${SIZE_UNITS[unit]}`;
}

/** Local date as "YYYY-MM-DD". */
export function isoDate(date: Date): string {
  const pad = (value: number, length = 2): string => String(value).padStart(length, '0');

  return `${pad(date.getFullYear(), 4)}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Day after "YYYY-MM-DD": "up to and including" of a column with time is sent as "before the next day". */
export function nextDay(day: string): string {
  const date = parse(day);
  if (date === null) {
    return day;
  }

  return isoDate(new Date(date.getFullYear(), date.getMonth(), date.getDate() + 1));
}
