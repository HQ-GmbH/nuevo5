// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Generic lists (docs/admin-api/README.md, "Listen"): query string of the list schema.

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
