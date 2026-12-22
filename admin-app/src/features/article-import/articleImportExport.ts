// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Import and export of articles (CSV, XLSX; docs/ROADMAP.md, "Import und Export von Artikeln"): types of the Admin
// API and the logic of the pages without Vue (assignment of columns, progress, texts of fields).

export type FieldGroup = 'key' | 'article' | 'variant' | 'price' | 'legal' | 'attribute';

/** Field of a file (GET /v1/articles/import-export/fields); the column name of an export is the field name. */
export interface ImportExportField {
  name: string;
  group: FieldGroup;
  type: string;
  /** An empty cell can empty the field (option emptyCells "clear") */
  clear: boolean;
  /** Only read when an article is created (tax rate) */
  createOnly: boolean;
  /** Free text fields, legal information and prices (name of the customer group) */
  label?: string;
  customerGroup?: string;
  help?: string;
}

export interface ImportOptions {
  delimiter: string;
  encoding: string;
  decimal: string;
  emptyCells: 'keep' | 'clear';
  create: boolean;
  update: boolean;
  backup: boolean;
}

export interface ExportOptions {
  format: 'csv' | 'xlsx';
  delimiter: string;
  encoding: string;
  decimal: string;
}

export interface ImportExportFieldsResponse {
  fields: ImportExportField[];
  customerGroups: Array<{ key: string; name: string; taxInput: boolean }>;
  requiredCustomerGroups: string[];
  taxRates: number[];
  limits: { maxFileSize: number; maxImportRows: number; maxExportRows: number; maxSelection: number };
  formats: string[];
  delimiters: string[];
  encodings: string[];
  importOptions: ImportOptions;
  exportOptions: ExportOptions;
  canImport: boolean;
  canExport: boolean;
}

/** Answer of the upload: columns, first rows and the proposed assignment (field => column). */
export interface ImportFile {
  fileId: string;
  name: string;
  format: 'csv' | 'xlsx';
  options: { delimiter: string; encoding: string };
  headers: string[];
  sample: Array<Array<string | null>>;
  mapping: Record<string, string>;
}

export interface ImportTemplate {
  id: number;
  name: string;
  mapping: Record<string, string>;
  options: Partial<ImportOptions>;
  userName: string;
  changedAt: string | null;
}

export type ImportPlan = 'new' | 'change' | 'unchanged' | 'error' | 'skip';

export interface ImportRun {
  id: number;
  status: 'checking' | 'checked' | 'open' | 'done' | 'restoring' | 'restored';
  createdAt: string | null;
  finishedAt: string | null;
  userName: string;
  file: string;
  format: string;
  mapping: Record<string, string>;
  options: Partial<ImportOptions>;
  total: number;
  plans: Record<ImportPlan | 'pending', number>;
  counts: Record<'open' | 'changed' | 'created' | 'unchanged' | 'skipped' | 'failed' | 'restored' | 'restoreFailed', number>;
  warnings: number;
  canCheck: boolean;
  canRun: boolean;
  canRestore: boolean;
  processed?: number;
  /** The background worker continues the run */
  background: boolean;
  /** Why the background worker stopped the run */
  backgroundError: string | null;
}

export interface ImportRowChange {
  field: string;
  customerGroup?: string;
  before: unknown;
  after: unknown;
}

export interface ImportRow {
  line: number;
  number: string | null;
  name: string | null;
  variantId: number | null;
  articleId: number | null;
  plan: ImportPlan | null;
  state: string;
  changes: ImportRowChange[];
  errors: Array<{ field: string; code: string }>;
  warnings: Array<{ field?: string; code: string; customerGroupKey?: string; from?: number }>;
}

export interface ExportRun {
  id: number;
  status: 'open' | 'done';
  createdAt: string | null;
  finishedAt: string | null;
  userName: string;
  fields: string[];
  options: ExportOptions;
  total: number;
  done: number;
  fileReady: boolean;
  processed?: number;
  /** The background worker continues the run */
  background: boolean;
  /** Why the background worker stopped the run */
  backgroundError: string | null;
}

