// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Conditions that select articles (docs/backend/product-streams.md): what components/ProductConditionEditor.vue offers and
// how values change with the choices. Without Vue, so that it can be tested alone.
import type { FieldError } from './api/client';
import type { ProductAttributeOption, ProductCondition, ProductConditionType } from './api/types/product-streams';
import { ATTRIBUTE_OPERATORS } from './conditionValues';

/** Groups of the menu "add condition". */
export const CONDITION_GROUPS: ReadonlyArray<{ key: string; types: readonly string[] }> = [
  { key: 'assortment', types: ['manufacturer', 'category', 'property', 'productAttribute', 'searchTerm'] },
  { key: 'price', types: ['price', 'hasPseudoPrice'] },
  { key: 'availability', types: ['immediateDelivery', 'closeout'] },
  { key: 'dates', types: ['isNew', 'createDate', 'releaseDate'] },
  { key: 'popularity', types: ['sales', 'voteAverage'] },
  { key: 'sizes', types: ['weight', 'height', 'width', 'length'] },
];

/** Types that can still be added, by group; types this file does not know come last without a group. */
export function addableTypes(types: readonly ProductConditionType[], conditions: readonly ProductCondition[]): Array<{ key: string | null; types: string[] }> {
  const used = new Set(conditions.map((condition) => condition.type));
  const free = types.filter((item) => item.repeatedBy !== null || !used.has(item.type)).map((item) => item.type);
  const grouped = new Set(CONDITION_GROUPS.flatMap((group) => group.types));

  return [
    ...CONDITION_GROUPS.map((group) => ({ key: group.key as string | null, types: group.types.filter((type) => free.includes(type)) })),
    { key: null, types: free.filter((type) => !grouped.has(type)) },
  ].filter((group) => group.types.length > 0);
}

/** A new condition, with values where an obvious one exists. */
export function newCondition(description: ProductConditionType): ProductCondition {
  const start: Record<string, unknown> = { ids: [], days: 30, count: 1, average: 4, text: '', direction: 'past', field: '', attributeOperator: '=', attributeValue: '' };

  return { type: description.type, ...Object.fromEntries(Object.entries(description.parameters).map(([name, kind]) => [name, start[kind] ?? null])) };
}

/** The two bounds of a range, e.g. ["minPrice", "maxPrice"]; null for other types. */
export function rangeOf(description: ProductConditionType): [string, string] | null {
  const names = Object.entries(description.parameters).filter(([, kind]) => kind === 'amount' || kind === 'size').map(([name]) => name);

  return names.length === 2 ? [names[0] ?? '', names[1] ?? ''] : null;
}

const OPERATORS: Readonly<Record<ProductAttributeOption['input'], readonly string[]>> = {
  text: ['=', '!=', 'CONTAINS', 'STARTS_WITH', 'ENDS_WITH', 'IN', 'NOT IN'],
  number: ['=', '!=', '>=', '<=', '>', '<', 'BETWEEN', 'IN', 'NOT IN'],
  date: ['=', '!=', '>=', '<=', '>', '<', 'BETWEEN'],
  datetime: ['>=', '<=', '>', '<', 'BETWEEN'],
  boolean: ['=', '!='],
  select: ['=', '!=', 'IN', 'NOT IN'],
  entity: ['=', '!='],
};

/** Comparisons that make sense for a field; the stored one is always offered. Unknown fields offer all. */
export function operatorsFor(field: ProductAttributeOption | undefined, current: string): string[] {
  const operators = field === undefined ? ATTRIBUTE_OPERATORS : field.multiple ? ['CONTAINS'] : OPERATORS[field.input];

  return operators.includes(current as never) || !ATTRIBUTE_OPERATORS.includes(current as never) ? [...operators] : [...operators, current];
}

/** Another field: comparison and value start again, because they depend on the kind of the field. */
export function changeAttribute(condition: ProductCondition, field: ProductAttributeOption): ProductCondition {
  return { ...condition, field: field.name, operator: operatorsFor(field, '')[0] ?? '=', value: field.input === 'boolean' ? 1 : '' };
}

/** Record of an entity field: lists are stored as "|17|21|", so one record is looked for as "|17|". */
export function entityOf(field: ProductAttributeOption, value: unknown): number | string | null {
  const text = field.multiple ? (/^\|([^|]+)\|$/.exec(String(value ?? ''))?.[1] ?? '') : String(value ?? '');
  if (text === '') {
    return null;
  }

  return field.entity?.key === 'id' && /^\d+$/.test(text) ? Number(text) : text;
}

export function entityValue(field: ProductAttributeOption, record: number | string | null): string {
  return record === null ? '' : field.multiple ? `|${record}|` : String(record);
}

/** Numbers of a list the user types, also with a decimal comma. */
export function numbersOf(values: readonly string[]): number[] {
  return values.map((value) => Number(value.replace(',', '.'))).filter(Number.isFinite);
}

/** Date and time of the browser input ("2026-01-05T08:30", some browsers with seconds) for the API. */
export function apiDateTime(text: string): string {
  return text === '' ? '' : `${text.replace('T', ' ')}:00`.slice(0, 19);
}

/** Errors of the condition at $index by parameter, from fields such as "conditions.2.minPrice". */
export function conditionErrors(errors: readonly FieldError[], index: number, field = 'conditions'): Record<string, string> {
  const prefix = `${field}.${index}.`;

  // "conditions.2.valueIds.0" belongs to "valueIds"
  return Object.fromEntries(errors.filter((error) => error.field.startsWith(prefix)).map((error) => [error.field.slice(prefix.length).split('.')[0] ?? '', error.code]));
}

/** Short name of a condition the API does not know: "Acme\\VipCondition|3" => "VipCondition". */
export function unsupportedName(key: string): string {
  return (key.split('|')[0] ?? key).split('\\').pop() || key;
}
