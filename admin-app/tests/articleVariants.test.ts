// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { ArticleConfigurator, ArticleVariantRow, VariantStep } from '../src/api/types/articles';
import { variantBody, variantEditState } from '../src/features/articles/articleDetail';
import {
  batchErrors, batchRows, bulkRows, combinationCount, configuratorBody, configuratorEdit, keptEdits, moveItem, prunedRules, rowChanges, rowEdit, runSteps,
  selectedOptions, validPattern,
} from '../src/features/articles/articleVariants';
import texts from '../src/features/articles/i18n/articleVariants';

function configurator(): ArticleConfigurator {
  return {
    articleId: 7,
    set: { id: 3, name: 'Set-SW1', type: 1, public: false },
    groups: [
      { id: 1, name: 'Farbe', description: null, position: 0, options: [{ id: 11, groupId: 1, name: 'Rot', position: 0 }, { id: 12, groupId: 1, name: 'Blau', position: 1 }] },
      { id: 2, name: 'Größe', description: null, position: 1, options: [{ id: 21, groupId: 2, name: 'S', position: 0 }, { id: 22, groupId: 2, name: 'M', position: 1 }, { id: 23, groupId: 2, name: 'L', position: 2 }] },
    ],
    dependencies: [{ parentId: 12, childId: 23 }],
    priceVariations: [{ options: [11], variation: 2.5, isGross: true }],
    taxRate: 19,
    mainVariantId: 70,
    variantCount: 5,
    canSave: true,
    canDelete: true,
  };
}

function row(overrides: Partial<ArticleVariantRow> = {}): ArticleVariantRow {
  return {
    id: 71,
    number: 'SW1.1',
    additionalText: null,
    optionText: 'Rot M',
    options: [],
    mainVariant: false,
    active: true,
    inStock: 5,
    price: 119,
    pseudoPrice: null,
    priceRows: 1,
    ean: null,
    weight: null,
    shippingTime: null,
    ...overrides,
  };
}

function keys(value: unknown, prefix = ''): string[] {
  if (typeof value !== 'object' || value === null) {
    return [prefix];
  }
  return Object.entries(value).flatMap(([key, child]) => keys(child, prefix === '' ? key : `${prefix}.${key}`)).sort();
}

describe('configurator', () => {
  it('builds the edit state and the body of PUT …/configurator', () => {
    const edit = configuratorEdit(configurator(), 'de');
    expect(edit.type).toBe(1);
    expect(edit.groups).toEqual([{ id: 1, options: [11, 12] }, { id: 2, options: [21, 22, 23] }]);
    expect(edit.priceVariations).toEqual([{ options: [11], variation: '2,5', isGross: true }]);
    expect(configuratorBody(edit)).toEqual({
      type: 1,
      groups: [{ id: 1, options: [11, 12] }, { id: 2, options: [21, 22, 23] }],
      dependencies: [{ parentId: 12, childId: 23 }],
      priceVariations: [{ options: [11], variation: 2.5, isGross: true }],
    });
    expect(configuratorEdit(null, 'de')).toEqual({ type: 0, groups: [], dependencies: [], priceVariations: [] });
  });

  it('counts combinations and drops groups without options from the body', () => {
    const edit = configuratorEdit(configurator(), 'de');
    expect(selectedOptions(edit.groups)).toEqual([11, 12, 21, 22, 23]);
    expect(combinationCount(edit.groups)).toBe(6);
    expect(combinationCount([])).toBe(0);
    edit.groups.push({ id: 5, options: [] });
    expect((configuratorBody(edit).groups as unknown[]).length).toBe(2);
  });

  it('removes rules with options that are no longer selected', () => {
    const edit = configuratorEdit(configurator(), 'de');
    edit.groups = [{ id: 1, options: [11] }, { id: 2, options: [21, 22, 23] }];
    edit.priceVariations.push({ options: [12, 21], variation: '1', isGross: false });
    expect(prunedRules(edit)).toEqual({
      dependencies: [],
      priceVariations: [{ options: [11], variation: '2,5', isGross: true }, { options: [21], variation: '1', isGross: false }],
    });
  });

  it('moves entries', () => {
    expect(moveItem([1, 2, 3], 0, 1)).toEqual([2, 1, 3]);
    expect(moveItem([1, 2, 3], 2, -1)).toEqual([1, 3, 2]);
    expect(moveItem([1, 2, 3], 0, -1)).toEqual([1, 2, 3]);
  });

  it('checks number patterns like the server', () => {
    expect(validPattern('{mainDetail.number}.{n}', true)).toBe(true);
    expect(validPattern('{mainDetail.number}.{options.name}', true)).toBe(false);
    expect(validPattern('{mainDetail.number}.{options.name}', false)).toBe(true);
    expect(validPattern('{mainDetail.number}', false)).toBe(false);
    expect(validPattern('{article.name}.{n}', true)).toBe(false);
    expect(validPattern('SW1', false)).toBe(false);
  });
});

