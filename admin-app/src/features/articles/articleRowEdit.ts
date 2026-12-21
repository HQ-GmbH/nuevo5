// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Row editing of the article list (C3c13), in place of the row editor of the Ext JS article overview
// ("editSingleArticle"): which cells can be edited, the values of the inputs, the changed values for
// PUT /v1/articles/rows/{id} and free text fields as columns.
import type { FieldError } from '../../api/client';
import type { ArticleAttributeColumn, ArticleListItem } from '../../api/types/articles';

export type RowFieldType = 'text' | 'number' | 'integer' | 'boolean' | 'date' | 'datetime' | 'select';

/** An editable cell: key of the list column and of the value in the request. */
export interface RowField {
  key: string;
  type: RowFieldType;
  required?: boolean;
  maxLength?: number;
  /** Lowest value of numbers, e.g. 0 for the minimum stock */
  min?: number;
  /** Price: must be more than 0 */
  positive?: boolean;
  options?: Array<{ value: string; label: string }>;
  /** Label of a free text field */
  label?: string;
}

/** Fields of the list that can be edited in a row, as on the article page (PUT /v1/articles/rows/{id}). */
export const ROW_FIELDS = {
  number: { key: 'number', type: 'text', required: true, maxLength: 255 },
  name: { key: 'name', type: 'text', required: true, maxLength: 100 },
  active: { key: 'active', type: 'boolean' },
  variantActive: { key: 'variantActive', type: 'boolean' },
  price: { key: 'price', type: 'number', required: true, positive: true },
  pseudoPrice: { key: 'pseudoPrice', type: 'number', min: 0 },
  inStock: { key: 'inStock', type: 'integer', required: true },
  stockMin: { key: 'stockMin', type: 'integer', required: true, min: 0 },
  ean: { key: 'ean', type: 'text', maxLength: 255 },
  supplierNumber: { key: 'supplierNumber', type: 'text', maxLength: 255 },
  lastStock: { key: 'lastStock', type: 'boolean' },
  highlight: { key: 'highlight', type: 'boolean' },
  releaseDate: { key: 'releaseDate', type: 'date' },
} as const satisfies Record<string, RowField>;

/** Editable cell of a list column, or undefined. */
export function rowField(key: string): RowField | undefined {
  return (ROW_FIELDS as Readonly<Record<string, RowField>>)[key];
}

/** Types of free text fields that can be edited in a cell; long text and HTML stay with the article page. */
const ATTRIBUTE_TYPES: Readonly<Record<string, RowFieldType>> = {
  text: 'text',
  select: 'select',
  integer: 'integer',
  float: 'number',
  boolean: 'boolean',
  date: 'date',
  datetime: 'datetime',
};

/** Editable cell of a free text field column, or null. */
export function attributeField(column: ArticleAttributeColumn): RowField | null {
  const type = ATTRIBUTE_TYPES[column.type];
  if (!column.editable || type === undefined) {
    return null;
  }
  return { key: column.name, type, label: column.label, ...(column.maxLength ? { maxLength: column.maxLength } : {}), ...(column.options ? { options: column.options } : {}) };
}

/** Values of the inputs: text for text and number inputs, true/false for yes/no. */
export type RowDraft = Record<string, string | boolean>;

/** Value of a column of a row: list field or free text field ("attr.<column>"). */
export function rowValue(row: ArticleListItem, key: string): unknown {
  if (key.startsWith('attr.')) {
    return row.attributes?.[key.slice(5)] ?? null;
  }
  return (row as unknown as Record<string, unknown>)[key] ?? null;
}

/** Number for an input in the language of the page ("12,5" in German), without grouping. */
export function numberText(value: number | null, locale: string): string {
  if (value === null || !Number.isFinite(value)) {
    return '';
  }
  return new Intl.NumberFormat(locale, { useGrouping: false, maximumFractionDigits: 6 }).format(value);
}

/** Values of the inputs when a row is opened for editing. */
export function draftFrom(row: ArticleListItem, fields: RowField[], locale: string): RowDraft {
  const draft: RowDraft = {};
  for (const field of fields) {
    const value = rowValue(row, field.key);
    if (field.type === 'boolean') {
      draft[field.key] = value === true;
    } else if (field.type === 'number' || field.type === 'integer') {
      draft[field.key] = typeof value === 'number' ? numberText(value, locale) : '';
    } else if (field.type === 'datetime') {
      // "YYYY-MM-DD HH:MM:SS" → value of <input type="datetime-local">
      draft[field.key] = typeof value === 'string' ? value.slice(0, 16).replace(' ', 'T') : '';
    } else {
      draft[field.key] = typeof value === 'string' || typeof value === 'number' ? String(value) : '';
    }
  }
  return draft;
}

/** Number typed with comma or point; null for an empty input, NaN for anything else. */
export function parseNumber(text: string): number | null {
  const value = text.trim().replace(/\s/g, '');
  if (value === '') {
    return null;
  }
  if (!/^-?\d+(?:[.,]\d+)?$/.test(value)) {
    return Number.NaN;
  }
  return Number.parseFloat(value.replace(',', '.'));
}

