// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { ConfigField, FieldGroup, FieldType, FieldValue } from './common';

/** Entry of the settings tree (schema SettingsEntry). */
export interface SettingsEntry {
  name: string;
  label: string;
  description: string | null;
  kind: 'form' | 'area' | 'plugin';
  plugin: string | null;
  matches: Array<{ name: string; label: string }>;
}

/** Answer of GET /v1/settings/forms. */
export interface SettingsTree {
  data: Array<{ name: string; label: string; items: SettingsEntry[] }>;
}

/** Schema SettingsField. */
export interface SettingsField extends ConfigField {
  /** Value that applies without an own value of the shop; null for secrets */
  fallback: FieldValue;
  confirm?: string;
  confirmValue?: string | number | boolean;
  followUp?: 'seo';
  preview?: 'html' | 'rgb' | 'product-box';
}

/** Value that is shown only. */
export interface LockedField {
  name: string;
  type: FieldType;
  label: string;
  help: string | null;
  value: FieldValue;
}

/** Answer of GET/PUT /v1/settings/forms/{name} (schema SettingsForm). */
export interface SettingsForm {
  name: string;
  label: string;
  group: { name: string; label: string };
  kind: 'form' | 'area';
  plugin: null;
  intro: string | null;
  shopId: number;
  changed: string;
  groups: FieldGroup[];
  fields: SettingsField[];
  locked: LockedField[];
  unsupported: Array<{ name: string; label: string; reason: 'type' | 'extjs' }>;
}
