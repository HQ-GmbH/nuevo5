// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Mass editing of the article overview (C3c12): filter of the list as conditions, changes, runs in steps.
import { FLAG_FILTERS, type ArticleFilterState } from './articles';
import { formatDate, formatDateTime } from '../../format';
import { allOf, parseNumber, type ApiCondition, type ApiGroup, type FilterFieldDescription } from '../../filterBuilder';

/** Answer of GET /v1/articles/filter-fields. */
export interface FilterFieldsResponse {
  fields: FilterFieldDescription[];
  maxConditions: number;
  maxDepth: number;
  maxValues: number;
  canCreate: boolean;
  canEdit: boolean;
  canDelete: boolean;
}

/** Filter template (GET /v1/articles/filter-templates). */
export interface FilterTemplate {
  id: number;
  name: string;
  conditions: ApiGroup;
  public: boolean;
  own: boolean;
  createdAt: string | null;
  changedAt: string | null;
  canEdit: boolean;
  canDelete: boolean;
}

/** Field that can be changed (GET /v1/articles/mass-edit/fields). */
export interface MassEditField {
  name: string;
  scope: 'article' | 'variant' | 'price' | 'attribute';
  type: string;
  operators: string[];
  label?: string;
  maxLength?: number;
  options?: Array<{ value: string; label: string }>;
}

export interface MassEditFieldsResponse {
  fields: MassEditField[];
  customerGroups: Array<{ key: string; name: string; taxInput: boolean }>;
  requiredCustomerGroups: string[];
  maxOperations: number;
  maxRows: number;
  maxSelection: number;
  maxStep: number;
  canRun: boolean;
  canRestore: boolean;
  canDelete: boolean;
}

/** Rows a mass editing works on: chosen variants or a filter. */
export type MassEditSource = { variantIds: number[] } | { conditions: ApiGroup; mainVariantsOnly: boolean };

export interface MassEditOperation {
  field: string;
  operator: string;
  value?: boolean | number | string | number[] | null;
  customerGroup?: string;
}

export interface MassEditChange {
  field: string;
  operator?: string;
  customerGroup?: string;
  before: unknown;
  after: unknown;
  rows?: number;
}

export interface MassEditPreview {
  variants: number;
  articles: number;
  tooMany: boolean;
  sample: Array<{ variantId: number; articleId: number; number: string; name: string; additionalText: string | null; changes: MassEditChange[]; errors: Array<{ field: string; code: string }> }>;
}

export interface MassEditRun {
  id: number;
  status: 'open' | 'done' | 'restoring' | 'restored';
  createdAt: string | null;
  finishedAt: string | null;
  userName: string;
  source: Record<string, unknown>;
  operations: MassEditOperation[];
  total: number;
  counts: { open: number; done: number; failed: number; restored: number; unchanged: number; restoreFailed: number };
  warnings: number;
  canContinue: boolean;
  canRestore: boolean;
  processed?: number;
  /** The background worker continues the run */
  background: boolean;
  /** Why the background worker stopped the run */
  backgroundError: string | null;
  failedItems?: Array<{ variantId: number; number: string | null; name: string | null; restore: boolean; errors: Array<{ field: string; code: string }> }>;
  warningItems?: Array<{ variantId: number; number: string | null; name: string | null; warnings: Array<{ customerGroupKey: string; from: number; code: string }> }>;
}

/** Change while it is edited. */
export interface OperationDraft {
  id: number;
  field: string;
  operator: string;
  /** Text of the input; true/false for yes/no; ids for categories; id for the manufacturer */
  value: string | boolean | number | number[] | null;
  customerGroup: string | null;
}

/** Operators without value. */
export const NO_VALUE = ['clear'];

let nextId = 1;

export function newDraft(field: MassEditField, customerGroup: string | null): OperationDraft {
  return {
    id: nextId++,
    field: field.name,
    operator: field.operators[0] ?? 'set',
    value: field.type === 'boolean' ? true : field.type === 'ids' ? [] : field.type === 'id' ? null : '',
    customerGroup: field.scope === 'price' ? customerGroup : null,
  };
}

/** Value of a change for the server, or undefined while it is incomplete. */
export function draftValue(draft: OperationDraft, field: MassEditField): MassEditOperation['value'] | undefined {
  if (NO_VALUE.includes(draft.operator)) {
    return null;
  }
  const value = draft.value;
  switch (field.type) {
    case 'boolean':
      return typeof value === 'boolean' ? value : undefined;
    case 'id':
      return typeof value === 'number' && value > 0 ? value : undefined;
    case 'ids':
      return Array.isArray(value) && value.length > 0 ? value : undefined;
    case 'integer': {
      const text = typeof value === 'string' ? value.trim() : '';
      return /^-?\d{1,10}$/.test(text) ? Number.parseInt(text, 10) : undefined;
    }
    case 'number':
    case 'float': {
      const number = typeof value === 'string' ? parseNumber(value) : null;
      return number ?? undefined;
    }
    case 'date':
      return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : undefined;
    case 'datetime':
      // input type=datetime-local: "2026-12-19T10:30" to the format of the free text fields
      return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value) ? `${value.replace('T', ' ')}:00` : undefined;
    default:
      return typeof value === 'string' && value.trim() !== '' ? value : undefined;
  }
}

