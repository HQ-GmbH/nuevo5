// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { ConfigField } from './common';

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

export interface MigrationFinding {
  rule: string;
  title: string;
  step: string;
  severity: string;
  outcome: MigrationOutcome;
  file: string;
  line: number;
  subject: string | null;
  message: string;
  hint: string | null;
  documentation: string | null;
  fixable: boolean;
  code: string | null;
}

export type MigrationOutcome = 'works' | 'adaptable' | 'blocked';

export interface MigrationReport {
  formatVersion: number;
  plugin: MigrationPlugin;
  outcome: MigrationOutcome;
  complete: boolean;
  filesScanned: number;
  counts: Record<MigrationOutcome, number>;
  findings: MigrationFinding[];
  skipped: Record<string, string>;
}

export interface MigrationPlugin {
  name: string;
  format: string;
  version: string | null;
  label: string | null;
  author: string | null;
  licenses: string[];
  openSource: boolean;
  requiresConsent: boolean;
}

/** Upload of GET /v1/plugin-migration/jobs/{id} (schema MigrationJob). */
export interface MigrationJob {
  id: string;
  createdAt: string;
  expiresAt: string;
  plugin: MigrationPlugin | null;
  consentRequired: boolean;
  consentGivenAt: string | null;
  consentRequest: string | null;
  report: MigrationReport | null;
  applied: { at: string; changedFiles: number; report: MigrationReport | null } | null;
  /** The adapted copy in the shop: copied by install, installed and activated by activate. */
  installed: { at: string; name: string; directory: string; activatedAt: string | null } | null;
}

/** Entry of GET /v1/plugin-migration/jobs. */
export interface MigrationJobSummary {
  id: string;
  createdAt: string;
  expiresAt: string;
  plugin: { name: string | null; label: string | null; version: string | null };
  consentRequired: boolean;
  consentGiven: boolean;
  outcome: MigrationOutcome | null;
  applied: boolean;
  installed: boolean;
  activated: boolean;
}

/** Changed file of GET /v1/plugin-migration/jobs/{id}/changes. */
export interface MigrationChange {
  file: string;
  rules: string[];
  diff: string;
}
