// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Generic lists (docs/admin-api/README.md, "Listen"): query string of the list schema.

import type { FieldValue, ListColumnSchema } from './api/types/common';
import { formatDate, formatDateTime, formatMoney, formatNumber, formatPercent, nextDay } from './format';

export interface ListState {
  page: number;
  itemsPerPage: number;
  sortBy: ReadonlyArray<{ key: string; order?: 'asc' | 'desc' | boolean }>;
  search?: string;
  /** Equality filters, e.g. { active: true }; undefined or null means "no filter". */
  filters?: Readonly<Record<string, string | number | boolean | null | undefined>>;
  /** Filters with an operator, e.g. { city: { contains: 'ham' }, firstLogin: { gte: '2026-01-01' } }. */
  operatorFilters?: Readonly<Record<string, Readonly<Record<string, string | number | null | undefined>>>>;
}

/** Query string for a list endpoint, at most 3 sort columns, as the Admin API accepts. */
export function listQuery(state: ListState, maxLimit = 500): string {
  const params = new URLSearchParams();
  // Vuetify uses -1 for "all": the API returns at most maxLimit rows per page
  const limit = state.itemsPerPage <= 0 ? maxLimit : Math.min(Math.trunc(state.itemsPerPage), maxLimit);
  params.set('limit', String(Math.max(1, limit)));
  params.set('page', String(Math.max(1, Math.trunc(state.page))));
  const sort = state.sortBy.slice(0, 3).map((item) => (item.order === 'desc' ? `-${item.key}` : item.key));
  if (sort.length > 0) {
    params.set('sort', sort.join(','));
  }
  const search = state.search?.trim() ?? '';
  if (search !== '') {
    params.set('q', search.slice(0, 100));
  }
  for (const [name, value] of Object.entries(state.filters ?? {})) {
    if (value !== null && value !== undefined && value !== '') {
      params.set(`filter[${name}]`, String(value));
    }
  }
  for (const [name, conditions] of Object.entries(state.operatorFilters ?? {})) {
    for (const [operator, value] of Object.entries(conditions)) {
      const text = typeof value === 'string' ? value.trim() : value;
      if (text !== null && text !== undefined && text !== '') {
        params.set(`filter[${name}][${operator}]`, String(text));
      }
    }
  }

  return params.toString();
}

/**
 * Number of rows the table is told. It goes back to the first page if there are fewer rows than its page needs, so until
 * the first answer a page from the address counts as existing.
 */
export function tableLength(total: number, known: boolean, page: number, itemsPerPage: number): number {
  return known ? total : Math.max(total, page > 1 && itemsPerPage > 0 ? page * itemsPerPage : 0);
}

/** Runs a function per key after $ms; a new call replaces only the waiting one with the same key. */
export function delayByKey(ms: number): { run: (key: string, action: () => void) => void; clear: () => void } {
  const timers = new Map<string, ReturnType<typeof setTimeout>>();

  return {
    run: (key, action) => {
      clearTimeout(timers.get(key));
      timers.set(key, setTimeout(action, ms));
    },
    clear: () => timers.forEach((timer) => clearTimeout(timer)),
  };
}

export type ListFilterType = 'text' | 'number' | 'date-range' | 'select' | 'boolean' | 'entity';

/** Filter of the filter bar of ResourceList. */
export interface ListFilter {
  /** Column of the list schema */
  key: string;
  title: string;
  /** Without type: from the column of the list schema */
  type?: ListFilterType;
  /** Type of the records to choose from, with type "entity" */
  entity?: string;
  /** Choices, with type "select"; without them those of the list schema */
  options?: Array<{ value: string | number | boolean; label: string }>;
}

export interface DateRangeValue {
  /** First day, "YYYY-MM-DD" */
  from: string | null;
  /** Last day, included */
  to: string | null;
}

export type ListFilterValue = string | number | boolean | DateRangeValue | null;

function isRange(value: unknown): value is DateRangeValue {
  return typeof value === 'object' && value !== null;
}

export function isEmptyFilter(value: ListFilterValue | undefined): boolean {
  return value === undefined || value === null || value === '' || (isRange(value) && value.from === null && value.to === null);
}

/** Kind of input for a filter: the given one, else from the column. */
export function filterType(filter: ListFilter, column: ListColumnSchema | undefined): ListFilterType {
  if (filter.type !== undefined) {
    return filter.type;
  }
  if (filter.entity !== undefined) {
    return 'entity';
  }
  if (filter.options !== undefined || column?.options !== undefined) {
    return 'select';
  }
  switch (column?.type) {
    case 'boolean':
      return 'boolean';
    case 'date':
    case 'datetime':
      return 'date-range';
    case 'integer':
    case 'decimal':
      return 'number';
    default:
      return 'text';
  }
}

