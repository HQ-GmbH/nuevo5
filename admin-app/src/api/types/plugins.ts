// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { CacheName } from './caches';
import type { ConfigField, FieldGroup } from './common';

/** Answer of GET/PUT /v1/plugins/{name}/config (schema PluginConfig). */
export interface PluginConfig {
  plugin: { name: string; label: string; description: string | null };
  shopId: number;
  shops: Array<{ id: number; name: string; default: boolean; mainId: number | null }>;
  fields: ConfigField[];
  /** Headings of the form */
  groups: FieldGroup[];
  unsupported: UnsupportedSetting[];
}

/** Element of config.xml the form cannot show, e.g. a button. */
export interface UnsupportedSetting {
  name: string;
  label: string;
  reason: 'type' | 'extjs';
  /** Page of the plugin that does the same, by its name in sdk.pages.add(); null: the plugin names none */
  page: string | null;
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
  /** Belongs to the shop */
  core: boolean;
  /** Can be managed; the shop itself needs the others */
  managed: boolean;
  active: boolean;
  installed: boolean;
  /** Newer version of the files on the server */
  updateVersion: string | null;
  updateAvailable: boolean;
  inSafeMode: boolean;
  installedAt: string | null;
  updatedAt: string | null;
  hasConfig: boolean;
  /** Extension of the new backend, null if the plugin has none */
  extension: PluginExtensionNote | null;
}

/** Whether the extension of a plugin works, and how many of its services the shop leaves out. */
export interface PluginExtensionNote {
  status: 'ok' | 'sdk_too_old' | 'sdk_too_new' | 'invalid_manifest' | 'prefix_taken' | 'not_public' | 'invalid_files';
  sdk: string[];
  servicesLeftOut: number;
  /** Reason in the language of the user, null if it works */
  message: string | null;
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
  /** Statement by source, e.g. {"plugin.xml": "MIT"}; an empty list if there is none */
  licenses: Record<string, string> | never[];
  openSource: boolean;
  licenseFile: boolean;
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

/** A check or an adaptation in the background, waiting, working or failed (schema MigrationRun). */
export interface MigrationRun {
  id: number;
  kind: 'check' | 'apply';
  jobId: string;
  name: string;
  status: 'running' | 'failed';
  error: string | null;
  createdAt: string;
}

/** Answer of the upload and of apply: the finished upload, or the run that goes on in the background (202). */
export type MigrationAnswer = MigrationJob | { run: MigrationRun };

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

export interface PluginReference {
  name: string;
  label: string;
}

/** Answer of GET /v1/plugins/{name}/details. */
export interface PluginDetails {
  name: string;
  label: string;
  description: string | null;
  author: string | null;
  link: string | null;
  version: string | null;
  updateVersion: string | null;
  format: 'plugin' | 'legacy';
  core: boolean;
  active: boolean;
  installed: boolean;
  inSafeMode: boolean;
  installedAt: string | null;
  updatedAt: string | null;
  filesPresent: boolean;
  filesWritable: boolean;
  hasIcon: boolean;
  hasConfig: boolean;
  can: Record<'install' | 'activate' | 'deactivate' | 'update' | 'uninstall' | 'keepData' | 'delete', boolean>;
  changelog: Array<{ version: string; changes: string }>;
  requires: Array<{ name: string; label: string | null; minVersion: string | null; maxVersion: string | null; installed: boolean; active: boolean; version: string | null }>;
  requiredBy: PluginReference[];
  consequences: Record<PluginConsequence, number>;
  licence: { state: 'valid' | 'expiring' | 'expired' | 'missing'; validUntil: string | null; note: string | null } | null;
  packages: Array<{ source: string; label: string; version: string; changes: string | null; newer: boolean }>;
}

export type PluginConsequence = 'shoppingWorldElements' | 'cronJobs' | 'menuEntries' | 'themes' | 'paymentMethods' | 'configValues';

/** Answer of install, uninstall, activate, deactivate and update. */
export interface PluginActionResult {
  plugin: string;
  installed: boolean;
  active: boolean;
  message: string | null;
  caches: CacheName[];
  /** Themes the plugin brings; null: none */
  themes: 'registered' | 'after_activation' | 'failed' | null;
  /** Trial start before switching on or updating; skipped: the server could not do it */
  loadCheck: 'passed' | 'skipped' | null;
}

/** Answer of GET /v1/plugin-load-check: whether the server can try plugins before they are switched on. */
export interface PluginTrial {
  possible: boolean;
  /** Null if possible, else e.g. functions_blocked (docs/admin-api/plugin-management.md) */
  reason: string | null;
}

/** Answer of GET and PUT /v1/plugin-safe-mode; the last two only after a change. */
export interface PluginSafeMode {
  enabled: boolean;
  switchedOff: PluginReference[];
  active: PluginReference[];
  failed?: Array<PluginReference & { reason: string | null }>;
  caches?: CacheName[];
}

export interface PluginCheck {
  code: string;
  level: 'ok' | 'warning' | 'error';
  detail: string | null;
}

/** Answer of POST /v1/plugin-uploads. */
export interface PluginUpload {
  id: string;
  plugin: string;
  label: { de: string | null; en: string | null };
  format: 'plugin' | 'legacy';
  version: string | null;
  author: string | null;
  files: number;
  exists: boolean;
  installed: boolean;
  active: boolean;
  installedVersion: string | null;
  result: PluginCheck['level'];
  checks: PluginCheck[];
}

/** Entry of GET /v1/plugin-rescue. */
export interface RescuePlugin {
  name: string;
  label: string;
  version: string | null;
  active: boolean;
  installed: boolean;
  changedAt: string | null;
  filesPresent: boolean;
  previousVersion: string | null;
  writable: boolean;
}
