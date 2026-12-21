// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { CustomerStreamDetail } from '../src/api/types/customer-streams';
import { defaultCondition, freezeUpValue, numberOrNull, splitFreezeUp, streamBody, streamState, TYPE_GROUPS, valueForOperator } from '../src/features/customer-streams/customerStreams';

const stream: CustomerStreamDetail = {
  id: 3,
  name: 'Stammkunden',
  description: '',
  static: false,
  freezeUp: null,
  frozen: false,
  hasConditions: true,
  customerCount: 12,
  newsletterCount: 4,
  conditions: [{ type: 'hasOrderCount', minimumOrderCount: 3, operator: '>=' }],
  unsupportedConditions: [],
  attributes: {},
};

describe('customer streams', () => {
  it('lists every condition type once in the menu groups', () => {
    const types = TYPE_GROUPS.flatMap((group) => group.types);
    expect(types).toHaveLength(35);
    expect(new Set(types).size).toBe(35);
  });

  it('creates conditions with start values per parameter kind', () => {
    expect(defaultCondition('hasOrderCount', { minimumOrderCount: 'count', operator: 'compare' })).toEqual({ type: 'hasOrderCount', minimumOrderCount: 1, operator: '>=' });
    expect(defaultCondition('isInCustomerGroup', { ids: 'ids' })).toEqual({ type: 'isInCustomerGroup', ids: [] });
    expect(defaultCondition('customerAttribute', { field: 'field', operator: 'attributeOperator', value: 'attributeValue' }, ['attr1'])).toEqual({
      type: 'customerAttribute',
      field: 'attr1',
      operator: '=',
      value: '',
    });
    expect(defaultCondition('hasCanceledOrders', {})).toEqual({ type: 'hasCanceledOrders' });
  });

  it('turns the value into a range or list when the operator needs one', () => {
    expect(valueForOperator('BETWEEN', 18)).toEqual({ min: 18, max: null });
    expect(valueForOperator('IN', 'a')).toEqual(['a']);
    expect(valueForOperator('IN', '')).toEqual([]);
    expect(valueForOperator('=', ['a', 'b'])).toBe('a');
    expect(valueForOperator('>=', { min: 20, max: 30 })).toBe(20);
  });

  it('reads empty number fields as null', () => {
    expect(numberOrNull('')).toBeNull();
    expect(numberOrNull('12.5')).toBe(12.5);
    expect(numberOrNull('x')).toBeNull();
  });

  it('builds the freeze time with the offset of the browser and splits it again', () => {
    expect(freezeUpValue('', '10:00')).toBeNull();
    const value = freezeUpValue('2027-03-01', '08:30');
    expect(value).toMatch(/^2027-03-01T08:30:00[+-]\d{2}:\d{2}$/);
    expect(splitFreezeUp(value)).toEqual({ date: '2027-03-01', time: '08:30' });
    expect(splitFreezeUp(null)).toEqual({ date: '', time: '' });
  });

  it('sends only the changes, and the freeze time only for static streams', () => {
    const original = streamState(stream);
    const edited = streamState(stream);
    expect(streamBody(original, edited)).toEqual({});

    edited.name = 'Treue Kunden';
    edited.freezeDate = '2027-01-01';
    expect(streamBody(original, edited)).toEqual({ name: 'Treue Kunden' });

    edited.static = true;
    const body = streamBody(original, edited);
    expect(body.static).toBe(true);
    expect(body.freezeUp).toMatch(/^2027-01-01T00:00:00/);

    edited.conditions[0]!.minimumOrderCount = 5;
    expect(streamBody(original, edited).conditions).toEqual([{ type: 'hasOrderCount', minimumOrderCount: 5, operator: '>=' }]);
    // the copy in the edit state does not change the original
    expect(original.conditions[0]!.minimumOrderCount).toBe(3);
  });

  it('sends everything for a new stream', () => {
    expect(streamBody(null, streamState(null))).toEqual({ name: '', description: '', static: false, conditions: [] });
  });
});