/**
 * Conditions of the API for a value of the filter bar, only with operators the column allows; null if the column cannot
 * be filtered that way. Both days of a range are included.
 */
export function filterConditions(filter: ListFilter, column: ListColumnSchema | undefined, value: ListFilterValue): Record<string, string | number> | null {
  const allowed = column?.filters ?? [];
  if (isEmptyFilter(value) || value === null) {
    return {};
  }
  if (isRange(value)) {
    const conditions: Record<string, string> = {};
    if (value.from !== null) {
      if (!allowed.includes('gte')) {
        return null;
      }
      conditions.gte = value.from;
    }
    if (value.to !== null) {
      // a column with time: "2026-01-31" alone would be midnight and leave out the last day
      if (column?.type === 'date' && allowed.includes('lte')) {
        conditions.lte = value.to;
      } else if (allowed.includes('lt')) {
        conditions.lt = nextDay(value.to);
      } else {
        return null;
      }
    }
    return conditions;
  }
  const single = typeof value === 'boolean' ? String(value) : value;
  if (filterType(filter, column) === 'text' && allowed.includes('contains')) {
    return { contains: single };
  }

  return allowed.includes('eq') ? { eq: single } : null;
}

/** Whether the list can filter the column with this kind of input at all; other filters are not offered. */
export function canFilter(filter: ListFilter, column: ListColumnSchema | undefined): boolean {
  const type = filterType(filter, column);
  const allowed = column?.filters ?? [];
  if (type === 'date-range') {
    return allowed.includes('gte') && (allowed.includes('lt') || (column?.type === 'date' && allowed.includes('lte')));
  }

  return allowed.includes('eq') || (type === 'text' && allowed.includes('contains'));
}

/** Part of a list the address can hold. */
export interface ListUrlState {
  page: number;
  itemsPerPage: number;
  sortBy: ReadonlyArray<{ key: string; order?: 'asc' | 'desc' | boolean }>;
  search: string;
  filters: Readonly<Record<string, ListFilterValue | undefined>>;
}

type Query = Readonly<Record<string, string | null | ReadonlyArray<string | null> | undefined>>;

function parameter(prefix: string, name: string): string {
  return prefix === '' ? name : `${prefix}-${name}`;
}

/** Whether a parameter of the address belongs to the list with this prefix. */
function belongsTo(prefix: string, name: string): boolean {
  return ['page', 'limit', 'sort', 'q'].some((part) => name === parameter(prefix, part)) || name.startsWith(parameter(prefix, 'f.'));
}

function sortText(sortBy: ListUrlState['sortBy']): string {
  return sortBy.slice(0, 3).map((item) => (item.order === 'desc' ? `-${item.key}` : item.key)).join(',');
}

/** "-orderTime,id" as sort columns. */
export function parseSort(value: string): Array<{ key: string; order: 'asc' | 'desc' }> {
  return value.split(',').filter((part) => /^-?[A-Za-z0-9_.]+$/.test(part)).slice(0, 3)
    .map((part) => (part.startsWith('-') ? { key: part.slice(1), order: 'desc' } : { key: part, order: 'asc' }));
}

/**
 * $query of an old link or view with the sort columns under their present names; $renamed: old to new. A sorting that is
 * the default is left out, as writeListUrl() does it.
 */
export function renameSort<Q extends Query>(query: Q, prefix: string, renamed: Readonly<Record<string, string>>, defaults: Pick<ListUrlState, 'sortBy'>): Q {
  const name = parameter(prefix, 'sort');
  const text = query[name];
  const sort = typeof text === 'string' ? parseSort(text) : [];
  if (!sort.some((item) => Object.hasOwn(renamed, item.key))) {
    return query;
  }
  const present = sort.map((item) => ({ ...item, key: Object.hasOwn(renamed, item.key) ? renamed[item.key]! : item.key }));
  // the old and the new name may both be there
  const value = sortText(present.filter((item, index) => present.findIndex((other) => other.key === item.key) === index));
  const { [name]: _old, ...rest } = query;

  return (value === sortText(defaults.sortBy) ? rest : { ...rest, [name]: value }) as Q;
}

/**
 * Query of the address with the state of the list; parameters of others stay. What equals $defaults is left out, so a
 * list as it opens has a clean address.
 */
