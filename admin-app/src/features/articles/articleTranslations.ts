// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Translations, SEO and preview in the shop of the article page (C3c10). Types of the answers and pure helpers for
// ArticleTranslationsTab.vue and ArticleSeoTab.vue.

import type { AttributeField } from '../../api/types/common';
import type { CustomerLoginLink } from '../../api/types/customers';

/** A translatable field: the original (default shop) and the translation (null = not translated). */
export interface TranslationField {
  original: string | null;
  value: string | null;
}

export type ArticleTranslationKey = 'name' | 'description' | 'descriptionLong' | 'keywords' | 'metaTitle' | 'additionalText' | 'packUnit' | 'shippingTime';
export type VariantTranslationKey = 'additionalText' | 'packUnit' | 'shippingTime';

export interface TranslationShop {
  id: number;
  name: string;
  locale: string | null;
  mainId: number | null;
  fallbackId: number | null;
  fallbackName: string | null;
  active: boolean;
  translated: boolean;
}

/** Answer of GET /v1/articles/{id}/translations. */
export interface ArticleTranslationOverview {
  changed: string | null;
  configurator: boolean;
  variants: number;
  shops: TranslationShop[];
  attributes: AttributeField[];
  canSave: boolean;
}

export interface NameTranslation {
  id: number;
  original: string;
  value: string | null;
}

/** Title of an image of the article ("articleimage"); file for the label, since the title may be empty. */
export interface ImageTranslation extends NameTranslation {
  file: string;
  main: boolean;
}

/** Answer of GET/PUT /v1/articles/{id}/translations/{shopId}. */
export interface ArticleTranslation {
  changed: string | null;
  shopId: number;
  values: Record<ArticleTranslationKey, TranslationField>;
  attributes: Record<string, TranslationField>;
  links: NameTranslation[];
  downloads: NameTranslation[];
  images: ImageTranslation[];
  canSave: boolean;
}

/** Row of GET /v1/articles/{id}/translations/{shopId}/variants. */
export interface VariantTranslation {
  id: number;
  number: string;
  optionText: string;
  fields: Record<VariantTranslationKey, TranslationField>;
  /** Translatable free text fields of the variant ("variant" translation, as in the Ext JS variant window). */
  attributes: Record<string, TranslationField>;
}

export interface ConfiguratorOptionTranslation {
  id: number;
  fields: { name: TranslationField };
}

export interface ConfiguratorGroupTranslation {
  id: number;
  /** Number of articles using the group: the translation applies to all of them. */
  articles: number;
  fields: { name: TranslationField; description: TranslationField };
  options: ConfiguratorOptionTranslation[];
}

/** Answer of GET/PUT /v1/articles/{id}/translations/{shopId}/configurator. */
export interface ConfiguratorTranslation {
  changed: string | null;
  shopId: number;
  groups: ConfiguratorGroupTranslation[];
  canSave: boolean;
}

export interface SeoText {
  value: string | null;
  source: 'translation' | 'fallback' | 'original';
}

export interface SeoShop {
  id: number;
  name: string;
  default: boolean;
  mainId: number | null;
  locale: string | null;
  fallbackName: string | null;
  inShop: boolean;
  urls: { path: string; main: boolean; url: string }[];
  texts: Record<'name' | 'metaTitle' | 'description' | 'keywords', SeoText>;
}

/** Answer of GET /v1/articles/{id}/seo. */
export interface ArticleSeo {
  active: boolean;
  shops: SeoShop[];
  canPreview: boolean;
}

/** Answer of POST /v1/articles/{id}/preview: one-time link, same form as "log in as customer" (C3a8). */
export interface ArticlePreviewLink extends CustomerLoginLink {
  active: boolean;
  inShop: boolean;
}

export interface TranslationFieldSpec {
  name: ArticleTranslationKey;
  type: 'text' | 'textarea' | 'html';
  maxLength: number;
  /** Only for articles with variants: the text of the main variant. */
  configuratorOnly?: boolean;
}