/** Fixed fields with a label and a help text in the language files (i18n/articleImportExport.ts, "fields"). */
export const FIXED_FIELDS = [
  'number', 'mainNumber', 'configurator', 'name', 'active', 'highlight', 'supplier', 'tax', 'description',
  'descriptionLong', 'keywords', 'metaTitle', 'categories', 'propertyGroup', 'properties', 'images', 'additionalText',
  'variantActive', 'inStock', 'stockMin', 'lastStock', 'shippingFree', 'shippingTime', 'releaseDate', 'weight', 'width',
  'height', 'length', 'purchasePrice', 'unit', 'purchaseUnit', 'referenceUnit', 'ean', 'supplierNumber', 'packUnit',
  'minPurchase', 'purchaseSteps', 'maxPurchase',
] as const;

export const LEGAL_FIELDS = ['identifier', 'warnings', 'guaranteeYears', 'perishableNotice'] as const;

/** Further column names of other programs for a field, in addition to its name and labels. */
const COLUMN_ALIASES: Record<string, string[]> = {
  additionalText: ['Zusatztext', 'Variantentext'],
  unit: ['Einheit', 'Mengeneinheit', 'Unit of measure'],
  purchaseUnit: ['Inhaltsmenge', 'Füllmenge'],
  referenceUnit: ['Grundmenge', 'Bezugsmenge', 'Base unit'],
};

/** Order of the groups in choices. */
export const GROUP_ORDER: FieldGroup[] = ['key', 'article', 'variant', 'price', 'legal', 'attribute'];

type Translate = (key: string, values?: Record<string, unknown>) => string;

/**
 * Label of a field: fixed fields from the language files, prices with their customer group, free text fields with
 * their label from the free text field administration.
 */
export function fieldLabel(field: Pick<ImportExportField, 'name' | 'group' | 'label' | 'customerGroup'>, t: Translate): string {
  if ((FIXED_FIELDS as readonly string[]).includes(field.name)) {
    return t(`importExport.fields.${field.name}.label`);
  }
  if (field.group === 'price') {
    const group = field.label ?? field.customerGroup ?? '';
    return t(field.name.startsWith('pseudoPrice.') ? 'importExport.fields.pseudoPrice.label' : 'importExport.fields.price.label', { group });
  }
  if (field.group === 'legal') {
    const name = field.name.slice('legal.'.length);
    return (LEGAL_FIELDS as readonly string[]).includes(name) ? t(`importExport.fields.legal.${name}.label`) : (field.label ?? field.name);
  }
  return field.label ?? field.name;
}

/** Help text of a field for the info icon. */
export function fieldHelp(field: Pick<ImportExportField, 'name' | 'group' | 'type' | 'help' | 'createOnly'>, t: Translate): string {
  if ((FIXED_FIELDS as readonly string[]).includes(field.name)) {
    return t(`importExport.fields.${field.name}.help`);
  }
  if (field.group === 'price') {
    return t(field.name.startsWith('pseudoPrice.') ? 'importExport.fields.pseudoPrice.help' : 'importExport.fields.price.help');
  }
  if (field.group === 'legal') {
    const name = field.name.slice('legal.'.length);
    return (LEGAL_FIELDS as readonly string[]).includes(name) ? t(`importExport.fields.legal.${name}.help`) : '';
  }
  const typeHelp = t(`importExport.types.${field.type}`);
  return field.help !== undefined && field.help !== '' ? `${field.help} ${typeHelp}` : typeHelp;
}

function normalize(text: string): string {
  return text.trim().toLowerCase().replace(/[\s_\-.:()]+/g, '');
}

/** Field by text; the first field with a text keeps it. */
function fieldsByText(fields: ImportExportField[], textsOf: (field: ImportExportField) => string[]): Map<string, string> {
  const byText = new Map<string, string>();
  for (const field of fields) {
    for (const text of textsOf(field)) {
      const key = normalize(text);
      if (key !== '' && !byText.has(key)) {
        byText.set(key, field.name);
      }
    }
  }
  return byText;
}

