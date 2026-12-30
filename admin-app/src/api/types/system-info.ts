// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// System information, logs and cron jobs (docs/admin-api/system-info.md).
export type CheckStatus = 'ok' | 'warning' | 'error';

export interface ServerCheck {
  name: string;
  group: 'core' | 'extension' | 'config' | 'other';
  required: string;
  /** What the server has; empty if it is missing */
  version: string;
  /** Newest supported version */
  maxVersion: string | null;
  status: CheckStatus;
}

export interface SystemRequirements {
  summary: Record<CheckStatus, number>;
  checks: ServerCheck[];
  time: { phpZone: string; databaseZone: string | null; differenceMinutes: number };
}

export interface WebserverResult {
  key: string;
  path: string;
  status: 'ok' | 'error' | 'warning' | 'skipped';
  httpStatus: number | null;
  reason: string | null;
}

export interface WebserverCheck {
  address: string | null;
  data: WebserverResult[];
}

export interface SystemPath {
  name: string;
  exists: boolean;
  writable: boolean;
}

export interface SystemIntegrity {
  /** False: this installation has no check sums, e.g. a state from the development */
  available: boolean;
  checked: number;
  changed: number;
  missing: number;
  problems: Array<{ name: string; problem: 'changed' | 'missing' }>;
}

export interface SystemVersions {
  /** null: a development version */
  version: string | null;
  base: string;
  revision: string | null;
  php: string;
  database: { name: string; version: string };
  plugins: Array<{ name: string; label: string; namespace: string; source: string; version: string; active: boolean; installed: boolean }>;
}

/** Answer of GET /v1/system/libraries. */
export interface SystemLibraries {
  support: {
    asOf: string;
    products: Array<{ product: 'php' | 'mysql' | 'mariadb'; version: string; until: string | null; state: 'supported' | 'soon' | 'ended' | 'unknown' }>;
  };
  data: Array<{ group: LibraryGroup; name: string; version: string | null; license: string | null; installed: string | null; state: 'ok' | 'different' | 'missing' | 'additional' }>;
  /** Groups whose list is not part of this installation */
  missing: LibraryGroup[];
}

export type LibraryGroup = 'php' | 'backend' | 'embedded';

export interface SystemOptimizer {
  name: string;
  mimeTypes: string[];
  runnable: boolean;
}

export interface SystemPhp {
  version: string;
  sapi: string;
  system: string;
  architecture: string;
  settings: Array<{ group: string; name: string; value: string }>;
  extensions: Array<{ name: string; version: string | null }>;
}

export interface BackendLogEntry extends Record<string, unknown> {
  id: number;
  date: string | null;
  user: string;
  type: string;
  module: string;
  text: string;
  ipAddress: string;
  userAgent: string;
  /** Route of the Admin API that made the change, e.g. "manufacturers.update" */
  route: string | null;
}

export type LogLevel = 'debug' | 'info' | 'notice' | 'warning' | 'error' | 'critical' | 'alert' | 'emergency';

export interface SystemLogFile {
  name: string;
  channel: string;
  environment: string;
  date: string;
  size: number;
  modifiedAt: string;
}

export interface SystemLogEntry {
  position: number;
  date: string | null;
  level: LogLevel | null;
  message: string;
  context: Array<{ name: string; value: string }>;
}

export interface SystemLogPage {
  file: SystemLogFile;
  entries: SystemLogEntry[];
  /** Position of the next page, null at the end of the file */
  next: number | null;
}

export type CronjobState = 'inactive' | 'running' | 'stuck' | 'unclear' | 'failed' | 'due' | 'waiting';

export interface CronjobListItem extends Record<string, unknown> {
  id: number;
  /** Name to show, in the language of the user */
  title: string;
  /** Name as stored */
  name: string;
  action: string;
  active: boolean;
  /** Seconds; 0 runs with every call */
  interval: number;
  nextRunAt: string | null;
  lastStartAt: string | null;
  lastEndAt: string | null;
  state: CronjobState;
  /** The last run has no end and nobody is known to work on it: the job does not start any more */
  blocked: boolean;
  safeToRelease: boolean;
  error: string | null;
  origin: 'core' | 'plugin' | 'own';
  plugin: string | null;
  deletable: boolean;
}

export interface Cronjob extends CronjobListItem {
  disableOnError: boolean;
  informTemplate: string;
  informMail: string;
  result: Array<{ name: string; value: string }>;
  /** The shop or an active plugin handles the action */
  handled: boolean;
  changed: string;
}

export interface CronStatus {
  command: string;
  phpVersion: string;
  url: string | null;
  urlProtected: boolean;
  lastStartAt: string | null;
  overdue: number;
  blocked: number;
  background: {
    problem: 'missing' | 'inactive' | 'blocked' | 'not_running' | null;
    jobId: number | null;
    lastStartedAt: string | null;
    via: string | null;
    pending: number;
  };
}