/** Fields of the article translation in the order of the form, grouped as in the Ext JS article window. */
export const TEXT_FIELDS: TranslationFieldSpec[] = [
  { name: 'name', type: 'text', maxLength: 255 },
  { name: 'descriptionLong', type: 'html', maxLength: 1000000 },
  { name: 'additionalText', type: 'text', maxLength: 255, configuratorOnly: true },
  { name: 'packUnit', type: 'text', maxLength: 255 },
  { name: 'shippingTime', type: 'text', maxLength: 255 },
];

export const META_FIELDS: TranslationFieldSpec[] = [
  { name: 'metaTitle', type: 'text', maxLength: 255 },
  { name: 'description', type: 'textarea', maxLength: 65535 },
  { name: 'keywords', type: 'textarea', maxLength: 255 },
];

export const VARIANT_FIELDS: VariantTranslationKey[] = ['additionalText', 'packUnit', 'shippingTime'];

/** Values in the form: texts, "" for not translated. */
export interface TranslationEdit {
  values: Record<string, string>;
  attributes: Record<string, string>;
  links: Record<number, string>;
  downloads: Record<number, string>;
  images: Record<number, string>;
}

export function translationState(data: ArticleTranslation): TranslationEdit {
  const map = (fields: Record<string, TranslationField>) => Object.fromEntries(Object.entries(fields).map(([name, field]) => [name, field.value ?? '']));
  return {
    values: map(data.values),
    attributes: map(data.attributes),
    links: Object.fromEntries(data.links.map((link) => [link.id, link.value ?? ''])),
    downloads: Object.fromEntries(data.downloads.map((download) => [download.id, download.value ?? ''])),
    images: Object.fromEntries(data.images.map((image) => [image.id, image.value ?? ''])),
  };
}

function stored(value: string): string | null {
  return value.trim() === '' ? null : value;
}

function changedMap(edit: Record<string, string>, fields: Record<string, TranslationField>): Record<string, string | null> {
  const changes: Record<string, string | null> = {};
  for (const [name, field] of Object.entries(fields)) {
    const value = stored(edit[name] ?? '');
    if (value !== field.value) {
      changes[name] = value;
    }
  }
  return changes;
}

function changedNames(edit: Record<number, string>, rows: NameTranslation[]): { id: number; value: string | null }[] {
  return rows.filter((row) => stored(edit[row.id] ?? '') !== row.value).map((row) => ({ id: row.id, value: stored(edit[row.id] ?? '') }));
}

/** Body of PUT /v1/articles/{id}/translations/{shopId} (without "changed"): only changed fields; "" removes a translation. */
export function translationBody(edit: TranslationEdit, data: ArticleTranslation): Record<string, unknown> {
  const body: Record<string, unknown> = {};
  const values = changedMap(edit.values, data.values);
  const attributes = changedMap(edit.attributes, data.attributes);
  const links = changedNames(edit.links, data.links);
  const downloads = changedNames(edit.downloads, data.downloads);
  const images = changedNames(edit.images, data.images);
  if (Object.keys(values).length > 0) body.values = values;
  if (Object.keys(attributes).length > 0) body.attributes = attributes;
  if (links.length > 0) body.links = links;
  if (downloads.length > 0) body.downloads = downloads;
  if (images.length > 0) body.images = images;
  return body;
}

export type VariantEdit = Record<number, Record<VariantTranslationKey, string>>;

export function variantState(rows: VariantTranslation[]): VariantEdit {
  return Object.fromEntries(rows.map((row) => [row.id, {
    additionalText: row.fields.additionalText.value ?? '',
    packUnit: row.fields.packUnit.value ?? '',
    shippingTime: row.fields.shippingTime.value ?? '',
  }]));
}

/** Free text fields of the variants in the form, by variant: texts, "" for not translated. */
export type VariantAttributeEdit = Record<number, Record<string, string>>;

