// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Values of an element: raw value as stored <=> value of the form. A value nobody changed is never converted back, so
// opening and saving changes no character. tests/fixtures/shared/emotion-values.json lists the formats for both sides.
import type { ConfigField, FieldValue } from '../../api/types/common';
import { isRequired, visibleFields } from '../../forms';
import type { ElementField, ElementValue, JsonRow } from './types';

export type ValueForm = Pick<ElementField, 'type' | 'multiple' | 'options'> & { entity?: { key: 'id' | 'number' } };

/** Field of an element type (GET /v1/emotions/components), as far as values need it. */
export interface ValueField {
  name: string;
  /** "json" for lists, else empty or "string" */
  valueType: string | null;
  /** Description for the form; null: cannot be shown */
  form: ValueForm | null;
}

/** Not readable: shown as text, kept as it is, editable only after "replace value". */
export type ReadValue = { readable: true; value: ElementValue } | { readable: false; raw: unknown };

const NUMBER = /^-?(\d+(\.\d*)?|\.\d+)$/;
const DATE = /^(\d{4}-\d{2}-\d{2})(?:[T ]([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?)?$/;
const TIME = /^(?:\d{4}-\d{2}-\d{2}[T ])?((?:[01]\d|2[0-3]):[0-5]\d)(:[0-5]\d)?$/;

function isRow(value: unknown): value is JsonRow {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isJson({ valueType, form }: ValueField): boolean {
  return form?.type === 'json' || valueType?.toLowerCase() === 'json';
}

/** $invalid: the server could not decode the JSON and sent the stored text. */
export function readValue(field: ValueField, raw: unknown, invalid = false): ReadValue {
  const unreadable: ReadValue = { readable: false, raw };
  if (field.form === null || invalid) {
    return unreadable;
  }
  if (isJson(field)) {
    const list = raw ?? [];
    return Array.isArray(list) && list.every(isRow) ? { readable: true, value: list } : unreadable;
  }
  if (raw !== null && !['string', 'number', 'boolean'].includes(typeof raw)) {
    return unreadable;
  }
  const value = readText(field.form, raw === null ? '' : raw === true ? '1' : raw === false ? '' : String(raw));

  return value === undefined ? unreadable : { readable: true, value };
}

/** Same rules as EmotionFieldMapper::read() of the server; undefined: not readable. */
function readText(form: ValueForm, raw: string): FieldValue | undefined {
  const text = raw.trim();
  switch (form.type) {
    case 'boolean':
      // The shop takes every other text as "on", even "false"
      return raw === '1' || raw === 'true' ? true : raw === '' || raw === '0' ? false : undefined;
    case 'select':
      return form.options?.some((option) => option.value === raw) ? raw : raw === '' ? null : undefined;
    case 'integer':
    case 'float':
    case 'interval':
      return text === '' ? null : NUMBER.test(text) ? Number(text) : undefined;
    case 'date': {
      const day = DATE.exec(text)?.[1];
      return text === '' ? null : day !== undefined && isDay(day) ? day : undefined;
    }
    case 'time': {
      const match = TIME.exec(text);
      return text === '' ? null : match ? `${match[1]}${match[2] ?? ':00'}` : undefined;
    }
    case 'entity':
    case 'media':
      return readRecords(form, text);
    default:
      return raw;
  }
}

/** Whether the day exists; JavaScript turns February 30th into a day of March. */
function isDay(text: string): boolean {
  const date = new Date(`${text}T00:00:00Z`);

  return !Number.isNaN(date.getTime()) && date.toISOString().startsWith(text);
}

/** IDs as numbers, order numbers and paths as text; each one once. */
function readRecords(form: ValueForm, text: string): FieldValue | undefined {
  if (form.type === 'media' && text === '0') {
    // Preset of the database for the preview image of videos
    return form.multiple ? [] : null;
  }
  const parts = (form.multiple ? text.split('|') : [text]).map((part) => part.trim()).filter((part) => part !== '');
  const isId = form.type === 'entity' && form.entity?.key === 'id';
  // Some elements of plugins store the ID of a medium, which is no path
  if (parts.some((part) => (/^\d+$/.test(part) ? form.type === 'media' : isId))) {
    return undefined;
  }
  const values = [...new Set<string | number>(isId ? parts.map(Number).filter((id) => id > 0) : parts)];

  return form.multiple ? values : values[0] ?? null;
}

/** Decimal number with a point: String() writes very small and very large ones as "1e-7". */
function writeNumber(value: number): string {
  const text = String(value);

  return text.includes('e') ? value.toLocaleString('en-US', { useGrouping: false, maximumFractionDigits: 20 }) : text;
}

/** Raw value to send for a changed value of the form. */
export function writeValue(field: ValueField, value: ElementValue): unknown {
  if (isJson(field)) {
    return Array.isArray(value) ? value : [];
  }
  if (Array.isArray(value)) {
    return value.length === 0 ? '' : `|${value.join('|')}|`;
  }
  if (typeof value === 'boolean') {
    return value ? '1' : '';
  }
  if (field.form?.type === 'time' && typeof value === 'string') {
    // Seconds only if there are any, so an old value does not lose them
    return value.replace(/^(\d{2}:\d{2}):00$/, '$1');
  }

  if (typeof value === 'number') {
    return writeNumber(value);
  }

  return value === null ? '' : String(value);
}

/** Rules for the text of a field with a format, the same as in EmotionFieldMapper::hasFormat(). */
const FORMATS: Readonly<Record<string, RegExp>> = {
  url: /^(?:https?:\/\/|\/)/i,
  'youtube-id': /^[A-Za-z0-9_-]+$/,
  'css-color': /^(?:#[0-9a-f]{3,8}|[a-z]+|(?:rgb|hsl)a?\([0-9a-z.,%/\s+-]*\))$/i,
};

/** Whether a text fits the format of its field; an empty one and an unknown format always do. */
export function hasFormat(format: string | undefined, text: unknown): boolean {
  return format === undefined || !Object.hasOwn(FORMATS, format) || typeof text !== 'string' || text === '' || FORMATS[format]!.test(text.trim());
}

/** Same content; the order of the keys counts, because it is stored. */
export function sameValue(a: unknown, b: unknown): boolean {
  return a === b || JSON.stringify(a) === JSON.stringify(b);
}

/** Raw value after editing: the stored one if the form still shows the same, so its spelling stays. */
export function editedValue(field: ValueField, raw: unknown, value: ElementValue): unknown {
  const before = readValue(field, raw);

  return before.readable && sameValue(before.value, value) ? raw : writeValue(field, value);
}

/** Raw values that differ from the saved ones, by field ID; new elements ($saved = null) send all. */
export function changedRaw(saved: Readonly<Record<number, unknown>> | null, current: Readonly<Record<number, unknown>>): Array<{ fieldId: number; value: unknown }> {
  return Object.entries(current)
    .map(([fieldId, value]) => ({ fieldId: Number(fieldId), value }))
    .filter(({ fieldId, value }) => saved === null || !(fieldId in saved) || !sameValue(saved[fieldId], value));
}

/**
 * Names of the visible required fields without a value. An empty list counts as missing, "off" and 0 do not. For a value
 * that cannot be read pass its raw text: it is there, so it is not missing.
 */
export function missingValues(elementFields: readonly ElementField[], values: Readonly<Record<string, ElementValue>>): string[] {
  // Conditions compare values and do not look at what lists of rows add to the description
  const fields = elementFields as readonly ConfigField[];
  // For the conditions only the simple values count: no field depends on a list of rows
  const simple = Object.fromEntries(Object.entries(values).filter((entry): entry is [string, FieldValue] => !(Array.isArray(entry[1]) && entry[1].some(isRow))));

  return visibleFields(fields, simple)
    .filter((field) => isRequired(field, fields, simple))
    .filter(({ name }) => {
      const value = values[name] ?? null;
      return value === null || (typeof value === 'string' && value.trim() === '') || (Array.isArray(value) && value.length === 0);
    })
    .map((field) => field.name);
}
