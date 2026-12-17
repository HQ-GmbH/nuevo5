// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { ConfigField } from '../src/api/types';
import { changedValues, errorsByField, initialValues } from '../src/forms';

function field(overrides: Partial<ConfigField>): ConfigField {
  return {
    name: 'f', type: 'text', label: 'F', help: null, required: false, scope: 'shop', default: null,
    value: null, inherited: true, readOnly: false, ...overrides,
  };
}

describe('generic forms', () => {
  const fields = [
    field({ name: 'url', value: 'https://a.example' }),
    field({ name: 'secret', type: 'password', value: null, isSet: true }),
    field({ name: 'timeout', type: 'integer', value: 10 }),
    field({ name: 'modes', type: 'select', multiple: true, value: ['a'] }),
    field({ name: 'debug', type: 'boolean', scope: 'global', value: false, readOnly: true }),
  ];

  it('starts passwords empty and copies lists', () => {
    const values = initialValues(fields);
    expect(values.secret).toBe('');
    expect(values.modes).toEqual(['a']);
    expect(values.modes).not.toBe(fields[3]?.value);
  });

  it('sends only changes, passwords only when typed, never read-only fields', () => {
    const values = initialValues(fields);
    expect(changedValues(fields, values)).toEqual({});

    values.timeout = '30';
    values.modes = ['a', 'b'];
    values.debug = true;
    expect(changedValues(fields, values)).toEqual({ timeout: 30, modes: ['a', 'b'] });

    values.secret = 'neu';
    expect(changedValues(fields, values).secret).toBe('neu');
  });

  it('sends null for fields to reset and for emptied numbers', () => {
    const values = initialValues(fields);
    values.timeout = ' ';
    expect(changedValues(fields, values, new Set(['url']))).toEqual({ url: null, timeout: null });
  });

  it('maps field errors', () => {
    expect(errorsByField([{ field: 'timeout', code: 'max' }])).toEqual({ timeout: 'max' });
    expect(errorsByField(undefined)).toEqual({});
  });
});
