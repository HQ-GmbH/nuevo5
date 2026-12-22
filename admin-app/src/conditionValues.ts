// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Comparisons of conditions, used by the editors of customer streams and of article conditions.

export const COMPARE_OPERATORS = ['=', '!=', '<', '<=', '>', '>='] as const;
export const ATTRIBUTE_OPERATORS = ['=', '!=', '<', '<=', '>', '>=', 'IN', 'NOT IN', 'BETWEEN', 'STARTS_WITH', 'ENDS_WITH', 'CONTAINS'] as const;

/** Names of the operators for the keys of texts. */
export const OPERATOR_KEYS: Readonly<Record<string, string>> = {
  '=': 'eq', '!=': 'ne', '<': 'lt', '<=': 'lte', '>': 'gt', '>=': 'gte', IN: 'in', 'NOT IN': 'notIn', BETWEEN: 'between', STARTS_WITH: 'startsWith', ENDS_WITH: 'endsWith', CONTAINS: 'contains',
};

/** Value of a comparison when its operator changes: a range for BETWEEN, a list for IN, else a single value. */
export function valueForOperator(operator: string, value: unknown): unknown {
  const single = Array.isArray(value) ? (value[0] ?? '') : typeof value === 'object' && value !== null ? ((value as { min?: unknown }).min ?? '') : value;
  if (operator === 'BETWEEN') {
    return typeof value === 'object' && value !== null && !Array.isArray(value) ? value : { min: single === '' ? null : single, max: null };
  }
  if (operator === 'IN' || operator === 'NOT IN') {
    return Array.isArray(value) ? value : single === '' || single === null ? [] : [single];
  }
  return single;
}

/** Number fields give '' when empty; the API wants null there. */
export function numberOrNull(value: unknown): number | null {
  if (value === '' || value === null || value === undefined) {
    return null;
  }
  const number = Number(value);
  return Number.isFinite(number) ? number : null;
}
