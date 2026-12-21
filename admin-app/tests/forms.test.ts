// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { ConfigField } from '../src/api/types/common';
import {
  changedValues, errorsByField, fromDateTimeInput, fromTimeInput, initialValues, INTERVAL_PRESETS, intervalParts, toDateTimeInput,
} from '../src/forms';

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

  it('converts datetime values for the browser input and back', () => {
    expect(toDateTimeInput('2026-12-17 08:05:00')).toBe('2026-12-17T08:05:00');
    expect(toDateTimeInput(null)).toBe('');
    expect(toDateTimeInput('17.12.2026')).toBe('');
    expect(fromDateTimeInput('2026-12-17T08:05')).toBe('2026-12-17 08:05:00');
    expect(fromDateTimeInput('2026-12-17T08:05:30')).toBe('2026-12-17 08:05:30');
    expect(fromDateTimeInput('')).toBeNull();
  });

  it('treats an empty date like no value', () => {
    const date: ConfigField = {
      name: 'from',
      type: 'date',
      label: 'Ab',
      help: null,
      required: false,
      scope: 'record',
      default: null,
      value: null,
      inherited: false,
      readOnly: false,
    };
    expect(changedValues([date], { from: '' })).toEqual({});
    expect(changedValues([date], { from: '2026-12-17' })).toEqual({ from: '2026-12-17' });
  });

  it('converts time inputs and typed intervals', () => {
    expect(fromTimeInput('07:05')).toBe('07:05:00');
    expect(fromTimeInput('07:05:09')).toBe('07:05:09');
    expect(fromTimeInput('')).toBeNull();
    const interval = field({ name: 'every', type: 'interval', value: 3600 });
    expect(changedValues([interval], { every: '600' })).toEqual({ every: 600 });
    expect(changedValues([interval], { every: 3600 })).toEqual({});
  });

  it('names intervals by their largest whole unit', () => {
    expect(intervalParts(7200)).toEqual({ count: 2, unit: 'hours' });
    expect(intervalParts(604800)).toEqual({ count: 1, unit: 'weeks' });
    expect(intervalParts(90)).toEqual({ count: 90, unit: 'seconds' });
    expect(INTERVAL_PRESETS).toContain(86400);
  });
});
