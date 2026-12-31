// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { ArticleDetail } from '../src/api/types/articles';
import {
  addRow, amountInput, articleBody, changedFields, copyRows, editState, otherAmount, parseNumber, percentOf, priceErrors, withoutMissing,
  priceFromPercent, priceState, priceWarnings, pricesBody, removeRow, rowTo, splitErrors, standardTax, type PriceRowEdit,
} from '../src/features/articles/articleDetail';

const suppliers = [{ id: 3, name: 'Hersteller' }];

function article(): ArticleDetail {
  return {
    id: 7,
    changed: '2026-12-19 10:00:00',
    name: 'Tee',
    supplierId: 3,
    supplierName: 'Hersteller',
    taxId: 1,
    taxRate: 19,
    active: true,
    highlight: false,
    description: null,
    descriptionLong: '<p>Text</p>',
    keywords: null,
    metaTitle: null,
    added: '2026-01-02',
    pseudoSales: 0,
    notification: false,
    template: '',
    priceGroupId: null,
    priceGroupActive: false,
    hiddenForCustomerGroups: [],
    configurator: false,
    variantCount: 1,
    mainVariant: {
      id: 9,
      number: 'SW1',
      additionalText: null,
      inStock: 5,
      stockMin: null,
      lastStock: false,
      shippingTime: null,
      releaseDate: null,
      weight: 0.25,
      width: null,
      height: null,
      length: null,
      ean: null,
      supplierNumber: null,
      purchasePrice: 4.5,
      unitId: null,
      purchaseUnit: null,
      referenceUnit: null,
      packUnit: null,
      minPurchase: 1,
      purchaseSteps: null,
      maxPurchase: null,
      shippingFree: false,
    },
    prices: [
      { customerGroupKey: 'EK', from: 10, to: null, price: 17.85, pseudoPrice: null, percent: 15, regulationPrice: null },
      { customerGroupKey: 'EK', from: 1, to: 9, price: 21, pseudoPrice: 24.99, percent: null, regulationPrice: null },
    ],
    priceWarnings: [],
    attributes: {},
    canSave: true,
  };
}

function row(from: string, price: string): PriceRowEdit {
  return { from, price, pseudoPrice: '', percent: '', regulationPrice: '' };
}

describe('article master data (C3c2)', () => {
  it('reads numbers with decimal comma or point', () => {
    expect(parseNumber('19,99')).toBe(19.99);
    expect(parseNumber(' 5 ')).toBe(5);
    expect(parseNumber('')).toBeNull();
    expect(parseNumber('1.000,00')).toBe('1.000,00');
    expect(amountInput(19.5, 'de')).toBe('19,50');
    expect(amountInput(null, 'de')).toBe('');
  });

  it('sends only the changed fields', () => {
    const loaded = article();
    const edit = editState(loaded, 'de');
    const original = articleBody(edit, suppliers);
    expect(changedFields(original, articleBody(edit, suppliers))).toEqual({});

    edit.name = 'Grüner Tee';
    edit.mainVariant.inStock = '12';
    edit.mainVariant.weight = '0,3';
    edit.mainVariant.ean = '';
    expect(changedFields(original, articleBody(edit, suppliers))).toEqual({ name: 'Grüner Tee', mainVariant: { inStock: 12, weight: 0.3 } });
  });

  it('chooses an existing manufacturer by name or sends a new name', () => {
    const edit = editState(article(), 'de');
    const original = articleBody(edit, suppliers);
    edit.supplier = 'Hersteller';
    expect(changedFields(original, articleBody(edit, suppliers))).toEqual({});
    edit.supplier = 'Neu';
    expect(changedFields(original, articleBody(edit, suppliers))).toEqual({ supplierName: 'Neu' });
  });

  it('starts a new article with today and sends all fields', () => {
    const edit = editState(null, 'de', '2026-12-19');
    expect(edit.added).toBe('2026-12-19');
    expect(edit.active).toBe(true);
    const body = changedFields(null, articleBody(edit, suppliers));
    expect(body.added).toBe('2026-12-19');
    expect((body.mainVariant as Record<string, unknown>).minPurchase).toBe(1);
  });
});

