// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { formatDate, formatDateRange, formatDateTime, formatFileSize, formatMoney, formatNumber, formatPercent, formatStored, isoDate, nextDay } from '../src/format';
import { i18n } from '../src/i18n';

/** Intl uses narrow and non-breaking spaces */
const plain = (text: string): string => text.replace(/[\u00a0\u202f]/g, ' ');

describe('format', () => {
  it('formats days without shifting them by the time zone', () => {
    expect(formatDate('2026-01-15', 'de')).toBe('15.01.2026');
    expect(formatDate('2026-01-15 23:59:00', 'de')).toBe('15.01.2026');
    expect(formatDateTime('2026-01-15 08:05:00', 'de')).toBe('15.01.2026, 08:05');
  });

  it('formats ranges, a single day once', () => {
    expect(formatDateRange('2026-01-01', '2026-01-31', 'de')).toBe('01.01.2026 – 31.01.2026');
    expect(formatDateRange('2026-01-01', '2026-01-31', 'en')).toBe(`${formatDate('2026-01-01', 'en')} – ${formatDate('2026-01-31', 'en')}`);
    expect(formatDateRange('2026-01-01', '2026-01-01', 'de')).toBe('01.01.2026');
  });

  it('finds days and times among the values of settings', () => {
    expect(formatStored('2026-01-15 08:05:00', 'de')).toBe('15.01.2026, 08:05');
    expect(formatStored('2026-01-15', 'de')).toBe('15.01.2026');
    expect([formatStored('SW-2026-01-15', 'de'), formatStored(12, 'de')]).toEqual(['SW-2026-01-15', '12']);
  });

  it('shows missing values as dash and unreadable ones as they are', () => {
    for (const format of [formatDate, formatDateTime]) {
      expect(format(null)).toBe('–');
      expect(format('')).toBe('–');
      expect(format('morgen')).toBe('morgen');
    }
    expect(formatDate('2026-02-31')).toBe('2026-02-31');
    expect([formatNumber(null), formatPercent(undefined), formatMoney(null, 'EUR'), formatFileSize(null), formatNumber(Number.NaN)]).toEqual(['–', '–', '–', '–', '–']);
  });

  it('formats amounts, numbers, percent and sizes', () => {
    expect(plain(formatMoney(1234.5, 'EUR', 'de'))).toBe('1.234,50 €');
    expect(formatMoney(1234.5, 'euro', 'de')).toBe('1.234,50');
    expect(formatMoney(1234.5, null, 'de')).toBe('1.234,50');
    expect(formatNumber(1234.5, 2, 'en')).toBe('1,234.50');
    expect(plain(formatPercent(19, 'de'))).toBe('19 %');
    expect([formatFileSize(980, 'de'), formatFileSize(1536, 'de'), formatFileSize(12 * 1024 ** 2, 'de')]).toEqual(['980 B', '1,5 KB', '12 MB']);
  });

  it('uses the language of the backend without a locale', () => {
    const before = i18n.global.locale.value;
    i18n.global.locale.value = 'en';
    expect(formatNumber(1234.5)).toBe('1,234.5');
    i18n.global.locale.value = 'de';
    expect(formatNumber(1234.5)).toBe('1.234,5');
    i18n.global.locale.value = before;
  });

  it('finds the next day over months, years and the change of the clock', () => {
    expect([nextDay('2026-01-31'), nextDay('2026-12-31'), nextDay('2028-02-28'), nextDay('2026-03-29'), nextDay('2026-10-25')])
      .toEqual(['2026-02-01', '2027-01-01', '2028-02-29', '2026-03-30', '2026-10-26']);
    expect(isoDate(new Date(2026, 0, 5))).toBe('2026-01-05');
  });
});
