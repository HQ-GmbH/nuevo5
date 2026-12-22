// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { formatSize, parseSerials, variantLabel } from '../src/features/articles/articleEsd';
import articleEsdStatistic from '../src/features/articles/i18n/articleEsdStatistic';

describe('serial numbers (C3c11)', () => {
  it('splits lines of any kind, trims and drops empty lines and duplicates', () => {
    expect(parseSerials(' AB-1 \r\nab-1\n\n   \rCD-2\nAB-1\n')).toEqual(['AB-1', 'CD-2']);
    expect(parseSerials('')).toEqual([]);
  });
});

describe('ESD helpers (C3c11)', () => {
  it('labels variants with their text', () => {
    expect(variantLabel({ id: 1, number: 'SW1', text: '', main: true })).toBe('SW1');
    expect(variantLabel({ id: 2, number: 'SW1.1', text: 'rot XL', main: false })).toBe('SW1.1 (rot XL)');
  });

  it('formats file sizes', () => {
    expect(formatSize(980, 'de')).toBe('980 B');
    expect(formatSize(1536, 'de')).toBe('1,5 KB');
    expect(formatSize(12 * 1024 * 1024, 'en')).toBe('12 MB');
    expect(formatSize(null, 'de')).toBe('');
  });
});

describe('texts (C3c11)', () => {
  function keys(value: unknown, prefix = ''): string[] {
    return typeof value === 'object' && value !== null
      ? Object.entries(value).flatMap(([key, item]) => keys(item, `${prefix}${key}.`))
      : [prefix];
  }

  it('has the same keys in German and English', () => {
    expect(keys(articleEsdStatistic.en)).toEqual(keys(articleEsdStatistic.de));
  });
});
