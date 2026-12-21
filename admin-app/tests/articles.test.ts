// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { categoryLabel, countFilters, displayName, emptyFilters, formatPrice, infoHints, operatorFilters, parseColumns } from '../src/features/articles/articles';

describe('article filters (C3c1)', () => {
  it('lists only main variants unless variants are shown', () => {
    expect(operatorFilters(emptyFilters())).toEqual({ mainVariant: { eq: 'true' } });
    expect(operatorFilters({ ...emptyFilters(), showVariants: true })).toEqual({});
    expect(countFilters(emptyFilters())).toBe(0);
  });

  it('maps the filter panel to the list schema', () => {
    const state = {
      ...emptyFilters(),
      showVariants: true,
      supplierId: 3,
      taxId: null,
      categoryId: 12,
      priceGroups: ['H', 'B2B', 'x,y'],
      flags: { lastStock: true, hasCategory: false, active: null },
      inStockMax: ' 0 ',
      ean: ' 4006 ',
      supplierNumber: '',
      addedFrom: '2026-01-01',
      addedTo: '2026-13',
    };
    expect(operatorFilters(state)).toEqual({
      supplierId: { eq: 3 },
      categoryId: { eq: 12 },
      priceGroup: { in: 'H,B2B' },
      lastStock: { eq: 'true' },
      hasCategory: { eq: 'false' },
      inStock: { lte: 0 },
      ean: { contains: '4006' },
      added: { gte: '2026-01-01' },
    });
    expect(countFilters(state)).toBe(8);
  });

  it('ignores stock that is not a whole number and cleared fields', () => {
    expect(operatorFilters({ ...emptyFilters(), showVariants: true, inStockMax: '1.5' })).toEqual({});
    expect(operatorFilters({ ...emptyFilters(), showVariants: true, inStockMax: null, ean: null, supplierNumber: null })).toEqual({});
  });
});

describe('article list cells', () => {
  it('shows the variant text with the name', () => {
    expect(displayName({ name: 'Shirt', additionalText: 'Rot XL' })).toBe('Shirt – Rot XL');
    expect(displayName({ name: 'Tee', additionalText: null })).toBe('Tee');
  });

  it('formats prices without currency', () => {
    expect(formatPrice(119, 'de-DE')).toBe('119,00');
    expect(formatPrice(null, 'de-DE')).toBe('–');
  });

  it('has the hints of the info column', () => {
    expect(infoHints({ hasImage: false, configurator: true, hasCategory: false })).toEqual(['noImage', 'hasConfigurator', 'noCategory']);
    expect(infoHints({ hasImage: true, configurator: false, hasCategory: true })).toEqual([]);
  });

  it('names categories with their parents', () => {
    expect(categoryLabel({ name: 'Tees', path: ['Deutsch', 'Genuss'] })).toBe('Deutsch › Genuss › Tees');
  });
});

describe('chosen columns', () => {
  it('keeps only known columns in their order', () => {
    expect(parseColumns('["ean","nope","id"]')).toEqual(['id', 'ean']);
    expect(parseColumns('{"ean":true}')).toEqual([]);
    expect(parseColumns('not json')).toEqual([]);
    expect(parseColumns(null)).toEqual([]);
  });
});
