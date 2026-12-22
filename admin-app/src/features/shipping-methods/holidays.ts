// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Holidays: dates of a rule in the browser, for the preview before saving. The server calculates the same way.
import type { HolidayRule } from '../../api/types/shipping-methods';

export const MAX_OFFSET = 200;

/** Easter Sunday of the Gregorian calendar (Meeus/Jones/Butcher). */
export function easterSunday(year: number): Date {
  const a = year % 19;
  const b = Math.floor(year / 100);
  const c = year % 100;
  const h = (19 * a + b - Math.floor(b / 4) - Math.floor((b - Math.floor((b + 8) / 25) + 1) / 3) + 15) % 30;
  const l = (32 + 2 * (b % 4) + 2 * Math.floor(c / 4) - h - (c % 4)) % 7;
  const m = Math.floor((a + 11 * h + 22 * l) / 451);
  const n = h + l - 7 * m + 114;

  return new Date(year, Math.floor(n / 31) - 1, (n % 31) + 1);
}

/** Days of a month in every year, so 28 for February. */
export function daysIn(month: number): number {
  return new Date(2025, month, 0).getDate();
}

function dateIn(rule: Exclude<HolidayRule, { type: 'other' }>, year: number): Date {
  if (rule.type === 'fixed') {
    return new Date(year, rule.month - 1, rule.day);
  }
  const date = easterSunday(year);
  date.setDate(date.getDate() + rule.offset);

  return date;
}

/** The next $count days of a rule, today included. */
export function nextDates(rule: HolidayRule, count: number, today = new Date()): Date[] {
  if (rule.type === 'other') {
    return [];
  }
  const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());

  return Array.from({ length: count + 2 }, (_, index) => dateIn(rule, start.getFullYear() - 1 + index)).filter((date) => date >= start).slice(0, count);
}