/** Changes for the server; null while one is incomplete. */
export function operationsToApi(drafts: OperationDraft[], fields: MassEditField[]): MassEditOperation[] | null {
  const result: MassEditOperation[] = [];
  for (const draft of drafts) {
    const field = fields.find((candidate) => candidate.name === draft.field);
    if (field === undefined) {
      return null;
    }
    const value = draftValue(draft, field);
    if (value === undefined) {
      return null;
    }
    const operation: MassEditOperation = { field: draft.field, operator: draft.operator, value };
    if (field.scope === 'price') {
      if (draft.customerGroup === null) {
        return null;
      }
      operation.customerGroup = draft.customerGroup;
    }
    result.push(operation);
  }
  return result.length > 0 ? result : null;
}

/**
 * Filter panel and search of the article list as conditions of the filter builder, so that "all hits" of the list
 * can be edited. "Show variants" off becomes mainVariantsOnly.
 */
export function listConditions(state: ArticleFilterState, search: string): { conditions: ApiGroup | null; mainVariantsOnly: boolean } {
  const conditions: ApiCondition[] = [];
  const option = (field: string, value: number | null): void => {
    if (value !== null && Number.isInteger(value) && value > 0) {
      conditions.push({ field, operator: 'in', value: [value] });
    }
  };
  option('supplier', state.supplierId);
  option('tax', state.taxId);
  option('category', state.categoryId);
  const groups = state.priceGroups.filter((key) => key !== '' && !key.includes(','));
  if (groups.length > 0) {
    conditions.push({ field: 'priceGroup', operator: 'in', value: groups.slice(0, 100) });
  }
  for (const key of FLAG_FILTERS) {
    const value = state.flags[key];
    if (value === true || value === false) {
      conditions.push({ field: key, operator: 'eq', value });
    }
  }
  const stock = (state.inStockMax ?? '').trim();
  if (/^-?\d{1,9}$/.test(stock)) {
    conditions.push({ field: 'inStock', operator: 'lte', value: Number.parseInt(stock, 10) });
  }
  for (const key of ['ean', 'supplierNumber'] as const) {
    const value = (state[key] ?? '').trim();
    if (value !== '') {
      conditions.push({ field: key, operator: 'contains', value: value.slice(0, 255) });
    }
  }
  if (/^\d{4}-\d{2}-\d{2}$/.test(state.addedFrom)) {
    conditions.push({ field: 'added', operator: 'gte', value: state.addedFrom });
  }
  if (/^\d{4}-\d{2}-\d{2}$/.test(state.addedTo)) {
    conditions.push({ field: 'added', operator: 'lte', value: state.addedTo });
  }

  // Search of the list: number, name or manufacturer contain the text
  const text = search.trim().slice(0, 100);
  const searchGroup: ApiGroup | null = text === ''
    ? null
    : { match: 'any', conditions: ['number', 'name', 'supplierName'].map((field) => ({ field, operator: 'contains', value: text })) };

  return {
    conditions: allOf(conditions.length > 0 ? { match: 'all', conditions } : null, searchGroup),
    mainVariantsOnly: !state.showVariants,
  };
}

/** Entries of the mass edit menu by privileges (canMassEdit, canManageRuns of the filter options; the Admin API checks again). */
export function massEditMenu(options: { canMassEdit?: boolean; canManageRuns?: boolean }): { menu: boolean; edit: boolean; runs: boolean } {
  const edit = options.canMassEdit === true;
  const runs = edit || options.canManageRuns === true;

  return { menu: runs, edit, runs };
}

/** Share of the run that is done, 0 to 100. */
export function runProgress(run: Pick<MassEditRun, 'status' | 'total' | 'counts'>): number {
  if (run.total <= 0) {
    return 100;
  }
  const worked = run.status === 'restoring' || run.status === 'restored'
    ? run.total - run.counts.done
    : run.total - run.counts.open;
  return Math.max(0, Math.min(100, Math.round((worked / run.total) * 100)));
}

/** Value of a change for display. */
export function formatValue(value: unknown, locale: string, yes: string, no: string, type?: MassEditField['type']): string {
  if (value === null || value === undefined || value === '') {
    return '–';
  }
  if (typeof value === 'boolean') {
    return value ? yes : no;
  }
  if (typeof value === 'number') {
    return Number.isInteger(value) ? String(value) : new Intl.NumberFormat(locale, { maximumFractionDigits: 4 }).format(value);
  }
  if (Array.isArray(value)) {
    return value.map(String).join(', ');
  }
  if (type === 'date') {
    return formatDate(String(value), locale);
  }
  return type === 'datetime' ? formatDateTime(String(value), locale) : String(value);
}
