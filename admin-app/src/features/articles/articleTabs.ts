// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Tabs of the article page with their own endpoints: properties (C3c7), cross-selling, links and downloads (C3c8),
// legal information (C3c9). Types of the answers and pure helpers for the components in components/article/.

import type { GpsrMissing } from '../gpsr/gpsr';

// ---- Properties (C3c7) ----

export interface PropertyOption {
  id: number;
  name: string;
  filterable: boolean;
}

/** Entry of GET /v1/articles/property-groups. */
export interface PropertyGroup {
  id: number;
  name: string;
  sortMode: number;
  options: PropertyOption[];
}

/** Answer of GET/PUT /v1/articles/{id}/properties. */
export interface ArticleProperties {
  changed: string | null;
  groupId: number | null;
  values: { id: number; optionId: number; value: string }[];
  canSave: boolean;
}

/** A value in the form: stored ("id") or new (only "value", created on saving). */
export interface PropertyValueEdit {
  id: number | null;
  value: string;
}

/** Values per property id. */
export type PropertyEdit = Record<number, PropertyValueEdit[]>;

export function propertyState(data: ArticleProperties): PropertyEdit {
  const state: PropertyEdit = {};
  for (const value of data.values) {
    (state[value.optionId] ??= []).push({ id: value.id, value: value.value });
  }
  return state;
}

/** Values of properties that do not belong to the group; they are dropped on saving, as in the Ext JS module. */
export function foreignValues(state: PropertyEdit, group: PropertyGroup | null): number {
  const options = new Set((group?.options ?? []).map((option) => option.id));
  return Object.entries(state).filter(([optionId]) => !options.has(Number(optionId))).reduce((sum, [, values]) => sum + values.length, 0);
}

/** Body of PUT /v1/articles/{id}/properties (without "changed"): only properties of the group, in its order. */
export function propertiesBody(groupId: number | null, state: PropertyEdit, group: PropertyGroup | null): { groupId: number | null; values: { optionId: number; id?: number; value?: string }[] } {
  if (groupId === null || group === null) {
    return { groupId: null, values: [] };
  }
  const values: { optionId: number; id?: number; value?: string }[] = [];
  for (const option of group.options) {
    for (const value of state[option.id] ?? []) {
      values.push(value.id !== null ? { optionId: option.id, id: value.id } : { optionId: option.id, value: value.value });
    }
  }
  return { groupId, values };
}

/** Adds a value to a property unless it is already there (same id, or same text without regard to case). */
export function addPropertyValue(values: readonly PropertyValueEdit[], value: PropertyValueEdit): PropertyValueEdit[] {
  const text = value.value.trim();
  if (text === '' || values.some((item) => (value.id !== null && item.id === value.id) || item.value.toLowerCase() === text.toLowerCase())) {
    return [...values];
  }
  return [...values, { id: value.id, value: text }];
}

// ---- Cross-selling, links, downloads (C3c8) ----

export interface ArticleReference {
  id: number;
  number: string | null;
  name: string;
  active: boolean;
}

export interface ArticleReferenceEdit extends ArticleReference {
  mutual: boolean;
}

export interface ArticleStream {
  id: number;
  name: string;
  description: string | null;
}

export interface ArticleLink {
  id: number | null;
  name: string;
  link: string;
  newWindow: boolean;
}

export interface ArticleDownload {
  id: number | null;
  name: string;
  file: string;
  url: string | null;
}

/** Answer of GET/PUT /v1/articles/{id}/cross-selling. */
export interface ArticleCrossSelling {
  changed: string | null;
  accessories: ArticleReferenceEdit[];
  similar: ArticleReferenceEdit[];
  streams: ArticleStream[];
  links: (ArticleLink & { id: number; webLink: boolean })[];
  downloads: (ArticleDownload & { id: number })[];
  canSave: boolean;
  canSearchMedia: boolean;
  canUploadMedia: boolean;
}

export interface CrossSellingEdit {
  accessories: ArticleReferenceEdit[];
  similar: ArticleReferenceEdit[];
  streams: ArticleStream[];
  links: ArticleLink[];
  downloads: ArticleDownload[];
}

export function crossSellingState(data: ArticleCrossSelling): CrossSellingEdit {
  return {
    accessories: data.accessories.map((item) => ({ ...item })),
    similar: data.similar.map((item) => ({ ...item })),
    streams: data.streams.map((item) => ({ ...item })),
    links: data.links.map(({ id, name, link, newWindow }) => ({ id, name, link, newWindow })),
    downloads: data.downloads.map(({ id, name, file, url }) => ({ id, name, file, url })),
  };
}

/** All parts of PUT /v1/articles/{id}/cross-selling as the server takes them. */
export function crossSellingParts(edit: CrossSellingEdit): Record<string, unknown> {
  return {
    accessories: edit.accessories.map(({ id, mutual }) => ({ id, mutual })),
    similar: edit.similar.map(({ id, mutual }) => ({ id, mutual })),
    streams: edit.streams.map(({ id }) => ({ id })),
    links: edit.links.map(({ id, name, link, newWindow }) => ({ ...(id !== null ? { id } : {}), name: name.trim(), link: link.trim(), newWindow })),
    downloads: edit.downloads.map(({ id, name, file }) => ({ ...(id !== null ? { id } : {}), name: name.trim(), file })),
  };
}

/** Body of PUT /v1/articles/{id}/cross-selling (without "changed"): only the parts that differ from the stored state. */
export function crossSellingBody(edit: CrossSellingEdit, stored: CrossSellingEdit): Record<string, unknown> {
  const before = crossSellingParts(stored);
  return Object.fromEntries(Object.entries(crossSellingParts(edit)).filter(([key, value]) => JSON.stringify(value) !== JSON.stringify(before[key])));
}

