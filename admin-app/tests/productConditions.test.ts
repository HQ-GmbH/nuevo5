// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { ProductAttributeOption, ProductCondition, ProductConditionType, ProductStream } from '../src/api/types/product-streams';
import productConditionTexts from '../src/i18n/productConditions';
import {
  addableTypes, apiDateTime, changeAttribute, CONDITION_GROUPS, conditionErrors, entityOf, entityValue, newCondition, numbersOf, operatorsFor, rangeOf, unsupportedName,
} from '../src/productConditions';
import { attributeDefaults, defaultSorting, previewStateOf, streamBody, streamState } from '../src/features/product-streams/productStreams';

const PRICE: ProductConditionType = { type: 'price', parameters: { minPrice: 'amount', maxPrice: 'amount' }, repeatedBy: null };
const PROPERTY: ProductConditionType = { type: 'property', parameters: { groupId: 'group', valueIds: 'ids' }, repeatedBy: 'groupId' };
const NEW: ProductConditionType = { type: 'isNew', parameters: {}, repeatedBy: null };
const field = (input: ProductAttributeOption['input'], more: Partial<ProductAttributeOption> = {}): ProductAttributeOption => ({ name: 'attr1', label: 'Feld', help: null, input, ...more });

describe('article conditions', () => {
  it('has a title and an explanation for every type of the menu', () => {
    const types = CONDITION_GROUPS.flatMap((group) => group.types);
    expect(new Set(types).size).toBe(types.length);
    for (const texts of [productConditionTexts.de, productConditionTexts.en]) {
      expect(Object.keys(texts.productConditions.type).sort()).toEqual([...types].sort());
      expect(Object.keys(texts.productConditions.help).sort()).toEqual([...types].sort());
      expect(Object.keys(texts.productConditions.group).sort()).toEqual(CONDITION_GROUPS.map((group) => group.key).sort());
    }
  });

  it('takes numbers with a decimal comma and times with or without seconds', () => {
    expect(numbersOf(['1,5', '2.5', 'x', '3'])).toEqual([1.5, 2.5, 3]);
    expect([apiDateTime('2026-01-05T08:30'), apiDateTime('2026-01-05T08:30:15'), apiDateTime('')]).toEqual(['2026-01-05 08:30:00', '2026-01-05 08:30:15', '']);
  });

  it('tells why there is no preview', () => {
    expect(previewStateOf({ status: 422, errors: [{ field: 'shopId', code: 'option' }] })).toBe('shop');
    expect(previewStateOf({ status: 422, errors: [{ field: 'conditions.0.minPrice', code: 'required' }] })).toBe('incomplete');
    expect(previewStateOf({ status: 500 })).toBe('failed');
  });

  it('offers types once, unless they can be repeated, and unknown types last', () => {
    const unknown: ProductConditionType = { type: 'other', parameters: {}, repeatedBy: null };
    const conditions: ProductCondition[] = [{ type: 'price' }, { type: 'property' }];
    expect(addableTypes([PRICE, PROPERTY, NEW, unknown], conditions)).toEqual([
      { key: 'assortment', types: ['property'] },
      { key: 'dates', types: ['isNew'] },
      { key: null, types: ['other'] },
    ]);
  });

  it('starts a condition with values that fit its parameters', () => {
    expect(newCondition(PRICE)).toEqual({ type: 'price', minPrice: null, maxPrice: null });
    expect(newCondition(PROPERTY)).toEqual({ type: 'property', groupId: null, valueIds: [] });
    expect(newCondition(NEW)).toEqual({ type: 'isNew' });
    expect(rangeOf(PRICE)).toEqual(['minPrice', 'maxPrice']);
    expect(rangeOf(PROPERTY)).toBeNull();
  });

  it('offers comparisons that fit the field and keeps the stored one', () => {
    expect(operatorsFor(field('boolean'), '=')).toEqual(['=', '!=']);
    expect(operatorsFor(field('number'), 'CONTAINS')).toContain('CONTAINS');
    expect(operatorsFor(field('entity', { multiple: true }), 'CONTAINS')).toEqual(['CONTAINS']);
    expect(operatorsFor(undefined, '=')).toHaveLength(12);
    expect(changeAttribute({ type: 'productAttribute', field: 'x', operator: 'IN', value: ['a'] }, field('boolean'))).toEqual({ type: 'productAttribute', field: 'attr1', operator: '=', value: 1 });
    expect(changeAttribute({ type: 'productAttribute' }, field('entity', { multiple: true })).operator).toBe('CONTAINS');
  });

  it('looks for one record in a stored list', () => {
    const list = field('entity', { multiple: true, entity: { type: 'article', key: 'number' } });
    const single = field('entity', { entity: { type: 'manufacturer', key: 'id' } });
    expect(entityValue(list, 'SW10001')).toBe('|SW10001|');
    expect(entityOf(list, '|SW10001|')).toBe('SW10001');
    expect(entityOf(list, 'SW')).toBeNull();
    expect(entityValue(single, 17)).toBe('17');
    expect(entityOf(single, '17')).toBe(17);
    expect(entityOf(single, '')).toBeNull();
    expect(entityValue(single, null)).toBe('');
  });

  it('assigns errors to the condition and parameter', () => {
    const errors = [{ field: 'conditions.1.minPrice', code: 'required' }, { field: 'conditions.11.days', code: 'min' }, { field: 'name', code: 'required' }];
    expect(conditionErrors(errors, 1)).toEqual({ minPrice: 'required' });
    expect(conditionErrors([{ field: 'rule.0.valueIds.3', code: 'type' }], 0, 'rule')).toEqual({ valueIds: 'type' });
  });

  it('names unknown conditions shortly', () => {
    expect(unsupportedName('Acme\\Search\\VipCondition|3')).toBe('VipCondition');
    expect(unsupportedName('Vip')).toBe('Vip');
  });
});

