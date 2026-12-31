// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// System check with the warning about the cron jobs (docs/admin-api/system-check.md).
import type { BackendLink } from './dashboard';

export type CheckGroup = 'server' | 'security' | 'data' | 'cron' | 'plugins';
export type CheckSeverity = 'ok' | 'hint' | 'unknown' | 'warning' | 'error';
export type LightStatus = 'ok' | 'warning' | 'error' | 'unchecked';

export interface CheckDetail {
  code: string;
  severity: CheckSeverity;
  count: number;
  params: Record<string, string | number>;
}

/** Texts of a check a plugin brings, in the language of the user. */
export interface CheckPlugin {
  name: string;
  label: string;
  title: string;
  description: string;
  advice: string;
  /** By code of the finding */
  findings: Record<string, string>;
  link: BackendLink | null;
}

export interface CheckEntry {
  key: string;
  group: CheckGroup;
  /** Null: never checked */
  status: CheckSeverity | null;
  /** The user lacks a privilege for the details */
  restricted: boolean;
  count: number;
  details: CheckDetail[];
  acknowledged: number;
  checkedAt: string | null;
  live: boolean;
  /** Takes longer: only runs on its own, on request */
  onDemand: boolean;
  /** The cron job runs it, too */
  nightly: boolean;
  listed: boolean;
  acknowledgeable: boolean;
  /** Null: a check of the core, its texts are in the backend */
  plugin: CheckPlugin | null;
}

export interface CheckOverview {
  status: LightStatus;
  counts: Record<CheckSeverity, number>;
  unchecked: number;
  stale: boolean;
  checkedAt: string | null;
  checks: CheckEntry[];
}

export interface CheckSummary extends Omit<CheckOverview, 'checks'> {
  cron: CheckSeverity;
  closed: boolean;
  top: CheckEntry[];
}

export interface CheckRun {
  data: CheckEntry[];
  busy: string[];
}

export type RecordType = 'article' | 'variant' | 'category' | 'product_stream' | 'shipping_method' | 'country' | 'payment_method'
  | 'shop' | 'currency' | 'customer' | 'order' | 'user' | 'integration_token' | 'cronjob' | 'mail_template'
  | 'document_type' | 'newsletter' | 'product_export' | 'emotion' | 'shop_page' | 'snippet' | 'setting' | 'content_type';

export interface CheckRecord {
  type: RecordType;
  id: number;
  /** For a page that opens with a name: form of a setting, name of a snippet or content type */
  name: string | null;
}

export interface CheckFinding {
  entityId: number;
  reason: string;
  code: string;
  severity: Exclude<CheckSeverity, 'ok'>;
  count: number;
  params: Record<string, string | number>;
  acknowledgeable: boolean;
  label: string | null;
  record: CheckRecord | null;
}

export interface CheckAcknowledgement {
  entityId: number;
  reason: string;
  code: string;
  comment: string;
  user: string | null;
  createdAt: string;
  expiresAt: string | null;
  label: string | null;
  record: CheckRecord | null;
}

export interface CheckList<T> {
  total: number;
  limit: number;
  data: T[];
}

export type CronProblemType = 'cron' | 'not_set_up' | 'long' | 'starving' | 'stuck' | 'disabled' | 'failed' | 'background';

export interface CronAlert {
  active: boolean;
  recipients: string[];
  thresholdMinutes: number;
  changed: string;
  suggestion: string | null;
  /** The domain differs from that when the warning was switched on */
  copied: boolean;
  lastMailAt: string | null;
  lastErrorAt: string | null;
  nextAttemptAt: string | null;
  seenByCronAt: string | null;
  seenByCommandAt: string | null;
  command: string;
  problems: Array<{ type: CronProblemType; jobId: number | null; jobName: string | null; firstSeenAt: string | null; notifiedAt: string | null }>;
}