/**
 * Same check as the server (ArticleCrossSellingInput::isWebLink): absolute http or https URL with a host, no spaces
 * or control characters. Links with "javascript:", "data:" and the like are refused (decided 19.12.2026).
 */
export function isWebLink(link: string): boolean {
  // eslint-disable-next-line no-control-regex
  if (link === '' || /[\s\u0000-\u001f\u007f]/u.test(link)) {
    return false;
  }
  let url: URL;
  try {
    url = new URL(link);
  } catch {
    return false;
  }
  return (url.protocol === 'http:' || url.protocol === 'https:') && url.hostname !== '' && /^https?:\/\/[^/]/iu.test(link);
}

// ---- Legal information (C3c9) ----

/** perishableNotice: exception of § 11 Abs. 4 Nr. 2 PAngV for perishable goods (R7, migration 3170). */
export type LegalField = 'identifier' | 'warnings' | 'guaranteeYears' | 'guaranteeLabel' | 'perishableNotice';

/** Answer of GET/PUT /v1/articles/{id}/legal. */
export interface ArticleLegal {
  changed: string | null;
  values: Record<LegalField, string | null>;
  guaranteeLabelUrl: string | null;
  hints: string[];
  /** Saved anyway; code "years_min" for a guarantee of two years or less. */
  warnings: Array<{ field: string; code: string }>;
  manufacturer: {
    id: number;
    name: string;
    tradeName: string | null;
    address: string | null;
    email: string | null;
    outsideEu: boolean;
    responsibleName: string | null;
    responsibleAddress: string | null;
    responsibleEmail: string | null;
  } | null;
  /** Same values as the GPSR overview; texts with missingKeys() from gpsr.ts. */
  missing: GpsrMissing[];
  settings: { gpsrActive: boolean; guaranteeLabelActive: boolean; lowestPriceActive: boolean };
  manufacturerModuleId: number | null;
  canSave: boolean;
  canSearchMedia: boolean;
  canUploadMedia: boolean;
}

export const LEGAL_FIELDS: readonly LegalField[] = ['identifier', 'warnings', 'guaranteeYears', 'guaranteeLabel', 'perishableNotice'];

/** Free text fields of migrations 3030 and 3170 that the tab "Legal information" edits; the attributes card leaves them out. */
export const LEGAL_ATTRIBUTES: readonly string[] = ['nuevo5_gpsr_identifier', 'nuevo5_gpsr_warnings', 'nuevo5_guarantee_years', 'nuevo5_guarantee_label', 'nuevo5_perishable_notice'];

export function withoutLegalAttributes<T extends { name: string }>(fields: readonly T[]): T[] {
  return fields.filter((field) => !LEGAL_ATTRIBUTES.includes(field.name));
}

export function legalState(data: ArticleLegal): Record<LegalField, string> {
  return Object.fromEntries(LEGAL_FIELDS.map((field) => [field, data.values[field] ?? ''])) as Record<LegalField, string>;
}

/** Changed fields for PUT /v1/articles/{id}/legal; an emptied field is sent as null. */
export function legalBody(edit: Record<LegalField, string>, stored: ArticleLegal['values']): Partial<Record<LegalField, string | null>> {
  const body: Partial<Record<LegalField, string | null>> = {};
  for (const field of LEGAL_FIELDS) {
    const value = field === 'warnings' ? edit[field].replace(/\r\n/gu, '\n').trim() : edit[field].trim();
    if (value !== (stored[field] ?? '')) {
      body[field] = value === '' ? null : value;
    }
  }
  return body;
}

const YEARS = /^\d{1,2}(?:[.,]\d{1,2})?$/u;

/** Same check as the server: years like "5", "3,5" or "3.5". Null if valid or empty. */
export function guaranteeYearsError(value: string): 'years_format' | null {
  const text = value.trim();
  return text === '' || YEARS.test(text) ? null : 'years_format';
}

/**
 * Warning as the server's "warnings" (decided 19.12.2026: saved, not refused): a guarantee of two years or less
 * does not go beyond the statutory warranty.
 */
export function guaranteeYearsWarning(value: string): 'years_min' | null {
  const text = value.trim();
  if (!YEARS.test(text)) {
    return null;
  }
  return Number(text.replace(',', '.')) > 2 ? null : 'years_min';
}

/** Hints of the form (as the server's "hints"), from the values being edited. */
export function legalHints(edit: Pick<Record<LegalField, string>, 'guaranteeYears' | 'guaranteeLabel'>): string[] {
  const years = edit.guaranteeYears.trim() !== '';
  const label = edit.guaranteeLabel.trim() !== '';
  if (label && !years) {
    return ['label_without_years'];
  }
  if (years && !label) {
    return ['years_without_label'];
  }
  return [];
}

// Blog articles of the product

/** GET /v1/articles/{id}/blog-articles. */
export interface ArticleBlog {
  /** Of the assignment, not of the article */
  changed: string | null;
  blogArticles: Array<{
    id: number;
    title: string;
    active: boolean;
    /** Active, but displayDate is still to come */
    planned: boolean;
    displayDate: string | null;
    category: string | null;
  }>;
  /** Active shops that show blog articles on the product page */
  shops: string[];
  canSave: boolean;
}

/** What saving sends, null without a change. The order has no meaning. */
export function blogBody(ids: readonly number[], stored: ArticleBlog | null): { blogArticleIds: number[] } | null {
  const before = new Set((stored?.blogArticles ?? []).map((item) => item.id));

  return stored === null || (ids.length === before.size && ids.every((id) => before.has(id))) ? null : { blogArticleIds: [...ids] };
}
