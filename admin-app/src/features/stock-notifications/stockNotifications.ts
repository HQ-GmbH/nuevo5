// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Availability notifications without Vue.
import type { StockNotificationOverview, StockNotificationState } from '../../api/types/stock-notifications';

export const MAX_RETENTION = 3650;

export const STATE_COLORS: Record<StockNotificationState, string | undefined> = {
  ready: 'success', waiting: undefined, inactive: 'warning', disabled: 'warning', missing: 'error', done: undefined,
};

/** Reason why no mail goes out at all, or null. */
export function cronjobProblem(data: StockNotificationOverview): 'missing' | 'inactive' | 'broken' | null {
  if (data.cronjob === null) {
    return 'missing';
  }
  if (!data.cronjob.active) {
    return 'inactive';
  }

  return ['stuck', 'unclear', 'failed'].includes(data.cronjob.state) ? 'broken' : null;
}

/** Days as typed; null if it is no whole number, so that the API names the field. 0 without automatic deletion. */
export function retentionDays(edit: { active: boolean; days: string | null }): number | null {
  if (!edit.active) {
    return 0;
  }
  const text = String(edit.days ?? '').trim();

  return /^\d{1,5}$/.test(text) && Number(text) > 0 ? Number(text) : null;
}

/** Number and name of the customer in an export. Fields inside a record, not keys of texts. */
export function customerExportColumns(t: (key: string) => string): Array<{ key: string; title: string }> {
  const field = (name: string): string => ['customer', name].join('.');

  return [
    { key: field('number'), title: t('stockNotifications.column.customerNumber') },
    { key: field('name'), title: t('stockNotifications.column.customer') },
  ];
}
