// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Management of the content types (docs/admin-api/content-types.md)
import type { Usage } from './common';

export type ContentTypeKind = 'text' | 'long' | 'html' | 'code' | 'integer' | 'boolean' | 'date' | 'choice' | 'media' | 'record' | 'other';
export type ContentTypeTableState = 'ok' | 'missing' | 'differs';

export interface ContentTypeSummary {
  name: string;
  label: string;
  origin: 'own' | 'plugin';
  plugin: string | null;
  menuIcon: string;
  showInFrontend: boolean;
  fields: number;
  /** null: the table is missing */
  entries: number | null;
  tableState: ContentTypeTableState;
  menuId: number | null;
}

export interface ContentTypeFieldKind {
  name: string;
  kind: ContentTypeKind;
  /** What the field links to: media, product, shop, content-type, plugin */
  target: string | null;
  contentType: string | null;
  contentTypeLabel: string | null;
  multiple: boolean;
}

export interface ContentTypeOptions {
  fieldTypes: ContentTypeFieldKind[];
  menuParents: Array<{ controller: string; label: string }>;
  robots: string[];
  reservedFieldNames: string[];
  reservedNames: string[];
  defaults: { menuIcon: string; menuPosition: number; menuParent: string; urlTemplate: string; robots: string };
}

export interface ContentTypeOption {
  value: string;
  label: string;
}

export interface ContentTypeField {
  name: string;
  label: string;
  type: string;
  required: boolean;
  helpText: string;
  supportText: string;
  showListing: boolean;
  searchable: boolean;
  translatable: boolean;
  min: number | null;
  max: number | null;
  options: ContentTypeOption[];
}

export interface ContentTypeSettings {
  name: string;
  label: string;
  showInFrontend: boolean;
  menuIcon: string;
  menuPosition: number;
  menuParent: string;
  titleField: string | null;
  descriptionField: string | null;
  imageField: string | null;
  metaTitleField: string | null;
  metaDescriptionField: string | null;
  urlTemplate: string;
  robots: string;
  fields: ContentTypeField[];
}

export interface ContentTypeNotices {
  cachesCleared: boolean;
  addressesWritten: boolean;
  addressRunNeeded: boolean;
  cleanedUp: boolean;
}

export interface ContentTypeDetail extends ContentTypeSettings {
  origin: 'own' | 'plugin';
  plugin: string | null;
  controller: string;
  entries: number | null;
  table: {
    name: string;
    state: ContentTypeTableState;
    differences: Array<{ column: string; problem: 'missing' | 'different' | 'unknown' }>;
    restorable: boolean;
  };
  addresses: Array<{ shopId: number; shop: string; url: string; seo: boolean }>;
  menuId: number | null;
  changed: string;
  notices?: ContentTypeNotices;
}

export interface ContentTypeImpact {
  entries: number;
  added: Array<{ name: string; label: string; type: string; column: string; toFill: number }>;
  changed: Array<{ name: string; label: string; fromType: string; type: string; fromColumn: string; column: string; values: number; lost: number; shortened: number; toFill: number }>;
  removed: Array<{ name: string; label: string; type: string; column: string; values: number }>;
  choices: Array<{ name: string; label: string; values: Array<{ value: string; count: number }> }>;
  translations: number;
  losesData: boolean;
  confirm: string | null;
}

export interface ContentTypePreview extends ContentTypeImpact {
  urlExample: string | null;
  warnings: Array<'same_address' | 'address_taken'>;
}

export interface ContentTypeDeletePreview {
  name: string;
  label: string;
  entries: number;
  translations: number;
  usages: Usage[];
  forceable: boolean;
  confirm: string;
}
