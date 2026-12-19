// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { allOf, changeField, countConditions, depth, emptyGroup, fromApi, newCondition, parseNumber, toApi, type FilterFieldDescription } from '../src/filterBuilder';

const FIELDS: FilterFieldDescription[] = [
  { name: 'active', type: 'boolean', group: 'article', operators: ['eq'] },
  { name: 'inStock', type: 'integer', group: 'variant', operators: ['eq', 'lt', 'gte', 'empty'] },
  { name: 'name', type: 'text', group: 'article', operators: ['contains', 'eq', 'empty'] },
  { name: 'supplier', type: 'option', group: 'article', operators: ['in', 'notIn'], optionType: 'id', optionSource: 'suppliers' },
  { name: 'price', type: 'number', group: 'price', operators: ['lt', 'gte'], parameter: { name: 'customerGroup', options: [{ value: 'EK', label: 'Shop' }] } },
  { name: 'releaseDate', type: 'date', group: 'variant', operators: ['gte'] },
];

function field(name: string): FilterFieldDescription {
  const found = FIELDS.find((item) => item.name === name);
  if (found === undefined) {
    throw new Error(name);
  }
  return found;
}

describe('filter builder (C3c12)', () => {
  it('starts conditions with the first operator and a fitting value', () => {
    expect(newCondition(field('active'))).toMatchObject({ field: 'active', operator: 'eq', value: true, parameter: null });
    expect(newCondition(field('supplier'))).toMatchObject({ operator: 'in', value: [] });
    expect(newCondition(field('price'))).toMatchObject({ operator: 'lt', value: '', parameter: 'EK' });
  });

  it('keeps operator and value only if they fit the new field', () => {
    const condition = { ...newCondition(field('inStock')), operator: 'gte', value: '5' };
    expect(changeField(condition, field('price'), field('inStock'))).toMatchObject({ field: 'price', operator: 'gte', value: '', parameter: 'EK' });
    expect(changeField({ ...condition, operator: 'empty' }, field('name'), field('inStock'))).toMatchObject({ field: 'name', operator: 'empty', value: '' });
  });

  it('parses numbers with comma or point', () => {
    expect(parseNumber('1,5')).toBe(1.5);
    expect(parseNumber(' 12 ')).toBe(12);
    expect(parseNumber('-0.25')).toBe(-0.25);
    expect(parseNumber('1.000,5')).toBeNull();
    expect(parseNumber('')).toBeNull();
  });

  it('sends complete conditions only', () => {
    const group = emptyGroup('any');
    const sub = emptyGroup('all');
    sub.conditions.push({ ...newCondition(field('price')), value: '9,99' }, { ...newCondition(field('releaseDate')), value: '2026-12' });
    group.conditions.push(
      { ...newCondition(field('inStock')), operator: 'lt', value: ' 3 ' },
      { ...newCondition(field('name')), value: '  ' },
      { ...newCondition(field('name')), operator: 'empty', value: 'ignored' },
      { ...newCondition(field('supplier')), value: [4, 7] },
      { ...newCondition(field('active')), value: false },
      sub,
      emptyGroup(),
    );
    expect(toApi(group, FIELDS)).toEqual({
      match: 'any',
      conditions: [
        { field: 'inStock', operator: 'lt', value: 3 },
        { field: 'name', operator: 'empty' },
        { field: 'supplier', operator: 'in', value: [4, 7] },
        { field: 'active', operator: 'eq', value: false },
        { match: 'all', conditions: [{ field: 'price', operator: 'lt', value: 9.99, parameter: 'EK' }] },
      ],
    });
    expect(countConditions(group)).toBe(7);
    expect(toApi(emptyGroup(), FIELDS)).toBeNull();
  });

  it('loads stored trees and drops unknown fields', () => {
    const stored = {
      match: 'any',
      conditions: [
        { field: 'inStock', operator: 'gte', value: 2 },
        { field: 'unknown', operator: 'eq', value: 1 },
        { field: 'name', operator: 'startsWith', value: 'x' },
        { match: 'all', conditions: [{ field: 'price', operator: 'lt', value: 5.5, parameter: 'EK' }] },
      ],
    };
    const group = fromApi(stored, FIELDS);
    expect(group.match).toBe('any');
    expect(group.conditions).toHaveLength(2);
    expect(group.conditions[0]).toMatchObject({ field: 'inStock', operator: 'gte', value: '2' });
    expect(toApi(group, FIELDS)).toEqual({
      match: 'any',
      conditions: [
        { field: 'inStock', operator: 'gte', value: 2 },
        { match: 'all', conditions: [{ field: 'price', operator: 'lt', value: 5.5, parameter: 'EK' }] },
      ],
    });
    expect(fromApi(null, FIELDS).conditions).toEqual([]);
  });

  it('combines trees without growing deeper than needed', () => {
    const a = { match: 'all' as const, conditions: [{ field: 'active', operator: 'eq', value: true }] };
    const b = { match: 'any' as const, conditions: [{ field: 'name', operator: 'contains', value: 'x' }, { field: 'name', operator: 'contains', value: 'y' }] };
    const c = { match: 'all' as const, conditions: [{ field: 'inStock', operator: 'lt', value: 1 }, b] };
    expect(allOf(null, null)).toBeNull();
    expect(allOf(a, null)).toBe(a);
    const combined = allOf(a, b, c);
    expect(combined).toEqual({ match: 'all', conditions: [a.conditions[0], b, c.conditions[0], b] });
    expect(depth(combined!)).toBe(2);
  });
});
