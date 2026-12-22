// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Groups, dependent fields, records and files in the generic form. fixtures/shared/conditions.json is the common test
// case with the server, so both decide the same.
import { describe, expect, it } from 'vitest';
import type { ConfigField, FieldCondition, FieldGroup, FieldValue } from '../src/api/types/common';
import { changedValues, conditionMet, fieldSections, initialValues, isRequired, visibleFields } from '../src/forms';
import conditions from './fixtures/shared/conditions.json';
import example from './fixtures/shared/fields.json';

const fields = example.fields as unknown as ConfigField[];
const groups = example.groups as FieldGroup[];
const names = (list: readonly ConfigField[]): string[] => list.map((field) => field.name);
function field(name: string, more: Partial<ConfigField> = {}): ConfigField {
  return { name, type: 'text', label: name, help: null, required: false, scope: 'shop', default: null, value: null, inherited: false, readOnly: false, ...more };
}

describe('dependent fields', () => {
  it.each(conditions as Array<{ value: FieldValue; condition: FieldCondition; met: boolean }>)('$condition.op $condition.value with $value: $met', ({ value, condition, met }) => {
    expect(conditionMet(condition, value)).toBe(met);
  });

  it('shows and requires a field depending on another one', () => {
    const values = initialValues(fields);
    expect(names(visibleFields(fields, values))).toEqual(['logo', 'recommended', 'mailer']);
    values.mailer = 'smtp';
    expect(names(visibleFields(fields, values))).toContain('smtpHost');
    expect(isRequired(fields[3]!, fields, values)).toBe(true);
    expect(isRequired(fields[3]!, fields, { mailer: 'mail' })).toBe(false);
  });

  it('never sends hidden fields', () => {
    const values: Record<string, FieldValue> = { ...initialValues(fields), smtpHost: 'mail.example.com' };
    expect(changedValues(fields, values)).toEqual({});
    values.mailer = 'smtp';
    expect(changedValues(fields, values)).toEqual({ mailer: 'smtp', smtpHost: 'mail.example.com' });
  });

  it('hides a field if the one it depends on is hidden', () => {
    const chain = [field('a'), field('b', { value: 'x', visibleWhen: [{ field: 'a', op: 'notEmpty' }] }), field('c', { visibleWhen: [{ field: 'b', op: 'eq', value: 'x' }] })];
    expect(names(visibleFields(chain, { a: '', b: 'x' }))).toEqual(['a']);
    expect(names(visibleFields(chain, { a: '1', b: 'x' }))).toEqual(['a', 'b', 'c']);
  });

  it('compares typed numbers as numbers and knows a stored password as filled', () => {
    const list = [field('port', { type: 'integer' }), field('key', { type: 'password', isSet: true }), field('x', { visibleWhen: [{ field: 'port', op: 'eq', value: 25 }, { field: 'key', op: 'notEmpty' }] })];
    expect(names(visibleFields(list, { port: '25', key: '' }))).toContain('x');
  });

  it('ends with a circle or an unknown field and hides nothing', () => {
    const circle = [field('a', { value: 'x', visibleWhen: [{ field: 'b', op: 'notEmpty' }] }), field('b', { value: 'x', visibleWhen: [{ field: 'a', op: 'notEmpty' }] }), field('c', { visibleWhen: [{ field: 'gone', op: 'notEmpty' }] })];
    expect(names(visibleFields(circle, initialValues(circle)))).toEqual(['a', 'b', 'c']);
  });
});

describe('groups', () => {
  it('puts fields without a known group first', () => {
    expect(fieldSections(fields, groups).map((section) => [section.group?.name ?? null, names(section.fields)])).toEqual([[null, ['logo', 'recommended']], ['mail', ['mailer', 'smtpHost']]]);
    expect(fieldSections(fields).map((section) => section.fields.length)).toEqual([4]);
  });
});

describe('records and files', () => {
  it('sends changed lists, also if only the order changed', () => {
    const values = initialValues(fields);
    expect(values.recommended).not.toBe(fields[1]!.value);
    values.recommended = ['SW10182', 'SW10178'];
    values.logo = null;
    expect(changedValues(fields, values)).toEqual({ recommended: ['SW10182', 'SW10178'], logo: null });
  });

  it('does not send an empty choice that was null before', () => {
    const list = [field('a', { type: 'entity', multiple: true })];
    expect(changedValues(list, initialValues(list))).toEqual({});
  });
});