export function writeListUrl(query: Query, prefix: string, state: ListUrlState, defaults: Pick<ListUrlState, 'itemsPerPage' | 'sortBy'>): Record<string, string | null | Array<string | null>> {
  const result: Record<string, string | null | Array<string | null>> = {};
  for (const [name, value] of Object.entries(query)) {
    if (value !== undefined && !belongsTo(prefix, name)) {
      result[name] = Array.isArray(value) ? [...value] : value as string | null;
    }
  }
  if (state.page > 1) {
    result[parameter(prefix, 'page')] = String(state.page);
  }
  if (state.itemsPerPage !== defaults.itemsPerPage) {
    result[parameter(prefix, 'limit')] = String(state.itemsPerPage);
  }
  if (sortText(state.sortBy) !== sortText(defaults.sortBy)) {
    result[parameter(prefix, 'sort')] = sortText(state.sortBy);
  }
  if (state.search.trim() !== '') {
    result[parameter(prefix, 'q')] = state.search.trim().slice(0, 100);
  }

  return { ...result, ...filtersToQuery(state.filters, prefix) };
}

/** Filters of the bar as part of an address or view. */
export function filtersToQuery(filters: ListUrlState['filters'], prefix = ''): Record<string, string> {
  return Object.fromEntries(Object.entries(filters).filter(([, value]) => !isEmptyFilter(value))
    .map(([key, value]) => [parameter(prefix, `f.${key}`), isRange(value) ? `${value.from ?? ''}..${value.to ?? ''}` : String(value)]));
}

/** Value of a filter from the address, null if it does not fit the kind of filter. */
function parseFilter(type: ListFilterType, text: string, options: ReadonlyArray<{ value: FieldValue }> | undefined): ListFilterValue {
  switch (type) {
    case 'boolean':
      return text === 'true' ? true : text === 'false' ? false : null;
    case 'date-range': {
      const match = /^(\d{4}-\d{2}-\d{2})?\.\.(\d{4}-\d{2}-\d{2})?$/.exec(text);
      return match && (match[1] ?? match[2]) !== undefined ? { from: match[1] ?? null, to: match[2] ?? null } : null;
    }
    case 'number':
    case 'entity':
      return text.trim() !== '' && Number.isFinite(Number(text)) ? Number(text) : null;
    case 'select': {
      const option = options?.find((item) => String(item.value) === text)?.value;
      return option === undefined || Array.isArray(option) ? null : option;
    }
    case 'text':
      return text.slice(0, 100);
  }
}

/** State of the list from the address; what is missing or not valid keeps the default. */
export function readListUrl(
  query: Query,
  prefix: string,
  defaults: Pick<ListUrlState, 'itemsPerPage' | 'sortBy'>,
  filters: readonly ListFilter[] = [],
  columns: readonly ListColumnSchema[] = [],
): ListUrlState {
  const text = (name: string): string | null => {
    const value = query[parameter(prefix, name)];
    return typeof value === 'string' ? value : null;
  };
  const page = Number(text('page') ?? 1);
  const limit = Number(text('limit') ?? defaults.itemsPerPage);
  const sort = text('sort');
  const values: Record<string, ListFilterValue> = {};
  for (const filter of filters) {
    const value = text(`f.${filter.key}`);
    const column = columns.find((item) => item.name === filter.key);
    if (value !== null && canFilter(filter, column)) {
      const parsed = parseFilter(filterType(filter, column), value, filter.options ?? column?.options);
      if (!isEmptyFilter(parsed)) {
        values[filter.key] = parsed;
      }
    }
  }
  // a column that cannot be sorted would be answered with 400: the whole list would fail because of an old link
  const sortBy = sort === null ? defaults.sortBy : parseSort(sort).filter((item) => columns.length === 0 || columns.some((column) => column.name === item.key && column.sortable));

  return {
    page: Number.isInteger(page) && page > 0 ? page : 1,
    itemsPerPage: Number.isInteger(limit) && limit > 0 && limit <= 500 ? limit : defaults.itemsPerPage,
    sortBy,
    search: (text('q') ?? '').slice(0, 100),
    filters: values,
  };
}

export type CellFormat = 'date' | 'datetime' | 'money' | 'number' | 'percent' | 'boolean';

/** Text of a cell. Without a format the value as it is; an empty value stays empty, so tables are easier to read. */
export function cellText(value: unknown, format: CellFormat | undefined, context: { locale: string; currency: string | null; yes: string; no: string }): string {
  if (value === null || value === undefined || value === '') {
    return '';
  }
  switch (format) {
    case 'date':
      return formatDate(String(value), context.locale);
    case 'datetime':
      return formatDateTime(String(value), context.locale);
    case 'money':
      return formatMoney(Number(value), context.currency, context.locale);
    case 'number':
      return formatNumber(Number(value), undefined, context.locale);
    case 'percent':
      return formatPercent(Number(value), context.locale);
    case 'boolean':
      return value === true || value === 1 ? context.yes : context.no;
    case undefined:
      return typeof value === 'object' ? JSON.stringify(value) : String(value);
  }
}
