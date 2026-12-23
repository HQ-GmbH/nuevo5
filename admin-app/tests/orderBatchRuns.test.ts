// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { OrderBatchRun, OrderBatchRunItem } from '../src/api/types/orders';
import texts from '../src/features/orders/i18n';
import { batchRunBody, mailOpen, problemCount, runItemOutcome, runPercent, runState } from '../src/features/orders/orderBatchRuns';
import { emptyBatchForm } from '../src/features/orders/orders';

function run(changes: Partial<OrderBatchRun>): OrderBatchRun {
  return {
    id: 1,
    status: 'open',
    userName: 'Demo',
    createdAt: '2026-12-22T10:00:00+01:00',
    finishedAt: null,
    total: 200,
    processed: 50,
    states: { open: 150, done: 50, warning: 0, failed: 0, unclear: 0 },
    mails: { draft: 0, sent: 0, failed: 0, unclear: 0, no_template: 0, nothing_changed: 0 },
    operations: { orderStatus: null, paymentStatus: null, document: null, overwrite: false, mail: false, attachDocument: false, sendMail: false },
    mergeParts: 0,
    background: true,
    backgroundError: null,
    ...changes,
  };
}

function item(changes: Partial<OrderBatchRunItem>): OrderBatchRunItem {
  return { orderId: 1, number: '20001', state: 'done', document: null, documentSkipped: null, mailState: 'none', mailTemplate: null, attachments: [], error: null, errorDetail: null, ...changes };
}

describe('batch runs in the background', () => {
  it('sends the mails only if chosen', () => {
    expect(batchRunBody({ ...emptyBatchForm(), orderStatusId: 5, autoSend: true }, [3])).toEqual({ orderIds: [3], orderStatusId: 5 });
    expect(batchRunBody({ ...emptyBatchForm(), mail: true }, [3])).toEqual({ orderIds: [3], mail: true, sendMail: false });
    expect(batchRunBody({ ...emptyBatchForm(), mail: true, autoSend: true }, [3])).toEqual({ orderIds: [3], mail: true, sendMail: true });
  });

  it('names the state of a run', () => {
    expect(runState(run({}))).toBe('running');
    expect(runState(run({ background: false }))).toBe('paused');
    expect(runState(run({ background: false, backgroundError: 'mail_server' }))).toBe('stopped');
    expect(runState(run({ status: 'done', background: false }))).toBe('done');
    const problems = run({ status: 'done', states: { open: 0, done: 1, warning: 1, failed: 2, unclear: 3 } });
    expect(runState(problems)).toBe('problems');
    expect(problemCount(problems)).toBe(6);
    expect(runState(run({ status: 'cancelled' }))).toBe('cancelled');
    expect(runPercent(run({}))).toBe(25);
    expect(runPercent(run({ processed: 199 }))).toBe(99);
  });

  it('names the result of each order, with a text for every error', () => {
    expect(runItemOutcome(item({ state: 'open' })).key).toBe('orderBatchRuns.waiting');
    expect(runItemOutcome(item({ state: 'open' }), true).key).toBe('orderBatchRuns.notProcessed');
    expect(runItemOutcome(item({ state: 'unclear', error: 'mail_unclear' }), true).key).toBe('orderBatchRuns.error.mail_unclear');
    expect(runItemOutcome(item({}))).toEqual({ key: 'orderBatch.done', params: {} });
    expect(runItemOutcome(item({ document: { id: 1, number: '7' } }))).toEqual({ key: 'orderBatch.documentCreated', params: { number: '7' } });
    expect(runItemOutcome(item({ documentSkipped: 'document_exists' })).key).toBe('orderBatch.skipped.document_exists');
    expect(runItemOutcome(item({ state: 'unclear', error: 'document_unclear', document: { id: 1, number: '0' } })).params).toEqual({ number: '–' });
    expect(runItemOutcome(item({ state: 'failed', error: 'other', errorDetail: 'Broken' }))).toEqual({ key: 'orderBatchRuns.error.failedDetail', params: { detail: 'Broken' } });
    expect(runItemOutcome(item({ state: 'failed', error: 'failed' })).key).toBe('orderBatchRuns.error.failed');
    for (const code of Object.keys(texts.de.orderBatchRuns.error).filter((name) => !name.startsWith('failed'))) {
      expect(runItemOutcome(item({ state: 'failed', error: code })).key).toBe(`orderBatchRuns.error.${code}`);
    }
  });

  it('offers a mail only if it was not sent', () => {
    expect(mailOpen(item({ mailState: 'draft' }))).toBe(true);
    expect(mailOpen(item({ mailState: 'unclear' }))).toBe(true);
    expect(mailOpen(item({ mailState: 'sent' }))).toBe(false);
    expect(mailOpen(item({ mailState: 'draft', state: 'open' }))).toBe(false);
  });
});
