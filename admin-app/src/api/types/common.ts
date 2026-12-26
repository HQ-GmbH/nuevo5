// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { ExtensionList } from '../../extensions/types';

/** Answer of POST /v1/auth/login and GET /v1/me (docs/admin-api/openapi.yaml, schema Session). */
export interface SessionData {
  user: {
    id: number;
    username: string;
    name: string;
    email: string;
    locale: string | null;
    role: { id: number; name: string; admin: boolean } | null;
  };
  /** Allowed rights by ACL resource, only for showing or hiding; missing with an older server (stores/session.ts, can()). */
  privileges?: Record<string, string[]>;
  csrfToken: string;
  paths: { admin: string; adminApi: string; legacyBackend: string };
  /** The empty answer of GET /v1/extensions; null: there may be plugins with a part in the backend (extensions/list.ts) */
  extensions?: ExtensionList | null;
}

/** Entry of GET /v1/menu (schema MenuItem). */
export interface MenuItem {
  id: number;
  label: string;
  icon: string | null;
  controller: string | null;
  action: string | null;
  shortcut: string | null;
  target: 'legacy';
  hasLegacyHandler: boolean;
  /** Name of the content type whose entries the menu entry opens */
  contentType?: string | null;
  /** Technical name of the plugin the entry belongs to */
  plugin?: string | null;
  children: MenuItem[];
}

/** Field types of the generic form (docs/BACKEND-ARCHITEKTUR.md, C2). */
export type FieldType =
  | 'text'
  | 'textarea'
  | 'password'
  | 'html'
  | 'color'
  | 'boolean'
  | 'integer'
  | 'float'
  | 'select'
  | 'date'
  | 'datetime'
  | 'time'
  | 'interval'
  | 'media'
  | 'entity';

export type FieldValue = string | number | boolean | Array<string | number | boolean> | null;

/** Condition on another field of the same form; all conditions of a list must be met. */
export interface FieldCondition {
  field: string;
  op: 'eq' | 'ne' | 'in' | 'notEmpty';
  value?: FieldValue;
}

/** Group of fields; fields without a group come before the groups. */
export interface FieldGroup {
  name: string;
  label: string;
  help: string | null;
  collapsed: boolean;
}

/** Settings of a field of type "media". */
export interface MediaFieldOptions {
  accept: MediaAccept;
  /** Album shown first, no restriction */
  albumId: number | null;
  /** What is stored: the ID or the path ("media/image/logo.png") */
  store: 'id' | 'path';
  /** An address can be typed (only with store "path") */
  allowExternal: boolean;
}

export type MediaAccept = 'image' | 'video' | 'any';

/** Settings of a field of type "entity". */
export interface EntityFieldOptions {
  /** Type of GET /v1/entities, e.g. "article" */
  type: string;
  /** What is stored: the ID or the number (order number, ISO code …) */
  key: 'id' | 'number';
  /** The order is part of the value */
  sortable?: boolean;
  /** Fixed filters of the search */
  filter?: Record<string, string | number | boolean>;
}

/**
 * Field description of the Admin API (schema ConfigField). date values are 'YYYY-MM-DD', datetime values
 * 'YYYY-MM-DD hh:mm:ss', time values 'hh:mm:ss', interval values whole seconds.
 */
export interface ConfigField {
  name: string;
  type: FieldType;
  label: string;
  help: string | null;
  required: boolean;
  scope: 'shop' | 'global' | 'record';
  default: FieldValue;
  value: FieldValue;
  inherited: boolean;
  readOnly: boolean;
  /** Credentials of a plugin that this role may not change */
  forbidden?: boolean;
  isSet?: boolean;
  /** Only for "password": the value may have several lines, e.g. a private key */
  multiline?: boolean;
  translatable?: boolean;
  maxLength?: number;
  /** Only for "textarea": source code, with line numbers */
  code?: boolean;
  min?: number;
  max?: number;
  multiple?: boolean;
  options?: Array<{ value: string | number | boolean; label: string }>;
  media?: MediaFieldOptions;
  entity?: EntityFieldOptions;
  /** Most entries of a "media" or "entity" field with multiple, 100 if missing */
  maxItems?: number;
  /** Name of the group (FieldGroup) */
  group?: string;
  visibleWhen?: FieldCondition[];
  requiredWhen?: FieldCondition[];
}

/** Free text field of GET /v1/attributes/{table} (schema AttributeField); values come with the records (C3). */
export type AttributeField = Omit<ConfigField, 'value' | 'inherited' | 'isSet' | 'min' | 'max' | 'scope'> & {
  scope: 'record';
  translatable: boolean;
};

/** Answer of GET /v1/attributes/{table}. */
export interface AttributeFields {
  table: string;
  fields: AttributeField[];
  unsupported: Array<{ name: string; label: string; reason: 'type' }>;
}

/** Column of a list (schema ListSchema). */
export interface ListColumnSchema {
  name: string;
  type: 'string' | 'integer' | 'decimal' | 'boolean' | 'date' | 'datetime';
  sortable: boolean;
  /** Sortable without database index (free text fields): slow on large tables. */
  slowSort?: boolean;
  filters: string[];
  searchable: boolean;
  /** Fixed list of values, offered as choice in the filter bar */
  options?: Array<{ value: string | number | boolean; label: string }>;
}