/**
 * Proposed assignment of the columns of a file: a column named like a field (its name, as in an export, or its
 * label in German or English) is assigned to it. Fields left over are then assigned to columns named like a fixed
 * label without its note in brackets ("Breite" for "Breite (cm)") or by a common other name. Labels of customer
 * groups and free text fields are never shortened: "Händler (netto)" and "Händler (brutto)" are different groups.
 * Every field and every column at most once.
 *
 * @returns column => field name; unassigned columns are missing
 */
export function proposeMapping(headers: string[], fields: ImportExportField[], labels: (field: ImportExportField) => string[]): Record<string, string> {
  const exact = fieldsByText(fields, (field) => [field.name, ...labels(field)]);
  const similar = fieldsByText(
    fields.filter((field) => (FIXED_FIELDS as readonly string[]).includes(field.name)),
    (field) => [...labels(field).map((label) => label.replace(/\s*\([^()]*\)\s*$/, '')), ...(COLUMN_ALIASES[field.name] ?? [])],
  );
  const used = new Set<string>();
  const result: Record<string, string> = {};
  // All columns by exact text first, so that "Einheit" does not take the field of a later column "Maßeinheit"
  for (const byText of [exact, similar]) {
    for (const header of headers) {
      const key = normalize(header);
      // A text that belongs to a field is not a common name of another one
      const field = byText === similar && exact.has(key) ? undefined : byText.get(key);
      if (field !== undefined && !used.has(field) && !Object.hasOwn(result, header)) {
        used.add(field);
        result[header] = field;
      }
    }
  }
  return result;
}

/** Assignment for the server: field => column, without unassigned columns. */
export function mappingToApi(columns: Record<string, string | null | undefined>): Record<string, string> {
  const mapping: Record<string, string> = {};
  for (const [header, field] of Object.entries(columns)) {
    if (typeof field === 'string' && field !== '' && mapping[field] === undefined) {
      mapping[field] = header;
    }
  }
  return mapping;
}

/** Assignment of a template or the server (field => column) as column => field, for the columns of the file. */
export function mappingFromApi(mapping: Record<string, string>, headers: string[]): Record<string, string> {
  const columns: Record<string, string> = {};
  for (const [field, header] of Object.entries(mapping)) {
    if (headers.includes(header) && columns[header] === undefined) {
      columns[header] = field;
    }
  }
  return columns;
}

/** Fields assigned to more than one column. */
export function duplicateFields(columns: Record<string, string | null | undefined>): string[] {
  const counts = new Map<string, number>();
  for (const field of Object.values(columns)) {
    if (typeof field === 'string' && field !== '') {
      counts.set(field, (counts.get(field) ?? 0) + 1);
    }
  }
  return [...counts.entries()].filter(([, count]) => count > 1).map(([field]) => field);
}

/** Share of the test run, the import or the restoring that is done, 0 to 100. */
export function importProgress(run: Pick<ImportRun, 'status' | 'total' | 'plans' | 'counts'>): number {
  if (run.total <= 0) {
    return 100;
  }
  let worked: number;
  if (run.status === 'checking') {
    worked = run.total - run.plans.pending;
  } else if (run.status === 'restoring' || run.status === 'restored') {
    worked = run.total - run.counts.changed;
  } else {
    worked = run.total - run.counts.open;
  }
  return Math.max(0, Math.min(100, Math.round((worked / run.total) * 100)));
}

export function exportProgress(run: Pick<ExportRun, 'total' | 'done'>): number {
  return run.total <= 0 ? 100 : Math.max(0, Math.min(100, Math.round((run.done / run.total) * 100)));
}

/** File size in MB for texts, e.g. "20 MB". */
export function megabytes(bytes: number): string {
  return `${Math.round(bytes / (1024 * 1024))} MB`;
}

/** Whether the test run has found rows that the import would save. */
export function hasWork(run: Pick<ImportRun, 'plans'>): boolean {
  return run.plans.new + run.plans.change > 0;
}

/** Display of a separator in choices. */
export function delimiterTitle(delimiter: string, t: Translate): string {
  switch (delimiter) {
    case ';':
      return t('importExport.delimiters.semicolon');
    case ',':
      return t('importExport.delimiters.comma');
    case '\t':
      return t('importExport.delimiters.tab');
    case '|':
      return t('importExport.delimiters.pipe');
    default:
      return delimiter;
  }
}
