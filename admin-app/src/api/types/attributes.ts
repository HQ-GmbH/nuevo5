// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Management of the free text fields (docs/admin-api/attributes.md)
import type { FieldValue, Usage } from './common';

export type FreeTextType =
  | 'string'
  | 'text'
  | 'html'
  | 'integer'
  | 'float'
  | 'boolean'
  | 'date'
  | 'datetime'
  | 'combobox'
  | 'single_selection'
  | 'multi_selection';

export interface FreeTextTable {
  name: string;
  label: string;
  group: string;
  ownFields: number;
  visibleFields: number;
  sharedWith: string[];
}

export interface FreeTextEntity {
  name: string;
  label: string;
  /** Type of GET /v1/entities or "media"; null: only the classic backend can fill the field */
  type: string | null;
}

export interface FreeTextOptions {
  types: Array<{ name: FreeTextType; allowsDefault: boolean }>;
  entities: FreeTextEntity[];
  locales: Array<{ id: number; locale: string; label: string }>;
  reservedNames: string[];
}

export interface FreeTextOption {
  value: string;
  label: string;
}

export interface FreeTextSettings {
  name: string;
  type: FreeTextType;
  entity: string | null;
  options: FreeTextOption[];
  label: string;
  helpText: string;
  supportText: string;
  position: number;
  displayInBackend: boolean;
  translatable: boolean;
  readOnly: boolean;
  defaultValue: FieldValue;
}

export interface FreeTextField extends FreeTextSettings {
  /** own: created here; core: exists in every shop; system: belongs to a plugin or to the shop */
  kind: 'own' | 'core' | 'system';
  configured: boolean;
  permissions: { edit: boolean; rename: boolean; changeType: boolean; delete: boolean };
}

export interface FreeTextList {
  table: string;
  label: string;
  sharedWith: string[];
  nextPosition: number;
  fields: FreeTextField[];
}

export interface FreeTextTranslation {
  localeId: number;
  label: string | null;
  helpText: string | null;
  supportText: string | null;
  options: FreeTextOption[];
}

export interface FreeTextNotices {
  modelsGenerated: boolean;
  searchIndexRebuild: boolean;
}

export interface FreeTextDetail extends FreeTextField {
  table: string;
  translations: FreeTextTranslation[];
  changed: string;
  notices?: FreeTextNotices;
}

export interface FreeTextImpact {
  rows: number;
  values: number;
  lost: number;
  shortened: number;
  unfit: number;
  translatedValues: number;
  tables: Array<{ table: string; rows: number; values: number; lost: number; shortened: number; unfit: number }>;
  options: Array<{ value: string; count: number }>;
  usages: Usage[];
  searchIndexRebuild: boolean;
}
