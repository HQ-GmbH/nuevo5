// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Filter builder (C3c12): conditions from a fixed list of fields of the server, joined with "all" or "any" and
// nested in groups. Generic: the article overview uses it first; the rule engine (docs/ROADMAP.md) may use it later.

/** Field as the server describes it (e.g. GET /v1/articles/filter-fields). */
export interface FilterFieldDescription {
  name: string;
  type: 'boolean' | 'integer' | 'number' | 'text' | 'date' | 'option';
  group: string;
  operators: string[];
  /** Label of free text fields (other fields are labelled by the client) */
  label?: string;
  optionType?: 'id' | 'key';
  options?: Array<{ value: string | number; label: string }>;
  /** Where the client finds the choices, e.g. "suppliers", "categories" */
  optionSource?: string;
  parameter?: { name: string; options: Array<{ value: string; label: string }> };
}

/** Condition while it is edited: values as the inputs hold them. */
export interface BuilderCondition {
  kind: 'condition';
  id: number;
  field: string;
  operator: string;
  /** Text of the input; for booleans true/false; for options the chosen values */
  value: string | boolean | Array<string | number> | null;
  parameter: string | null;
}

export interface BuilderGroup {
  kind: 'group';
  id: number;
  match: 'all' | 'any';
  conditions: Array<BuilderCondition | BuilderGroup>;
}

/** Stored and sent form (the server checks it again). */
export interface ApiCondition {
  field: string;
  operator: string;
  value?: boolean | number | string | Array<string | number> | null;
  parameter?: string;
}

export interface ApiGroup {
  match: 'all' | 'any';
  conditions: Array<ApiCondition | ApiGroup>;
}

/** Operators without value. */
export const VALUE_LESS = ['empty', 'notEmpty'];

let nextId = 1;

export function emptyGroup(match: 'all' | 'any' = 'all'): BuilderGroup {
  return { kind: 'group', id: nextId++, match, conditions: [] };
}

/** New condition on a field with its first operator and an empty value. */
export function newCondition(field: FilterFieldDescription): BuilderCondition {
  return {
    kind: 'condition',
    id: nextId++,
    field: field.name,
    operator: field.operators[0] ?? 'eq',
    value: field.type === 'boolean' ? true : field.type === 'option' ? [] : '',
    parameter: field.parameter?.options[0]?.value ?? null,
  };
}

/** The condition with another field: operator and value are kept only if they still fit. */
export function changeField(condition: BuilderCondition, field: FilterFieldDescription, previous: FilterFieldDescription | undefined): BuilderCondition {
  const fresh = newCondition(field);
  const sameType = previous !== undefined && previous.type === field.type && previous.optionSource === field.optionSource && previous.optionType === field.optionType;
  return {
    ...fresh,
    id: condition.id,
    operator: field.operators.includes(condition.operator) ? condition.operator : fresh.operator,
    value: sameType && field.type !== 'option' ? condition.value : fresh.value,
  };
}

/** Number of conditions in the tree (groups not counted), as the server limits it. */
export function countConditions(group: BuilderGroup | ApiGroup): number {
  return group.conditions.reduce((count, item) => count + ('conditions' in item ? countConditions(item) : 1), 0);
}

/** Number written with a comma or a point ("1,5", "1.5"); null if it is none. */
export function parseNumber(text: string): number | null {
  const value = text.trim().replace(',', '.');
  if (!/^-?\d+(\.\d+)?$/.test(value)) {
    return null;
  }
  const number = Number(value);
  return Number.isFinite(number) ? number : null;
}

/**
 * Value for the server, or undefined if the condition is incomplete (incomplete conditions are left out, so that a
 * half-filled row does not filter everything away).
 */
