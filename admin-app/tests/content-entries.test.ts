// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Entries of the content types: columns, filters and fields from the description of a type.
import { describe, expect, it } from 'vitest';
import type { ContentEntry, ContentEntryField, ContentEntryForm } from '../src/api/types/content-entries';
import { entryColumns, entryErrors, entryFields, entryFilters, entryGroups, type EntryTexts, hiddenColumns, tableProblem, titleColumn } from '../src/features/content-entries/contentEntries';
import { entryRight } from '../src/features/content-entries/rights';
import { changedValues, initialValues } from '../src/forms';

const texts: EntryTexts = { id: 'Nummer', createdAt: 'Angelegt', updatedAt: 'Geändert', moreFields: 'Weitere', noChoice: 'Keine', goneOption: (value) => `${value} (weg)` };

function field(name: string, type: ContentEntryField['type'], part: Partial<ContentEntryField> = {}): ContentEntryField {
  return { name, label: name.toUpperCase(), type, help: null, required: false, scope: 'record', default: null, value: null, inherited: false, readOnly: false, group: 'group0', listed: true, ...part };
}

const form: ContentEntryForm = {
  name: 'faq', label: 'FAQ', recordType: 'content-type-faq', showInFrontend: true, titleField: 'question', menuId: 300, translatable: true,
  groups: [{ name: 'group0', label: '' }, { name: 'group1', label: 'Anzeige' }, { name: 'group2', label: ' ' }],
  fields: [
    field('day', 'date'), field('question', 'text', { required: true, listed: false }), field('amount', 'integer', { listed: false }), field('top', 'boolean', { group: 'group1' }),
    field('topic', 'select', { options: [{ value: 'pay', label: 'Zahlung' }] }), field('products', 'entity', { multiple: true, group: 'group2', entity: { type: 'variant', key: 'number' } }),
  ],
  classicFields: [{ name: 'special', label: 'SPECIAL', type: 'n5-kind', known: false, required: false, listed: false }],
};
const entry: ContentEntry = {
  id: 5, label: 'Wie?', values: { day: '2026-12-24', question: 'Wie?', amount: 0, top: true, topic: 'ship', products: ['SW1'] }, classicFilled: ['special'], addresses: [], createdAt: null, updatedAt: null, changed: 'h',
};

describe('list of entries', () => {
  it('starts with the name and shows what the type lists', () => {
    const columns = entryColumns(form, texts).map((column) => column.key);
    expect(columns).toEqual(['field.question', 'field.day', 'field.amount', 'field.top', 'field.topic', 'field.products', 'field.special', 'createdAt', 'updatedAt', 'id']);
    // the column with the link is never hidden
    expect(hiddenColumns(form)).toEqual(['field.amount', 'field.special', 'createdAt', 'id']);
    expect(entryColumns(form, texts).filter((column) => column.format !== undefined).map((column) => [column.key, column.format])).toEqual([['field.day', 'date'], ['field.top', 'boolean'], ['createdAt', 'datetime'], ['updatedAt', 'datetime']]);
  });

  it('links the number if the type names no field', () => {
    const unnamed = { ...form, titleField: null };
    expect(titleColumn(unnamed)).toBe('id');
    expect(entryColumns(unnamed, texts)[0]?.key).toBe('id');
    expect(hiddenColumns(unnamed)).not.toContain('id');
  });

  it('filters by few listed fields', () => {
    expect(entryFilters(form).map((filter) => filter.key)).toEqual(['field.top', 'field.topic', 'field.day']);
    expect(entryFilters({ ...form, fields: Array.from({ length: 9 }, (_, index) => field(`f${index}`, 'boolean')) })).toHaveLength(4);
  });
});

describe('form of an entry', () => {
  it('has headings only where they help', () => {
    expect(entryGroups(form, texts)).toMatchObject([{ name: 'group1', label: 'Anzeige' }, { name: 'group2', label: 'Weitere' }]);
  });

  it('changes nothing by opening it, also with a choice that is gone', () => {
    const fields = entryFields(form, entry, false, texts);
    expect(fields.find((item) => item.name === 'topic')?.options).toEqual([{ value: '', label: 'Keine' }, { value: 'pay', label: 'Zahlung' }, { value: 'ship', label: 'ship (weg)' }]);
    const values = initialValues(fields);
    expect(changedValues(fields, values)).toEqual({});
    expect(changedValues(fields, { ...values, amount: '', products: ['SW2', 'SW1'] })).toEqual({ amount: null, products: ['SW2', 'SW1'] });
  });

  it('can empty an optional choice, but not a required one', () => {
    const fields = entryFields(form, entry, false, texts);
    expect(changedValues(fields, { ...initialValues(fields), topic: '' })).toEqual({ topic: '' });
    // nothing chosen yet: the empty choice is shown, and nothing is sent
    const empty = entryFields(form, { ...entry, values: { ...entry.values, topic: null } }, false, texts);
    expect(initialValues(empty).topic).toBe('');
    expect(changedValues(empty, initialValues(empty))).toEqual({});
    const required = { ...form, fields: [field('topic', 'select', { required: true, options: [{ value: 'pay', label: 'Zahlung' }] })] };
    expect(entryFields(required, null, false, texts)[0]).toMatchObject({ value: null, options: [{ value: 'pay', label: 'Zahlung' }] });
  });

  it('sends only what was entered for a new entry', () => {
    const fields = entryFields(form, null, false, texts);
    const values = initialValues(fields);
    expect(changedValues(fields, values)).toEqual({});
    expect(changedValues(fields, { ...values, question: 'Wo?', amount: '0', top: true })).toEqual({ question: 'Wo?', amount: 0, top: true });
  });

  it('locks every field without the right to change it', () => {
    expect(entryFields(form, entry, true, texts).every((item) => item.readOnly)).toBe(true);
  });

  it('assigns the errors to the fields and explains a wrong table', () => {
    expect(entryErrors([{ field: 'values.question', code: 'required' }, { field: 'other', code: 'x' }])).toEqual({ question: 'required' });
    expect(tableProblem({ type: '', title: '', status: 409, code: 'table_differs' })).toBe('contentEntries.problem.table_differs');
    expect(tableProblem({ type: '', title: '', status: 409, code: 'in_use' })).toBeNull();
    expect(entryRight('myFaq')).toBe('custommyfaq');
  });
});