export function variantAttributeState(rows: VariantTranslation[]): VariantAttributeEdit {
  return Object.fromEntries(rows.map((row) => [row.id, Object.fromEntries(Object.entries(row.attributes ?? {}).map(([name, field]) => [name, field.value ?? '']))]));
}

export interface VariantChange {
  id: number;
  values?: Partial<Record<VariantTranslationKey, string | null>>;
  attributes?: Record<string, string | null>;
}

/** "variants" of PUT …/variants: only rows with changes, each with only its changed fields and free text fields. */
export function variantsBody(edit: VariantEdit, rows: VariantTranslation[], attributeEdit: VariantAttributeEdit = {}): VariantChange[] {
  const result: VariantChange[] = [];
  for (const row of rows) {
    const values: Partial<Record<VariantTranslationKey, string | null>> = {};
    for (const name of VARIANT_FIELDS) {
      const value = stored(edit[row.id]?.[name] ?? '');
      if (value !== row.fields[name].value) {
        values[name] = value;
      }
    }
    const attributes = attributeEdit[row.id] ? changedMap(attributeEdit[row.id]!, row.attributes ?? {}) : {};
    const change: VariantChange = { id: row.id };
    if (Object.keys(values).length > 0) change.values = values;
    if (Object.keys(attributes).length > 0) change.attributes = attributes;
    if (change.values || change.attributes) {
      result.push(change);
    }
  }
  return result;
}

/** Configurator names in the form: "" for not translated. */
export interface ConfiguratorEdit {
  groups: Record<number, { name: string; description: string }>;
  options: Record<number, string>;
}

export function configuratorState(data: ConfiguratorTranslation): ConfiguratorEdit {
  const edit: ConfiguratorEdit = { groups: {}, options: {} };
  for (const group of data.groups) {
    edit.groups[group.id] = { name: group.fields.name.value ?? '', description: group.fields.description.value ?? '' };
    for (const option of group.options) {
      edit.options[option.id] = option.fields.name.value ?? '';
    }
  }
  return edit;
}

/** Body of PUT …/configurator (without "changed"): only changed groups and options, each with its changed fields. */
export function configuratorBody(edit: ConfiguratorEdit, data: ConfiguratorTranslation): {
  groups?: { id: number; values: Partial<Record<'name' | 'description', string | null>> }[];
  options?: { id: number; values: { name: string | null } }[];
} {
  const groups: { id: number; values: Partial<Record<'name' | 'description', string | null>> }[] = [];
  const options: { id: number; values: { name: string | null } }[] = [];
  for (const group of data.groups) {
    const values = changedMap(edit.groups[group.id] ?? { name: '', description: '' }, group.fields);
    if (Object.keys(values).length > 0) {
      groups.push({ id: group.id, values });
    }
    for (const option of group.options) {
      const value = stored(edit.options[option.id] ?? '');
      if (value !== option.fields.name.value) {
        options.push({ id: option.id, values: { name: value } });
      }
    }
  }
  return {
    ...(groups.length > 0 ? { groups } : {}),
    ...(options.length > 0 ? { options } : {}),
  };
}

/** Shop name with language, e.g. "English (en_GB)". */
export function shopLabel(shop: { name: string; locale: string | null }): string {
  return shop.locale ? `${shop.name} (${shop.locale})` : shop.name;
}

/** Plain text of an HTML original for the display next to the field (never inserted as HTML), shortened. */
export function plainText(html: string | null, max = 300): string {
  if (!html) {
    return '';
  }
  const text = html
    .replace(/<(script|style)[^>]*>[\s\S]*?<\/\1>/gi, ' ')
    .replace(/<[^>]*>/g, ' ')
    .replace(/&nbsp;/g, ' ')
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&quot;/g, '"')
    .replace(/&#39;/g, "'")
    .replace(/&amp;/g, '&')
    .replace(/\s+/g, ' ')
    .trim();
  return text.length > max ? `${text.slice(0, max - 1)}…` : text;
}
