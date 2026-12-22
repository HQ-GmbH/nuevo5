// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
//
// Batch processing of orders as a run in the background: states and texts of the runs and their orders.
import type { OrderBatchRun, OrderBatchRunItem } from '../../api/types/orders';
import { batchBody, type BatchForm } from './orders';

/** From this number of orders on, the dialog suggests the background. */
export const BACKGROUND_FROM = 11;

/** Orders per run (server: OrderBatchRunController::MAX_ORDERS). */
export const MAX_RUN_ORDERS = 5000;

/** States of orders a person has to look at. */
export const PROBLEM_STATES: ReadonlyArray<OrderBatchRunItem['state']> = ['warning', 'failed', 'unclear'];

/** Body of POST /orders/batch/runs. */
export function batchRunBody(form: BatchForm, orderIds: number[]): Record<string, unknown> {
  const body = batchBody(form, orderIds);
  if (form.mail) {
    body.sendMail = form.autoSend;
  }
  return body;
}

export type RunState = 'running' | 'paused' | 'stopped' | 'done' | 'problems' | 'cancelled';

/** State of a run for people: "stopped" by the worker with a reason, "paused" by hand. */
export function runState(run: OrderBatchRun): RunState {
  if (run.status === 'cancelled') {
    return 'cancelled';
  }
  if (run.status === 'done') {
    return problemCount(run) > 0 ? 'problems' : 'done';
  }
  if (run.background) {
    return 'running';
  }
  return run.backgroundError === null ? 'paused' : 'stopped';
}

export function problemCount(run: OrderBatchRun): number {
  return PROBLEM_STATES.reduce((sum, state) => sum + run.states[state], 0);
}

export function runPercent(run: OrderBatchRun): number {
  return run.total === 0 ? 100 : Math.floor((run.processed / run.total) * 100);
}

const ERRORS = ['not_found', 'invoice_missing', 'order_busy', 'status_changed', 'document_unclear', 'mail_failed', 'mail_error', 'mail_unclear', 'interrupted'];

/** Message key and parameters for the result of one order of a run; an ended run works on no more orders. */
export function runItemOutcome(item: OrderBatchRunItem, ended = false): { key: string; params: Record<string, string> } {
  if (item.state === 'open') {
    return { key: ended ? 'orderBatchRuns.notProcessed' : 'orderBatchRuns.waiting', params: {} };
  }
  if (item.error !== null) {
    const number = item.document?.number ?? '';
    return ERRORS.includes(item.error)
      ? { key: `orderBatchRuns.error.${item.error}`, params: { number: number === '' || number === '0' ? '–' : number } }
      : { key: item.errorDetail ? 'orderBatchRuns.error.failedDetail' : 'orderBatchRuns.error.failed', params: { detail: item.errorDetail ?? '' } };
  }
  if (item.document !== null) {
    return { key: 'orderBatch.documentCreated', params: { number: item.document.number } };
  }
  if (item.documentSkipped !== null) {
    return { key: `orderBatch.skipped.${item.documentSkipped}`, params: {} };
  }
  return { key: 'orderBatch.done', params: {} };
}

/** Whether the mail of an order can still be shown and sent by hand. */
export function mailOpen(item: OrderBatchRunItem): boolean {
  return item.state !== 'open' && ['draft', 'failed', 'unclear'].includes(item.mailState);
}
