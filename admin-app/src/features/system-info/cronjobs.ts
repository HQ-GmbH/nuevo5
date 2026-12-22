// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Names, intervals and states of cron jobs, without Vue.
import type { CronjobState } from '../../api/types/system-info';

const PREFIX = /^Shopware_CronJob_/i;

/** "article_stock" and "Shopware_CronJob_ArticleStock" are the same job: "articlestock". */
export function actionKey(action: string): string {
  return action.replace(PREFIX, '').replace(/_/g, '').toLowerCase();
}

export type IntervalUnit = 'days' | 'hours' | 'minutes' | 'seconds';

const UNITS: ReadonlyArray<[IntervalUnit, number]> = [['days', 86400], ['hours', 3600], ['minutes', 60], ['seconds', 1]];

/** Largest unit that gives a whole number: 7200 is 2 hours, 90 is 90 seconds. */
export function splitInterval(seconds: number): { amount: number; unit: IntervalUnit } {
  const [unit, size] = UNITS.find(([, length]) => seconds > 0 && seconds % length === 0) ?? ['minutes', 60];

  return { amount: seconds / size, unit };
}

/** Seconds of an input; null if it is no whole number of seconds from 1. */
export function joinInterval(amount: unknown, unit: IntervalUnit): number | null {
  const text = String(amount ?? '').trim();
  if (!/^\d{1,9}$/.test(text)) {
    return null;
  }
  const seconds = Number(text) * (UNITS.find(([name]) => name === unit)?.[1] ?? 1);

  return seconds > 0 ? seconds : null;
}

export function stateColor(state: CronjobState): string | undefined {
  return {
    failed: 'error', stuck: 'error', unclear: 'warning', running: 'primary', due: undefined, waiting: 'success', inactive: undefined,
  }[state];
}

/** Local time for an input of type datetime-local, "" for none. */
export function toInput(value: string | null): string {
  const date = value === null ? null : new Date(value);
  if (date === null || Number.isNaN(date.getTime())) {
    return '';
  }
  const pad = (number: number, length = 2): string => String(number).padStart(length, '0');

  return `${pad(date.getFullYear(), 4)}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** The local time of the input with its zone: server and browser may be in different ones. */
export function fromInput(value: string): string | null {
  const date = new Date(value);

  return value === '' || Number.isNaN(date.getTime()) ? null : date.toISOString();
}
