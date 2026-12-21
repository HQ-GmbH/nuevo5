// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Generic forms (docs/BACKEND-ARCHITEKTUR.md, C2): edit state of fields described by the Admin API.
import type { FieldError } from './api/client';
import type { AttributeField, ConfigField, FieldCondition, FieldGroup, FieldValue } from './api/types/common';

/** Value shown in the form: passwords start empty, because stored passwords never leave the server. */
export function initialValue(field: ConfigField): FieldValue {
  if (field.type === 'password') {
    return '';
  }
  if ((field.type === 'select' || field.type === 'media' || field.type === 'entity') && field.multiple) {
    return Array.isArray(field.value) ? [...field.value] : [];
  }

  return field.value;
}

/** Initial edit state for all fields. */
export function initialValues(fields: readonly ConfigField[]): Record<string, FieldValue> {
  return Object.fromEntries(fields.map((field) => [field.name, initialValue(field)]));
}

/** Value a condition compares: as it would be sent; a stored password counts as filled although it is not known. */
function conditionValue(field: ConfigField, values: Readonly<Record<string, FieldValue>>): FieldValue {
  const value = normalize(field, values[field.name] ?? null);

  return field.type === 'password' && (value === '' || value === null) && field.isSet ? true : value;
}

/**
 * Whether a condition is met. Compared by type: 1 and true differ, "smtp" and "SMTP" too. The server decides with the
 * same rules (docs/backend/admin-app-components.md, "Abhängige Felder").
 */
export function conditionMet(condition: FieldCondition, value: FieldValue): boolean {
  switch (condition.op) {
    case 'eq':
      return sameValue(value, condition.value ?? null);
    case 'ne':
      return !sameValue(value, condition.value ?? null);
    case 'in':
      return Array.isArray(condition.value) && !Array.isArray(value) && value !== null && condition.value.includes(value);
    case 'notEmpty':
      return value !== null && value !== '' && !(Array.isArray(value) && value.length === 0);
  }
}

/**
 * Fields the form shows. A field is hidden if one of its conditions is not met or if a field it depends on is hidden.
 * A condition on an unknown field or a circle is a mistake in the description: the field stays visible then, so nothing
 * disappears without a trace.
 */
export function visibleFields(fields: readonly ConfigField[], values: Readonly<Record<string, FieldValue>>): ConfigField[] {
  const byName = new Map(fields.map((field) => [field.name, field]));
  const known = new Map<string, boolean>();
  const isVisible = (field: ConfigField, open: ReadonlySet<string>): boolean => {
    const result = known.get(field.name);
    if (result !== undefined || open.has(field.name)) {
      return result ?? true;
    }
    const inner = new Set([...open, field.name]);
    const visible = (field.visibleWhen ?? []).every((condition) => {
      const source = byName.get(condition.field);
      return source === undefined || (isVisible(source, inner) && conditionMet(condition, conditionValue(source, values)));
    });
    if (open.size === 0) {
      known.set(field.name, visible);
    }
    return visible;
  };

  return fields.filter((field) => isVisible(field, new Set()));
}

/** Whether the field must be filled, always or because of the other values. */
export function isRequired(field: ConfigField, fields: readonly ConfigField[], values: Readonly<Record<string, FieldValue>>): boolean {
  if (field.required) {
    return true;
  }
  const conditions = field.requiredWhen ?? [];

  return conditions.length > 0 && conditions.every((condition) => {
    const source = fields.find((item) => item.name === condition.field);
    return source !== undefined && conditionMet(condition, conditionValue(source, values));
  });
}

export interface FieldSection {
  /** null: fields without a group */
  group: FieldGroup | null;
  fields: ConfigField[];
}

/** Fields without a group first, then the groups in their order; groups without fields are left out. */
export function fieldSections(fields: readonly ConfigField[], groups: readonly FieldGroup[] = []): FieldSection[] {
  const names = new Set(groups.map((group) => group.name));
  const sections: FieldSection[] = [
    { group: null, fields: fields.filter((field) => field.group === undefined || !names.has(field.group)) },
    ...groups.map((group) => ({ group, fields: fields.filter((field) => field.group === group.name) })),
  ];

  return sections.filter((section) => section.fields.length > 0);
}

/** Free text fields as fields of the form, with the values of the record. */
export function attributeFields(fields: readonly AttributeField[], values: Readonly<Record<string, FieldValue>>): ConfigField[] {
  return fields.map((field) => ({ ...field, value: values[field.name] ?? (field.type === 'boolean' ? false : null), inherited: false }));
}