export function apiValue(condition: BuilderCondition, field: FilterFieldDescription): ApiCondition['value'] | undefined {
  if (VALUE_LESS.includes(condition.operator)) {
    return null;
  }
  const value = condition.value;
  switch (field.type) {
    case 'boolean':
      return typeof value === 'boolean' ? value : undefined;
    case 'option':
      return Array.isArray(value) && value.length > 0 ? value.slice(0, 100) : undefined;
    case 'integer': {
      const text = typeof value === 'string' ? value.trim() : '';
      return /^-?\d{1,12}$/.test(text) ? Number.parseInt(text, 10) : undefined;
    }
    case 'number': {
      const number = typeof value === 'string' ? parseNumber(value) : null;
      return number ?? undefined;
    }
    case 'date':
      return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : undefined;
    default: {
      const text = typeof value === 'string' ? value.trim() : '';
      return text !== '' ? text.slice(0, 255) : undefined;
    }
  }
}

/** Tree for the server without incomplete conditions and empty groups; null if nothing is left. */
export function toApi(group: BuilderGroup, fields: FilterFieldDescription[]): ApiGroup | null {
  const byName = new Map(fields.map((field) => [field.name, field]));
  const conditions: ApiGroup['conditions'] = [];
  for (const item of group.conditions) {
    if (item.kind === 'group') {
      const sub = toApi(item, fields);
      if (sub !== null) {
        conditions.push(sub);
      }
      continue;
    }
    const field = byName.get(item.field);
    if (field === undefined || !field.operators.includes(item.operator)) {
      continue;
    }
    const value = apiValue(item, field);
    if (value === undefined) {
      continue;
    }
    const condition: ApiCondition = { field: item.field, operator: item.operator };
    if (!VALUE_LESS.includes(item.operator)) {
      condition.value = value;
    }
    if (field.parameter !== undefined) {
      if (item.parameter === null) {
        continue;
      }
      condition.parameter = item.parameter;
    }
    conditions.push(condition);
  }
  return conditions.length > 0 ? { match: group.match, conditions } : null;
}

/** Stored tree (e.g. of a filter template) for editing; unknown fields are dropped. */
export function fromApi(data: unknown, fields: FilterFieldDescription[]): BuilderGroup {
  const group = emptyGroup();
  if (typeof data !== 'object' || data === null) {
    return group;
  }
  const record = data as { match?: unknown; conditions?: unknown };
  group.match = record.match === 'any' ? 'any' : 'all';
  if (!Array.isArray(record.conditions)) {
    return group;
  }
  for (const item of record.conditions) {
    if (typeof item !== 'object' || item === null) {
      continue;
    }
    if ('conditions' in item) {
      group.conditions.push(fromApi(item, fields));
      continue;
    }
    const condition = item as ApiCondition;
    const field = fields.find((candidate) => candidate.name === condition.field);
    if (field === undefined || !field.operators.includes(condition.operator)) {
      continue;
    }
    const value = condition.value;
    group.conditions.push({
      kind: 'condition',
      id: nextId++,
      field: field.name,
      operator: condition.operator,
      value: field.type === 'boolean'
        ? value === true
        : field.type === 'option'
          ? (Array.isArray(value) ? value : [])
          : value === null || value === undefined ? '' : String(value),
      parameter: typeof condition.parameter === 'string' ? condition.parameter : (field.parameter?.options[0]?.value ?? null),
    });
  }
  return group;
}

/**
 * Combines trees with "all"; null parts are left out. Conditions of "all" groups are taken over directly, so that the
 * result is not deeper than necessary (the server limits the depth).
 */
export function allOf(...parts: Array<ApiGroup | null>): ApiGroup | null {
  const present = parts.filter((part): part is ApiGroup => part !== null && part.conditions.length > 0);
  if (present.length === 0) {
    return null;
  }
  if (present.length === 1) {
    return present[0] ?? null;
  }
  return { match: 'all', conditions: present.flatMap((part) => (part.match === 'all' ? part.conditions : [part])) };
}

/** Depth of a tree (a group without subgroups has depth 1). */
export function depth(group: ApiGroup | BuilderGroup): number {
  return 1 + Math.max(0, ...group.conditions.map((item) => ('conditions' in item ? depth(item) : 0)));
}