describe('product streams', () => {
  const stream: ProductStream = {
    id: 3, changed: 'h:1', name: 'Aktion', description: '', type: 'condition', sortingId: null, conditions: [{ type: 'isNew' }], unsupportedConditions: ['Acme'], attributes: { attr1: 'a', attr2: null },
  };

  it('sends only what changed', () => {
    const original = streamState(stream);
    const edited = streamState(stream);
    expect(streamBody(original, edited)).toEqual({});
    edited.name = 'Neu';
    edited.unsupportedConditions = [];
    edited.attributes.attr2 = 'b';
    expect(streamBody(original, edited)).toEqual({ name: 'Neu', unsupportedConditions: [], attributes: { attr2: 'b' } });
    expect(stream.attributes.attr2).toBeNull();
  });

  it('sends everything a new stream needs', () => {
    const start = streamState(null, 5);
    expect(streamBody(start, { ...start, name: 'A' }, 'condition')).toEqual({ type: 'condition', name: 'A', description: '', sortingId: 5, conditions: [] });
    expect(streamBody(start, { ...start, name: 'A' }, 'selection')).toEqual({ type: 'selection', name: 'A', description: '', sortingId: 5 });
  });

  it('preselects an active sorting and the defaults of free text fields', () => {
    const options = { conditions: { types: [], attributeFields: [] }, currencies: [], customerGroups: [], attributes: { fields: [], unsupported: [] } };
    expect(defaultSorting({ ...options, sortings: [{ id: 1, name: 'A', active: false }, { id: 2, name: 'B', active: true }] })).toBe(2);
    expect(defaultSorting({ ...options, sortings: [] })).toBeNull();
    const attribute = { name: 'attr1', type: 'text' as const, label: 'A', help: null, required: false, scope: 'record' as const, default: 'x', readOnly: false, translatable: false };
    expect(attributeDefaults([attribute, { ...attribute, name: 'attr2', default: null }, { ...attribute, name: 'attr3', readOnly: true }])).toEqual({ attr1: 'x' });
  });
});