/**
 * Values to send: only fields the user changed. A password is only sent when something was typed;
 * fields marked for reset are sent as null (back to the inherited value or the default). Hidden fields are never sent,
 * so their stored value stays.
 */
export function changedValues(
  fields: readonly ConfigField[],
  edited: Readonly<Record<string, FieldValue>>,
  reset: ReadonlySet<string> = new Set(),
): Record<string, FieldValue> {
  const changes: Record<string, FieldValue> = {};
  for (const field of visibleFields(fields, edited)) {
    if (field.readOnly) {
      continue;
    }
    if (reset.has(field.name)) {
      changes[field.name] = null;
      continue;
    }
    const value = normalize(field, edited[field.name] ?? null);
    if (field.type === 'password') {
      if (typeof value === 'string' && value !== '') {
        changes[field.name] = value;
      }
      continue;
    }
    if (!sameValue(value, field.value) && !(isEmptyList(value) && isEmptyList(field.value))) {
      changes[field.name] = value;
    }
  }

  return changes;
}

/** Field errors of a 422 answer, by field name. */
export function errorsByField(errors: readonly FieldError[] | undefined): Record<string, string> {
  return Object.fromEntries((errors ?? []).map((error) => [error.field, error.code]));
}

/** Numbers come from text inputs; empty input means "no value". */
function normalize(field: ConfigField, value: FieldValue): FieldValue {
  if ((field.type === 'integer' || field.type === 'float' || field.type === 'interval') && typeof value === 'string') {
    if (value.trim() === '') {
      return null;
    }
    const number = Number(value);

    return Number.isFinite(number) ? number : value;
  }
  if ((field.type === 'date' || field.type === 'datetime' || field.type === 'time') && value === '') {
    return null;
  }

  return value;
}

/** No entry chosen: a field with multiple may be stored as null or as an empty list. */
function isEmptyList(value: FieldValue): boolean {
  return value === null || (Array.isArray(value) && value.length === 0);
}

function sameValue(a: FieldValue, b: FieldValue): boolean {
  if (Array.isArray(a) || Array.isArray(b)) {
    return Array.isArray(a) && Array.isArray(b) && a.length === b.length && a.every((item, index) => item === b[index]);
  }

  return a === b;
}

/** Value of a datetime field ('YYYY-MM-DD hh:mm:ss') for an input of type datetime-local. */
export function toDateTimeInput(value: FieldValue): string {
  if (typeof value !== 'string' || value === '') {
    return '';
  }
  const match = /^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})(:\d{2})?$/.exec(value);
  return match ? `${match[1]}T${match[2]}${match[3] ?? ''}` : '';
}

/** Input of type datetime-local ('YYYY-MM-DDThh:mm' or with seconds) as value of a datetime field; '' is no value. */
export function fromDateTimeInput(input: string): string | null {
  const match = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})(:\d{2})?$/.exec(input);
  if (!match) {
    return input === '' ? null : input;
  }
  return `${match[1]} ${match[2]}${match[3] ?? ':00'}`;
}

/** Input of type time ('hh:mm' or 'hh:mm:ss') as value of a time field ('hh:mm:ss'); '' is no value. */
export function fromTimeInput(input: string): string | null {
  const match = /^(\d{2}:\d{2})(:\d{2})?$/.exec(input);
  if (!match) {
    return input === '' ? null : input;
  }
  return `${match[1]}${match[2] ?? ':00'}`;
}

/** Choices of an interval field, as in the Ext JS backend (seconds). */
export const INTERVAL_PRESETS = [0, 120, 300, 600, 900, 1800, 3600, 7200, 14400, 28800, 43200, 86400, 172800, 604800] as const;

/** Largest whole unit of an interval for its label, e.g. 7200 seconds = 2 hours. */
export function intervalParts(seconds: number): { count: number; unit: 'seconds' | 'minutes' | 'hours' | 'days' | 'weeks' } {
  const units = [
    ['weeks', 604800],
    ['days', 86400],
    ['hours', 3600],
    ['minutes', 60],
  ] as const;
  for (const [unit, size] of units) {
    if (seconds > 0 && seconds % size === 0) {
      return { count: seconds / size, unit };
    }
  }
  return { count: seconds, unit: 'seconds' };
}