/** Column a plugin adds to the list of customers, orders or articles. */
export interface ExtensionColumn {
  /** "ext.<prefix of the plugin>.<name>" */
  key: string;
  label: string;
  type: 'text' | 'integer' | 'decimal' | 'money' | 'boolean' | 'date' | 'datetime';
  /** Technical name */
  plugin: string;
  /** Shown until the user hides it */
  visible: boolean;
}

/** Answer of GET /v1/<area>/schema. */
export interface ListSchema {
  columns: ListColumnSchema[];
  defaultSort: string;
  maxLimit: number;
  /** Only in the lists of customers, orders and articles */
  extensionColumns?: ExtensionColumn[];
}

/** Answer of a list endpoint. */
export interface ListPage<T> {
  data: T[];
  /** next: cursor for the parameter "after" (keyset pagination), null on the last page. */
  meta: {
    total: number;
    page: number;
    limit: number;
    next?: string | null;
    /** Columns of plugins that were asked for and do not exist (any more) */
    missingColumns?: string[];
    /** Technical names of plugins whose columns could not be read */
    extensionErrors?: string[];
  };
}

/** Record of GET /v1/entities/{type}: only what a choice shows. */
export interface EntityItem {
  id: number;
  /** What the field stores: the ID or the number */
  value: number | string;
  label: string;
  description: string | null;
  /** null: the type has no status */
  active: boolean | null;
  image: string | null;
}

/** File of the media manager (GET /v1/media). */
export interface Medium {
  mediaId: number;
  name: string;
  description: string;
  extension: string;
  type: string;
  fileSize: number | null;
  width: number | null;
  height: number | null;
  albumId: number | null;
  album: string | null;
  created: string | null;
  url: string | null;
  /** Real path, for showing the file; null if the files are not on this server */
  path: string | null;
  previewPath: string | null;
  /** Stored path ("media/image/logo.png") */
  file: string | null;
}

/** Album of GET /v1/media/albums, with its sub albums. */
export interface MediaAlbum {
  id: number;
  name: string;
  parentId: number | null;
  position: number;
  icon: string | null;
  mediaCount: number;
  trash: boolean;
  children: MediaAlbum[];
}

/** Shop of GET /v1/shops. */
export interface Shop {
  id: number;
  name: string;
  default: boolean;
  active: boolean;
  /** null: main shop, else the language shop of this main shop */
  mainId: number | null;
  fallbackId: number | null;
  locale: string;
  localeName: string;
  currency: string;
  categoryId: number | null;
  position: number;
}

/** Where a record is used (GET /v1/usages/{type} and 409 "in_use"). */
export interface Usage {
  type: string;
  /** For types of plugins; with "plugin-check" a whole sentence, see usages.ts */
  label?: string;
  count: number;
  /** blocks: cannot be deleted; removes: the link is deleted too; resets: set to the default or to nothing; breaks: links lead nowhere */
  effect: 'blocks' | 'removes' | 'resets' | 'breaks';
  /** At most 5; empty if the user may not read the type */
  examples: Array<{ id: number; label: string; description: string | null }>;
}

export type UsageSuggestion = 'deactivate' | 'reassign' | null;

/** Answer of GET /v1/usages/{type}. */
export interface UsagePreview {
  data: Array<{ id: number; forceable: boolean; suggestion: UsageSuggestion; usages: Usage[] }>;
  missing: number[];
}

/** State of a run (GET /v1/background-runs/{type}/{id}). */
export interface Run {
  type: string;
  id: number;
  status: string;
  done: number;
  /** null: not known yet */
  total: number | null;
  background: boolean;
  backgroundError: string | null;
  finished: boolean;
  result: Record<string, unknown> | null;
  startedAt: string | null;
  finishedAt: string | null;
}

/** Field of GET /v1/translations/{type}/{id}. */
export interface TranslationFieldInfo {
  name: string;
  type: FieldType;
  /** null: text "translation.field.<type>.<name>" */
  label: string | null;
  maxLength: number | null;
  /** Only for "textarea": source code */
  code?: boolean;
  options?: Array<{ value: string | number | boolean; label: string }>;
  media?: MediaFieldOptions;
  entity?: EntityFieldOptions;
  multiple?: boolean;
}

/** Answer of GET /v1/translations/{type}/{id}. */
export interface TranslationOverview {
  type: string;
  id: number;
  label: string;
  canSave: boolean;
  fields: TranslationFieldInfo[];
  attributes: TranslationFieldInfo[];
  shops: Array<{
    id: number;
    name: string;
    locale: string;
    mainId: number | null;
    fallbackId: number | null;
    fallbackName: string | null;
    active: boolean;
    translated: boolean;
  }>;
}

export interface TranslatedValue {
  original: FieldValue;
  /** Translation of the fallback shop */
  fallback: FieldValue;
  /** Own translation of the shop, null if there is none */
  value: FieldValue;
}

/** Answer of GET and PUT /v1/translations/{type}/{id}/{shopId}. */
export interface TranslationData {
  changed: string | null;
  shopId: number;
  values: Record<string, TranslatedValue>;
  attributes: Record<string, TranslatedValue>;
  canSave: boolean;
  /** Whether the shop has a translation, if there are more than the values above; else they decide */
  translated?: boolean;
}

/** Cron job a page depends on, e.g. the one that deletes old entries of the mail log. */
export interface CronjobSummary {
  id: number;
  active: boolean;
  state: 'inactive' | 'running' | 'stuck' | 'unclear' | 'failed' | 'due' | 'waiting';
  lastRun: string | null;
}
