// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { ConfigField, FieldValue } from './common';

/** Field of an entry: an input of the generic form with its place. */
export interface ContentEntryField extends Omit<ConfigField, 'group'> {
  /** null: in no group */
  group: string | null;
  /** Shown in the list, as chosen in the administration of the content types */
  listed: boolean;
}

/** Field with a kind of input of a plugin: only the classic backend can fill it. */
export interface ContentEntryClassicField {
  name: string;
  label: string;
  type: string;
  /** false: the plugin with this kind of input is missing */
  known: boolean;
  required: boolean;
  listed: boolean;
}

/** GET /v1/content-entries/{name}/form */
export interface ContentEntryForm {
  name: string;
  label: string;
  /** Name of the type in /v1/entities, /v1/translations and /v1/usages */
  recordType: string;
  showInFrontend: boolean;
  /** Field with the name of an entry */
  titleField: string | null;
  /** Menu entry of the classic module */
  menuId: number | null;
  groups: Array<{ name: string; label: string }>;
  fields: ContentEntryField[];
  classicFields: ContentEntryClassicField[];
  /** At least one field can be translated */
  translatable: boolean;
}

/** GET /v1/content-entries/{name}/{id} */
export interface ContentEntry {
  id: number;
  label: string;
  values: Record<string, FieldValue>;
  /** Names of the classicFields with a value */
  classicFilled: string[];
  /** Page of the entry in the active shops */
  addresses: Array<{ shopId: number; shop: string; url: string; seo: boolean }>;
  createdAt: string | null;
  updatedAt: string | null;
  changed: string;
}

/** Row of GET /v1/content-entries/{name}, with a member "field.<name>" per field. */
export interface ContentEntryListItem extends Record<string, unknown> {
  id: number;
  label: string;
}

/** POST /v1/content-entries/{name}/delete */
export interface ContentEntryDeleteResult {
  deleted: number[];
  notFound: number[];
  inUse: Array<{ id: number; name: string; forceable: boolean }>;
}
