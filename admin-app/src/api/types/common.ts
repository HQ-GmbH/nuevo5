// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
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
  csrfToken: string;
  paths: { admin: string; adminApi: string; legacyBackend: string };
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
  | 'interval';

export type FieldValue = string | number | boolean | Array<string | number | boolean> | null;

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
  isSet?: boolean;
  translatable?: boolean;
  maxLength?: number;
  min?: number;
  max?: number;
  multiple?: boolean;
  options?: Array<{ value: string | number | boolean; label: string }>;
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
  type: 'string' | 'integer' | 'boolean' | 'datetime';
  sortable: boolean;
  /** Sortable without database index (free text fields): slow on large tables. */
  slowSort?: boolean;
  filters: string[];
  searchable: boolean;
}

/** Answer of GET /v1/<area>/schema. */
export interface ListSchema {
  columns: ListColumnSchema[];
  defaultSort: string;
  maxLimit: number;
}

/** Answer of a list endpoint. */
export interface ListPage<T> {
  data: T[];
  /** next: cursor for the parameter "after" (keyset pagination), null on the last page. */
  meta: { total: number; page: number; limit: number; next?: string | null };
}
