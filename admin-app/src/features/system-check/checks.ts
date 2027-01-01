// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Order, colours and links of the system check, without Vue.
import { mdiAlertCircleOutline, mdiAlertOutline, mdiCheckCircleOutline, mdiHelpCircleOutline, mdiInformationOutline } from '@mdi/js';
import type { RouteLocationRaw } from 'vue-router';
import type { CheckEntry, CheckGroup, CheckRecord, CheckSeverity, CheckSummary, LightStatus, RecordType } from '../../api/types/system-check';

export const GROUPS: readonly CheckGroup[] = ['server', 'security', 'data', 'cron', 'plugins'];

/** What matters for the server, its security and the plugins changes seldom, but nobody should see results of last week */
const FRESH_MS = 15 * 60 * 1000;

const RANK: Record<CheckSeverity, number> = { error: 5, warning: 4, unknown: 2, hint: 1, ok: 0 };

export type ShownStatus = CheckSeverity | LightStatus;

export function statusOf(entry: CheckEntry): ShownStatus {
  return entry.status ?? 'unchecked';
}

function rank(status: CheckSeverity | null): number {
  // Never checked comes before "could not be checked"
  return status === null ? 3 : RANK[status];
}

/** What needs attention first, else in the order of the server. */
export function sortEntries(entries: readonly CheckEntry[]): CheckEntry[] {
  return [...entries].sort((a, b) => rank(b.status) - rank(a.status));
}

export function worst(entries: readonly CheckEntry[]): ShownStatus {
  // Checks that only run on request must not keep a group from turning green
  const first = sortEntries(entries.filter((entry) => entry.status !== null || !entry.onDemand || entry.nightly))[0];

  return first === undefined ? 'ok' : statusOf(first);
}

export function statusColor(status: ShownStatus): string | undefined {
  return { ok: 'success', warning: 'warning', error: 'error', hint: 'info', unknown: undefined, unchecked: undefined }[status];
}

export function statusIcon(status: ShownStatus): string {
  return {
    ok: mdiCheckCircleOutline,
    warning: mdiAlertOutline,
    error: mdiAlertCircleOutline,
    hint: mdiInformationOutline,
    unknown: mdiHelpCircleOutline,
    unchecked: mdiHelpCircleOutline,
  }[status];
}

/** Checks the user may start; those that take longer only one by one. */
export function runnable(entries: readonly CheckEntry[], group: CheckGroup): string[] {
  return entries.filter((entry) => entry.group === group && !entry.restricted && !entry.live && !entry.onDemand).map((entry) => entry.key);
}

/** Groups to check when the page opens. The checks of the shop data only run on request and at night. */
export function outdated(entries: readonly CheckEntry[], now: number): CheckGroup[] {
  return (['server', 'security', 'plugins'] as const).filter((group) => {
    const keys = runnable(entries, group);

    return entries.some((entry) => keys.includes(entry.key) && (entry.checkedAt === null || now - Date.parse(entry.checkedAt) > FRESH_MS));
  });
}

/** One request per group, but shop data and plugins one by one: that shows progress and keeps every request short. */
export function batches(entries: readonly CheckEntry[], groups: readonly CheckGroup[]): string[][] {
  return groups.flatMap((group) => {
    const keys = runnable(entries, group);

    return group === 'data' || group === 'plugins' ? keys.map((key) => [key]) : keys.length > 0 ? [keys] : [];
  });
}

/** Keys for the start page: closed shop and standing cron jobs always, whatever else is wrong. */
export function urgent(summary: Pick<CheckSummary, 'closed' | 'cron' | 'top'>): string[] {
  return [...new Set([...(summary.closed ? ['maintenance-mode'] : []), ...(summary.cron === 'error' ? ['cron'] : []), ...summary.top.map((entry) => entry.key)])];
}

/** The server has never called the cron jobs, e.g. in a new shop: only this is a hint, see CronChecks. */
export function needsCronSetup(summary: Pick<CheckSummary, 'cron'>): boolean {
  return summary.cron === 'hint';
}

export function merge(entries: readonly CheckEntry[], changed: readonly CheckEntry[]): CheckEntry[] {
  return entries.map((entry) => changed.find((item) => item.key === entry.key) ?? entry);
}

export interface PageLink {
  to: RouteLocationRaw;
  right: [resource: string, privilege: string];
}

