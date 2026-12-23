// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Values of elements: raw value <=> form. The cases in fixtures/shared/emotion-values.json also count for the server.
import { describe, expect, it } from 'vitest';
import type { ConfigField } from '../src/api/types/common';
import { changedRaw, editedValue, missingValues, readValue, writeValue, type ValueField, type ValueForm } from '../src/features/emotion-designer/values';
import type { ElementField, ElementValue } from '../src/features/emotion-designer/types';
import fixture from './fixtures/shared/emotion-values.json';

interface Case {
  name: string;
  form: ValueForm;
  raw: unknown;
  readable: boolean;
  value?: ElementValue;
  written?: unknown;
}
const CASES = fixture as unknown as Case[];
const fieldOf = (form: ValueForm): ValueField => ({ name: 'f', valueType: form.type === 'json' ? 'json' : '', form });
const JSON_LIST = fieldOf({ type: 'json' });

describe('formats', () => {
  it.each(CASES.map((entry) => [entry.name, entry] as const))('%s', (_name, entry) => {
    const field = fieldOf(entry.form);
    const read = readValue(field, entry.raw);
    expect(read).toEqual(entry.readable ? { readable: true, value: entry.value } : { readable: false, raw: entry.raw });
    if (read.readable) {
      expect(writeValue(field, read.value)).toEqual(entry.written);
      // Nobody changed it, so every character stays
      expect(editedValue(field, entry.raw, structuredClone(read.value))).toBe(entry.raw);
    }
  });

  it('keeps unknown keys of list entries and their order', () => {
    const read = readValue(JSON_LIST, [{ position: 0, path: 'media/image/a.jpg', extra: { b: 1, a: 2 } }]);
    const [row] = (read.readable ? read.value : []) as Array<Record<string, unknown>>;
    expect(JSON.stringify(writeValue(JSON_LIST, [{ ...row, position: 1 }]))).toBe('[{"position":1,"path":"media/image/a.jpg","extra":{"b":1,"a":2}}]');
  });

  it('never shows a field without description, and replaces a value that cannot be read only with a new one', () => {
    expect(readValue({ name: 'f', valueType: null, form: null }, 'x')).toEqual({ readable: false, raw: 'x' });
    // Also a list of a plugin, whose structure nobody knows
    expect(readValue({ name: 'f', valueType: 'json', form: null }, [{ a: 1 }])).toEqual({ readable: false, raw: [{ a: 1 }] });
    expect(editedValue({ name: 'f', valueType: null, form: { type: 'boolean' } }, 'false', false)).toBe('');
  });

  it('shows only lists of rows, and text the server marks as invalid never', () => {
    expect([readValue(JSON_LIST, ['a']).readable, readValue(JSON_LIST, [[1]]).readable, readValue(JSON_LIST, [], true).readable]).toEqual([false, false, false]);
    expect(readValue({ ...JSON_LIST, valueType: 'JSON', form: { type: 'text' } }, null)).toEqual({ readable: true, value: [] });
  });

  it('writes numbers as decimals and keeps seconds', () => {
    const number = fieldOf({ type: 'float' });
    expect([0.0000001, 1e21, -0.25, 0].map((value) => writeValue(number, value))).toEqual(['0.0000001', '1000000000000000000000', '-0.25', '0']);
    expect(['09:00:00', '09:00:15'].map((value) => writeValue(fieldOf({ type: 'time' }), value))).toEqual(['09:00', '09:00:15']);
  });
});

describe('what is sent', () => {
  it('are the changed values, for new elements all', () => {
    const saved = { 1: 'a', 2: [{ x: 1 }], 3: null };
    expect(changedRaw(saved, { 1: 'a', 2: [{ x: 1 }], 3: null })).toEqual([]);
    expect(changedRaw(saved, { 1: 'b', 2: [{ x: 2 }], 3: null, 4: '' })).toEqual([{ fieldId: 1, value: 'b' }, { fieldId: 2, value: [{ x: 2 }] }, { fieldId: 4, value: '' }]);
    expect(changedRaw(null, { 1: 'a', 3: null })).toEqual([{ fieldId: 1, value: 'a' }, { fieldId: 3, value: null }]);
  });
});

describe('required fields', () => {
  const field = (name: string, more: Partial<ConfigField> = {}): ConfigField => ({ name, type: 'text', label: name, help: null, required: false, scope: 'record', default: null, value: null, inherited: false, readOnly: false, ...more });
  const chosen = (value: string) => [{ field: 'type', op: 'eq' as const, value }];
  const fields = [
    field('type', { type: 'select', required: true }),
    field('article', { type: 'entity', visibleWhen: chosen('selected'), requiredWhen: chosen('selected') }),
    field('category', { type: 'entity', visibleWhen: chosen('newcomer'), requiredWhen: chosen('newcomer') }),
    field('pictures', { required: true }),
    field('speed', { type: 'integer', required: true }),
    field('arrows', { type: 'boolean', required: true }),
  ];

  it('follow the other values; 0 and "off" are values, empty lists are not', () => {
    const values = { type: 'selected', article: null, category: null, pictures: [], speed: 0, arrows: false };
    expect(missingValues(fields, values)).toEqual(['article', 'pictures']);
    expect(missingValues(fields, { ...values, type: 'newcomer', pictures: [{ path: 'a' }] })).toEqual(['category']);
    expect(missingValues(fields, { type: ' ' })).toEqual(['type', 'pictures', 'speed', 'arrows']);
    const list: ElementField = { name: 'rows', type: 'json', label: 'rows', help: null, required: true, scope: 'record', default: [], readOnly: false, format: 'banner-slides' };
    expect([missingValues([list], { rows: [] }), missingValues([list], { rows: [{ path: 'a' }] }), missingValues([list], { rows: '[{' })]).toEqual([['rows'], [], []]);
  });
});
