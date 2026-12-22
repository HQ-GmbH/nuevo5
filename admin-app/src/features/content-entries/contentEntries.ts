// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Entries of the content types: columns, filters and form fields from the description of the type, without Vue.
import type { Problem } from '../../api/client';
import type { ConfigField, FieldGroup, FieldValue } from '../../api/types/common';
import type { ContentEntry, ContentEntryField, ContentEntryForm } from '../../api/types/content-entries';
import type { CellFormat, ListFilter } from '../../lists';

export interface EntryColumn {
  key: string;
  title: string;
  align?: 'end';
  format?: CellFormat;
}

/** Texts the page adds to those of the type */
export interface EntryTexts {
  id: string;
  createdAt: string;
  updatedAt: string;
  /** Group without a name after the first one */
  moreFields: string;
  /** Choice that empties an optional field */
  noChoice: string;
  /** Stored choice the type does not offer any more, with its value */
  goneOption: (value: string) => string;
}

const columnKey = (field: string): string => `field.${field}`;

/** Column with the link to the entry: the field with its name, otherwise the number. */
export function titleColumn(form: ContentEntryForm): string {
  return form.titleField !== null ? columnKey(form.titleField) : 'id';
}

/** All fields can be shown as a column; the one with the link stands first, then the order of the form. */
export function entryColumns(form: ContentEntryForm, texts: EntryTexts): EntryColumn[] {
  const title = titleColumn(form);
  const columns: EntryColumn[] = [
    ...form.fields.map((field): EntryColumn => ({
      key: columnKey(field.name),
      title: field.label,
      ...(field.type === 'boolean' ? { format: 'boolean' as const } : field.type === 'date' ? { format: 'date' as const } : {}),
      ...(field.type === 'integer' ? { align: 'end' as const } : {}),
    })),
    ...form.classicFields.map((field): EntryColumn => ({ key: columnKey(field.name), title: field.label })),
    { key: 'createdAt', title: texts.createdAt, format: 'datetime' },
    { key: 'updatedAt', title: texts.updatedAt, format: 'datetime' },
    { key: 'id', title: texts.id },
  ];

  return [...columns.filter((column) => column.key === title), ...columns.filter((column) => column.key !== title)];
}

/** Columns only shown when the user asks for them: the list starts as chosen in the administration. */
export function hiddenColumns(form: ContentEntryForm): string[] {
  const title = titleColumn(form);

  return [
    ...[...form.fields, ...form.classicFields].filter((field) => !field.listed).map((field) => columnKey(field.name)),
    'createdAt',
    'id',
  ].filter((key) => key !== title);
}

/** A long filter bar helps nobody: only fields of the list with few values, then dates, at most four. */
export function entryFilters(form: ContentEntryForm): ListFilter[] {
  return form.fields
    .filter((field) => field.listed && (field.type === 'boolean' || field.type === 'date' || (field.type === 'select' && (field.options ?? []).length > 0)))
    // a period takes a whole line
    .sort((a, b) => Number(a.type === 'date') - Number(b.type === 'date'))
    .slice(0, 4)
    .map((field) => ({ key: columnKey(field.name), title: field.label }));
}

/** Groups with a heading. A single group without a name needs none, its fields stand above the others. */
export function entryGroups(form: ContentEntryForm, texts: EntryTexts): FieldGroup[] {
  return form.groups.flatMap((group, index) => {
    const label = group.label.trim();

    return label !== '' ? [heading(group.name, label)] : index > 0 ? [heading(group.name, texts.moreFields)] : [];
  });
}

function heading(name: string, label: string): FieldGroup {
  return { name, label, help: null, collapsed: false };
}

/** Fields of the form with the stored values; without an entry they are empty. */
export function entryFields(form: ContentEntryForm, entry: ContentEntry | null, readonly: boolean, texts: EntryTexts): ConfigField[] {
  return form.fields.map((field): ConfigField => {
    const { group, ...input } = field;
    const value = entry?.values[field.name] ?? emptyValue(field);

    return {
      ...input,
      value,
      readOnly: readonly || field.readOnly,
      ...(group !== null ? { group } : {}),
      ...(field.type === 'select' ? { options: withStored(field, value, texts) } : {}),
    };
  });
}

function emptyValue(field: ContentEntryField): FieldValue {
  return field.type === 'boolean' ? false : field.multiple ? [] : field.type === 'select' && !field.required ? '' : null;
}

/** A stored value stays visible after its choice was removed from the type; an optional field can be emptied. */
function withStored(field: ContentEntryField, value: FieldValue, texts: EntryTexts): NonNullable<ConfigField['options']> {
  const options = [...(field.required ? [] : [{ value: '', label: texts.noChoice }]), ...(field.options ?? [])];

  return typeof value === 'string' && value !== '' && !options.some((option) => option.value === value)
    ? [...options, { value, label: texts.goneOption(value) }]
    : options;
}

/** Errors of the API ("values.<field>") by the name of the field. */
export function entryErrors(errors: ReadonlyArray<{ field: string; code: string }>): Record<string, string> {
  return Object.fromEntries(errors.filter((error) => error.field.startsWith('values.')).map((error) => [error.field.slice('values.'.length), error.code]));
}

/** Key of the text if the table of the type does not fit its definition; null: another problem. */
export function tableProblem(problem: Problem): string | null {
  return problem.code === 'table_missing' || problem.code === 'table_differs' ? `contentEntries.problem.${problem.code}` : null;
}
