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
    role: { id: number; name: string } | null;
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

/** Entry of GET /v1/integration-tokens (schema IntegrationToken). */
export interface IntegrationToken {
  id: number;
  name: string;
  prefix: string;
  role: { id: number; name: string | null };
  createdBy: number | null;
  createdAt: string;
  expiresAt: string | null;
  revokedAt: string | null;
  lastUsedAt: string | null;
}

/** Answer of POST /v1/integration-tokens: the token is only in this answer. */
export interface CreatedIntegrationToken {
  id: number;
  token: string;
  expiresAt: string | null;
}

/** Entry of GET /v1/roles. */
export interface BackendRole {
  id: number;
  name: string;
  description: string;
  enabled: boolean;
  admin: boolean;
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
  | 'datetime';

export type FieldValue = string | number | boolean | Array<string | number | boolean> | null;

/**
 * Field description of the Admin API (schema ConfigField). date values are 'YYYY-MM-DD', datetime values
 * 'YYYY-MM-DD hh:mm:ss'.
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

/** Answer of GET/PUT /v1/plugins/{name}/config (schema PluginConfig). */
export interface PluginConfig {
  plugin: { name: string; label: string; description: string | null };
  shopId: number;
  shops: Array<{ id: number; name: string; default: boolean; mainId: number | null }>;
  fields: ConfigField[];
  unsupported: Array<{ name: string; label: string; reason: 'type' | 'extjs' }>;
}

/** Entry of GET /v1/plugins/configurable. */
export interface ConfigurablePlugin {
  name: string;
  label: string;
  active: boolean;
}

/** Column of a list (schema ListSchema). */
export interface ListColumnSchema {
  name: string;
  type: 'string' | 'integer' | 'boolean' | 'datetime';
  sortable: boolean;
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
  meta: { total: number; page: number; limit: number };
}

/** Entry of GET /v1/plugins. */
export interface PluginListItem {
  name: string;
  label: string;
  version: string;
  author: string | null;
  source: string;
  active: boolean;
  installed: boolean;
  installedAt: string | null;
  updatedAt: string | null;
  hasConfig: boolean;
}