describe('tax rate of a new article', () => {
  it('is the highest one, whatever the order', () => {
    expect(standardTax([{ id: 5, rate: 0 }, { id: 4, rate: 7 }, { id: 1, rate: 19 }])).toBe(1);
    expect(standardTax([{ id: 1, rate: 20 }, { id: 4, rate: 10 }])).toBe(1);
    expect(standardTax([])).toBeNull();
  });
});

describe('article prices (C3c3)', () => {
  it('builds the tables per customer group sorted by quantity', () => {
    const state = priceState(article().prices, 'de');
    expect(state.EK?.map((item) => item.from)).toEqual(['1', '10']);
    expect(state.EK?.[0]?.price).toBe('21,00');
    expect(state.EK?.[1]?.percent).toBe('15,00');
    expect(rowTo(state.EK ?? [], 0)).toBe(9);
    expect(rowTo(state.EK ?? [], 1)).toBeNull();
  });

  it('adds, removes and copies rows', () => {
    const rows = addRow(addRow([]));
    expect(rows.map((item) => item.from)).toEqual(['1', '2']);
    expect(removeRow(rows, 0)).toEqual(rows);
    expect(removeRow(rows, 1)).toHaveLength(1);
    expect(removeRow([row('1', '5')], 0)).toEqual([]);
    const copy = copyRows(rows);
    expect(copy).toEqual(rows);
    expect(copy[0]).not.toBe(rows[0]);
  });

  it('computes discount and price against the first row as the Ext JS grid', () => {
    const rows = [row('1', '20,00'), row('10', '17,00')];
    expect(percentOf(rows, 1)).toBe(15);
    expect(percentOf(rows, 0)).toBeNull();
    expect(priceFromPercent(rows, 10)).toBe(18);
    expect(otherAmount('119', true, 19)).toBeCloseTo(100);
    expect(otherAmount('100', false, 19)).toBeCloseTo(119);
  });

  it('checks the tables as the server', () => {
    const errors = priceErrors({ EK: [row('2', '0'), row('2', 'x')], H: [row('1', '5'), { ...row('5', '4'), percent: '120' }] }, ['EK', 'B2B']);
    expect(errors).toEqual({
      'EK.0.from': 'first',
      'EK.0.price': 'min',
      'EK.1.from': 'order',
      'EK.1.price': 'type',
      'H.1.percent': 'max',
      B2B: 'required',
    });
    expect(priceErrors({ EK: [row('1', '5'), row('10', '4')] }, ['EK'])).toEqual({});
    // a new article: nothing to complain about before the first input
    expect(withoutMissing(priceErrors({ EK: [addRow([])[0]!].flat(), H: [row('1', 'x')] }, ['EK', 'B2B']))).toEqual({ 'H.0.price': 'type' });
  });

  it('warns about steps that are not cheaper than the step before', () => {
    expect(priceWarnings({ EK: [row('1', '10,00'), row('5', '10,00'), row('10', '9,50')], H: [row('1', '5'), row('2', '6')] })).toEqual({ 'EK.1': '1', 'H.1': '1' });
    expect(priceWarnings({ EK: [row('1', '10'), row('5', '9,99')] })).toEqual({});
  });

  it('sends all rows in the order of the customer groups and maps server errors back', () => {
    const sent = pricesBody({ H: [row('1', '8')], EK: [row('1', '10'), row('5', '9')] }, ['EK', 'H']);
    expect(sent.map((item) => [item.customerGroupKey, item.from, item.price])).toEqual([['EK', 1, 10], ['EK', 5, 9], ['H', 1, 8]]);
    const split = splitErrors(
      [
        { field: 'prices.2.price', code: 'min' },
        { field: 'prices.EK', code: 'required' },
        { field: 'attributes.attr1', code: 'length' },
        { field: 'mainVariant.number', code: 'taken' },
      ],
      sent,
    );
    expect(split).toEqual({
      article: { 'mainVariant.number': 'taken' },
      attributes: { attr1: 'length' },
      prices: { 'H.0.price': 'min', EK: 'required' },
    });
  });
});