/** Value of one input for the request, or an error code (as the codes of the Admin API). */
function parse(field: RowField, input: string | boolean): { value: string | number | boolean | null } | { error: string } {
  if (field.type === 'boolean') {
    return { value: input === true };
  }
  const text = typeof input === 'string' ? input : '';
  if (field.type === 'number' || field.type === 'integer') {
    const value = parseNumber(text);
    if (value === null) {
      return field.required ? { error: 'required' } : { value: null };
    }
    if (Number.isNaN(value) || (field.type === 'integer' && !Number.isInteger(value))) {
      return { error: 'type' };
    }
    if ((field.positive && value <= 0) || (field.min !== undefined && value < field.min)) {
      return { error: 'min' };
    }
    return { value };
  }
  if (field.type === 'date') {
    if (text === '') {
      return { value: null };
    }
    return /^\d{4}-\d{2}-\d{2}$/.test(text) ? { value: text } : { error: 'type' };
  }
  if (field.type === 'datetime') {
    if (text === '') {
      return { value: null };
    }
    const match = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})(:\d{2})?$/.exec(text);
    return match ? { value: `${match[1]} ${match[2]}${match[3] ?? ':00'}` } : { error: 'type' };
  }
  if (field.type === 'select') {
    return { value: text === '' ? null : text };
  }
  const value = field.key === 'name' ? text.trim() : text;
  if (value.trim() === '') {
    return field.required ? { error: 'required' } : { value: null };
  }
  if (field.maxLength !== undefined && value.length > field.maxLength) {
    return { error: 'length' };
  }
  return { value };
}

/** Same value as the row had (numbers with the precision the list shows). */
function same(before: unknown, after: string | number | boolean | null, field: RowField): boolean {
  if (field.type === 'boolean') {
    return (before === true) === after;
  }
  if (field.type === 'datetime' && typeof before === 'string' && typeof after === 'string') {
    return before.slice(0, 16) === after.slice(0, 16);
  }
  if (typeof before === 'number' && typeof after === 'number') {
    return Math.abs(before - after) < 1e-9;
  }
  return (before ?? null) === after || (before === '' && after === null);
}

/** Changed values of a row for PUT /v1/articles/rows/{id}, and errors found before sending. */
export function rowChanges(row: ArticleListItem, draft: RowDraft, fields: RowField[]): { values: Record<string, string | number | boolean | null>; errors: FieldError[] } {
  const values: Record<string, string | number | boolean | null> = {};
  const errors: FieldError[] = [];
  for (const field of fields) {
    const input = draft[field.key];
    if (input === undefined) {
      continue;
    }
    const result = parse(field, input);
    if ('error' in result) {
      errors.push({ field: field.key, code: result.error });
      continue;
    }
    if (!same(rowValue(row, field.key), result.value, field)) {
      values[field.key] = result.value;
    }
  }
  return { values, errors };
}

/** Error code of a cell from the errors of the server or of rowChanges. */
export function cellError(errors: FieldError[], key: string): string | null {
  return errors.find((error) => error.field === key)?.code ?? null;
}

/** Fields of the article (not of the variant): after saving one row, the other rows of the same article show them too. */
export const ARTICLE_KEYS = ['name', 'active', 'highlight', 'supplier', 'tax', 'changed'] as const;

/** The other rows of the same article after saving one row: article fields and the time of change of the saved row. */
export function withArticleFields(item: ArticleListItem, saved: ArticleListItem): ArticleListItem {
  if (item.id === saved.id) {
    return { ...saved, ...(item.attributes !== undefined || saved.attributes !== undefined ? { attributes: saved.attributes } : {}) };
  }
  if (item.articleId !== saved.articleId) {
    return item;
  }
  const next = { ...item };
  for (const key of ARTICLE_KEYS) {
    (next as unknown as Record<string, unknown>)[key] = saved[key];
  }
  return next;
}

/** Key in the browser storage for the chosen free text field columns. */
export const ATTRIBUTE_COLUMNS_STORAGE_KEY = 'nuevo5.articles.attributeColumns';

/** Chosen free text field columns from the browser storage, at most 30; unknown names are dropped once the fields are known. */
export function parseAttributeColumns(value: string | null, known?: ReadonlyArray<{ name: string }>): string[] {
  if (value === null) {
    return [];
  }
  try {
    const parsed: unknown = JSON.parse(value);
    if (!Array.isArray(parsed)) {
      return [];
    }
    const names = parsed.filter((name): name is string => typeof name === 'string' && /^attr\.[A-Za-z0-9_]{1,64}$/.test(name));
    return [...new Set(names)].filter((name) => known === undefined || known.some((column) => column.name === name)).slice(0, 30);
  } catch {
    return [];
  }
}

/** Text of a free text field value in a cell; long text is shortened, HTML is shown as text (never as markup). */
export function attributeText(value: unknown, column: Pick<ArticleAttributeColumn, 'type' | 'options'>, yes: string, no: string, locale: string): string {
  if (value === null || value === undefined || value === '') {
    return '';
  }
  if (column.type === 'boolean') {
    return value === true ? yes : no;
  }
  if (typeof value === 'number') {
    return numberText(value, locale);
  }
  const text = String(value);
  if (column.type === 'select') {
    return column.options?.find((option) => option.value === text)?.label ?? text;
  }
  return text.length > 80 ? `${text.slice(0, 79)}…` : text;
}