describe('variant list', () => {
  it('sends only changed fields of changed rows', () => {
    const rows = [row(), row({ id: 72, number: 'SW1.2' })];
    const edits = { 71: rowEdit(rows[0]!), 72: rowEdit(rows[1]!) };
    expect(batchRows(rows, edits)).toEqual([]);
    edits[71].inStock = '7';
    edits[71].ean = ' 4006381333931 ';
    edits[72].active = false;
    edits[72].number = 'SW1.2 ';
    expect(batchRows(rows, edits)).toEqual([
      { id: 71, inStock: 7, ean: '4006381333931' },
      { id: 72, active: false },
    ]);
    expect(rowChanges(rows[0]!, { ...rowEdit(rows[0]!), shippingTime: '' })).toBeNull();
  });

  it('keeps changed fields when the list is read again', () => {
    const rows = [row(), row({ id: 72, number: 'SW1.2' })];
    const edits = { 71: { ...rowEdit(rows[0]!), inStock: '7' }, 72: { ...rowEdit(rows[1]!), ean: '123' } };
    // another field of the first row was saved elsewhere, the second row is on another page now
    const next = [row({ additionalText: 'neu' }), row({ id: 73, number: 'SW1.3' })];
    const kept = keptEdits(rows, edits, next);
    expect(Object.keys(kept)).toEqual(['71', '73']);
    expect(batchRows(next, kept)).toEqual([{ id: 71, inStock: 7 }]);
    expect(kept[71]!.additionalText).toBe('neu');
  });

  it('builds the rows of bulk editing', () => {
    expect(bulkRows([1, 2], { active: false, inStock: '3', shippingTime: null, additionalText: '' })).toEqual([
      { id: 1, active: false, inStock: 3, additionalText: null },
      { id: 2, active: false, inStock: 3, additionalText: null },
    ]);
    expect(bulkRows([1], { active: null, inStock: null, shippingTime: null, additionalText: null })).toEqual([]);
  });

  it('maps batch errors to variant ids', () => {
    const sent = [{ id: 71, number: 'x' }, { id: 72, inStock: 'a' }];
    expect(batchErrors(sent, [{ field: 'variants.1.inStock', code: 'type' }, { field: 'variants', code: 'type' }])).toEqual({ 72: { inStock: 'type' } });
  });

  it('keeps the fields of a variant through edit state and body', () => {
    const edit = variantEditState({
      id: 71, number: 'SW1.1', additionalText: null, inStock: 4, stockMin: null, lastStock: true, shippingTime: '3', releaseDate: null,
      weight: 0.5, width: null, height: null, length: null, ean: null, supplierNumber: null, purchasePrice: 2, unitId: null,
      purchaseUnit: null, referenceUnit: null, packUnit: null, minPurchase: 1, purchaseSteps: null, maxPurchase: null, shippingFree: false,
    }, 'de');
    expect(edit.weight).toBe('0,5');
    const body = variantBody(edit);
    expect(body.number).toBe('SW1.1');
    expect(body.weight).toBe(0.5);
    expect(body.lastStock).toBe(true);
    expect(body.purchasePrice).toBe(2);
  });
});

describe('steps', () => {
  it('runs until finished', async () => {
    const offsets: number[] = [];
    const last = await runSteps<VariantStep>(
      async (offset) => {
        offsets.push(offset);
        return { offset: Math.min(offset + 50, 120), total: 120, finished: offset + 50 >= 120 };
      },
      () => undefined,
    );
    expect(offsets).toEqual([0, 50, 100]);
    expect(last?.finished).toBe(true);
  });

  it('stops on request and without progress', async () => {
    let calls = 0;
    await runSteps<VariantStep>(async (offset) => ({ offset: offset + 1, total: 10, finished: false }), () => { calls += 1; }, () => calls >= 2);
    expect(calls).toBe(2);
    calls = 0;
    await runSteps<VariantStep>(async () => ({ offset: 0, total: 10, finished: false }), () => { calls += 1; });
    expect(calls).toBe(1);
  });
});

describe('texts', () => {
  it('has the same keys in German and English', () => {
    expect(keys(texts.en)).toEqual(keys(texts.de));
  });

  it('has no characters with a meaning in vue-i18n messages', () => {
    for (const text of keys(texts.de).map((key) => key.split('.').reduce<unknown>((value, part) => (value as Record<string, unknown>)[part], texts.de))) {
      expect(String(text)).not.toMatch(/[|@]/);
    }
  });
});