/** Page on which a finding of a check can be repaired as a whole. */
const PAGES: Record<string, PageLink> = {
  requirements: { to: { name: 'system-info' }, right: ['systeminfo', 'read'] },
  clock: { to: { name: 'system-info' }, right: ['systeminfo', 'read'] },
  'upload-post': { to: { name: 'system-info' }, right: ['systeminfo', 'read'] },
  'paths-writable': { to: { name: 'system-info', query: { tab: 'paths' } }, right: ['systeminfo', 'read'] },
  'http-cache': { to: { name: 'performance-settings' }, right: ['performance', 'read'] },
  'cache-server': { to: { name: 'performance-settings' }, right: ['performance', 'read'] },
  'tax-division': { to: { name: 'settings-form', params: { name: 'Frontend79' } }, right: ['config', 'read'] },
  'maintenance-mode': { to: { name: 'settings-form', params: { name: 'Service' } }, right: ['config', 'read'] },
  'webserver-paths': { to: { name: 'system-info' }, right: ['systeminfo', 'read'] },
  'cron-url': { to: { name: 'settings-form', params: { name: 'CronSecurity' } }, right: ['config', 'read'] },
  'rest-api-digest': { to: { name: 'settings-form', params: { name: 'Auth' } }, right: ['config', 'read'] },
  'article-gpsr': { to: { name: 'gpsr' }, right: ['article', 'read'] },
  'category-index': { to: { name: 'maintenance-runs' }, right: ['performance', 'read'] },
  'support-php': { to: { name: 'system-info', query: { tab: 'libraries' } }, right: ['systeminfo', 'read'] },
  'support-database': { to: { name: 'system-info', query: { tab: 'libraries' } }, right: ['systeminfo', 'read'] },
  plugins: { to: { name: 'plugins' }, right: ['pluginmanager', 'read'] },
  'plugin-controllers': { to: { name: 'plugins' }, right: ['pluginmanager', 'read'] },
  'extensions-off': { to: { name: 'plugins' }, right: ['pluginmanager', 'read'] },
  'article-variant-image': { to: { name: 'missing-images', query: { tab: 'variants' } }, right: ['article', 'read'] },
  'article-image-file': { to: { name: 'missing-images', query: { tab: 'originals' } }, right: ['article', 'read'] },
  cron: { to: { name: 'cronjobs' }, right: ['config', 'read'] },
  'webhooks-disabled': { to: { name: 'webhooks', query: { 'f.active': 'false' } }, right: ['webhooks', 'read'] },
};

export function pageOf(key: string): PageLink | undefined {
  return PAGES[key];
}

const RECORDS: Record<RecordType, [route: string, resource: string, privilege: string]> = {
  article: ['article', 'article', 'read'],
  variant: ['article', 'article', 'read'],
  category: ['category', 'category', 'read'],
  product_stream: ['product-stream', 'productstream', 'read'],
  shipping_method: ['shipping-method', 'shipping', 'read'],
  country: ['country', 'config', 'read'],
  payment_method: ['payment-method', 'payment', 'read'],
  shop: ['shop', 'config', 'read'],
  currency: ['currency', 'config', 'read'],
  customer: ['customer', 'customer', 'read'],
  order: ['order', 'order', 'read'],
  user: ['user', 'usermanager', 'read'],
  integration_token: ['integration-tokens', 'usermanager', 'read'],
  cronjob: ['cronjob', 'config', 'read'],
  mail_template: ['mail-template', 'mail', 'read'],
  document_type: ['document-type', 'config', 'read'],
  newsletter: ['newsletter', 'newslettermanager', 'read'],
  product_export: ['product-export', 'productfeed', 'read'],
  emotion: ['emotion-designer', 'emotion', 'read'],
  shop_page: ['shop-page', 'site', 'read'],
  snippet: ['snippets', 'snippet', 'read'],
  setting: ['settings-form', 'config', 'read'],
  content_type: ['content-type', 'contenttypemanager', 'read'],
};

function recordRoute(name: string, record: CheckRecord): RouteLocationRaw {
  switch (record.type) {
    case 'integration_token': return { name };
    case 'snippet': return { name, query: { q: record.name ?? '' } };
    case 'content_type':
    case 'setting': return { name, params: { name: record.name ?? '' } };
    default: return { name, params: { id: String(record.id) } };
  }
}

export function recordPage(record: CheckRecord): PageLink {
  const [name, resource, privilege] = RECORDS[record.type];

  return { to: recordRoute(name, record), right: [resource, privilege] };
}
