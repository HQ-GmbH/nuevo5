// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { draftValue, formatValue, listConditions, massEditMenu, newDraft, operationsToApi, runProgress, type MassEditField } from '../src/features/articles/articleMassEdit';
import { emptyFilters } from '../src/features/articles/articles';

const FIELDS: MassEditField[] = [
  { name: 'active', scope: 'article', type: 'boolean', operators: ['set'] },
  { name: 'supplierId', scope: 'article', type: 'id', operators: ['set'] },
  { name: 'categories', scope: 'article', type: 'ids', operators: ['add', 'remove'] },
  { name: 'inStock', scope: 'variant', type: 'integer', operators: ['set', 'add', 'subtract'] },
  { name: 'price', scope: 'price', type: 'number', operators: ['set', 'add', 'subtract', 'percent'] },
  { name: 'pseudoPrice', scope: 'price', type: 'number', operators: ['set', 'clear'] },
  { name: 'attr.attr1', scope: 'attribute', type: 'datetime', operators: ['set', 'clear'], label: 'Termin' },
];

function field(name: string): MassEditField {
  const found = FIELDS.find((item) => item.name === name);
  if (found === undefined) {
    throw new Error(name);
  }
  return found;
}

describe('mass editing (C3c12)', () => {
  it('turns the filter panel and the search into conditions', () => {
    expect(listConditions(emptyFilters(), '')).toEqual({ conditions: null, mainVariantsOnly: true });
    const state = {
      ...emptyFilters(),
      showVariants: true,
      supplierId: 3,
      categoryId: 12,
      priceGroups: ['H', 'x,y'],
      flags: { lastStock: true, hasCategory: false, active: null },
      inStockMax: ' 0 ',
      ean: ' 4006 ',
      addedFrom: '2026-01-01',
      addedTo: '2026-13',
    };
    expect(listConditions(state, ' Tee ')).toEqual({
      mainVariantsOnly: false,
      conditions: {
        match: 'all',
        conditions: [
          { field: 'supplier', operator: 'in', value: [3] },
          { field: 'category', operator: 'in', value: [12] },
          { field: 'priceGroup', operator: 'in', value: ['H'] },
          { field: 'lastStock', operator: 'eq', value: true },
          { field: 'hasCategory', operator: 'eq', value: false },
          { field: 'inStock', operator: 'lte', value: 0 },
          { field: 'ean', operator: 'contains', value: '4006' },
          { field: 'added', operator: 'gte', value: '2026-01-01' },
          {
            match: 'any',
            conditions: [
              { field: 'number', operator: 'contains', value: 'Tee' },
              { field: 'name', operator: 'contains', value: 'Tee' },
              { field: 'supplierName', operator: 'contains', value: 'Tee' },
            ],
          },
        ],
      },
    });
  });

  it('builds the changes for the server', () => {
    const drafts = [
      { ...newDraft(field('price'), 'EK'), operator: 'percent', value: '-10,5' },
      { ...newDraft(field('inStock'), 'EK'), operator: 'add', value: '2' },
      { ...newDraft(field('categories'), null), value: [5, 6] },
      { ...newDraft(field('pseudoPrice'), 'H'), operator: 'clear' },
      { ...newDraft(field('attr.attr1'), null), value: '2026-12-19T10:30' },
    ];
    expect(drafts[1]?.customerGroup).toBeNull();
    expect(operationsToApi(drafts, FIELDS)).toEqual([
      { field: 'price', operator: 'percent', value: -10.5, customerGroup: 'EK' },
      { field: 'inStock', operator: 'add', value: 2 },
      { field: 'categories', operator: 'add', value: [5, 6] },
      { field: 'pseudoPrice', operator: 'clear', value: null, customerGroup: 'H' },
      { field: 'attr.attr1', operator: 'set', value: '2026-12-19 10:30:00' },
    ]);
    expect(operationsToApi([{ ...newDraft(field('inStock'), null), value: '1.5' }], FIELDS)).toBeNull();
    expect(operationsToApi([newDraft(field('supplierId'), null)], FIELDS)).toBeNull();
    expect(operationsToApi([], FIELDS)).toBeNull();
    expect(draftValue({ ...newDraft(field('active'), null), value: false }, field('active'))).toBe(false);
  });

  it('shows the progress of changing and restoring', () => {
    const counts = { open: 30, done: 60, failed: 5, restored: 0, unchanged: 5, restoreFailed: 0 };
    expect(runProgress({ status: 'open', total: 100, counts })).toBe(70);
    expect(runProgress({ status: 'restoring', total: 100, counts: { ...counts, open: 0, done: 20, restored: 40 } })).toBe(80);
    expect(runProgress({ status: 'done', total: 0, counts })).toBe(100);
  });

  it('formats values of changes', () => {
    expect(formatValue(true, 'de', 'Ja', 'Nein')).toBe('Ja');
    expect(formatValue(null, 'de', 'Ja', 'Nein')).toBe('–');
    expect(formatValue(1.5, 'de', 'Ja', 'Nein')).toBe('1,5');
    expect(formatValue(7, 'de', 'Ja', 'Nein')).toBe('7');
    expect(formatValue('2026-01-31', 'de', 'Ja', 'Nein', 'date')).toBe('31.01.2026');
    expect(formatValue('2026-01-31', 'de', 'Ja', 'Nein', 'text')).toBe('2026-01-31');
    expect(formatValue([1, 2], 'de', 'Ja', 'Nein')).toBe('1, 2');
  });

  it('shows the mass edit menu by privileges', () => {
    expect(massEditMenu({ canMassEdit: true })).toEqual({ menu: true, edit: true, runs: true });
    expect(massEditMenu({ canMassEdit: false, canManageRuns: true })).toEqual({ menu: true, edit: false, runs: true });
    expect(massEditMenu({ canMassEdit: false, canManageRuns: false })).toEqual({ menu: false, edit: false, runs: false });
    expect(massEditMenu({})).toEqual({ menu: false, edit: false, runs: false });
  });
});
