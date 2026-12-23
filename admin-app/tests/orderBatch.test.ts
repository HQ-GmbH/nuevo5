// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { OrderBatchResult } from '../src/api/types/orders';
import { convertError } from '../src/features/cancelled-orders/cancelledOrders';
import { batchBody, batchChunks, batchHasWork, batchMailState, batchOutcome, emptyBatchForm } from '../src/features/orders/orders';

function result(changes: Partial<OrderBatchResult>): OrderBatchResult {
  return {
    id: 1,
    number: '20001',
    ok: true,
    orderStatus: { id: 0, name: 'Offen' },
    paymentStatus: { id: 17, name: 'Offen' },
    document: null,
    documentSkipped: null,
    mail: null,
    mailSkipped: null,
    mailError: false,
    attachments: [],
    error: null,
    ...changes,
  };
}

describe('batch processing (C3b7)', () => {
  it('needs something to do', () => {
    expect(batchHasWork(emptyBatchForm())).toBe(false);
    expect(batchHasWork({ ...emptyBatchForm(), paymentStatusId: 12 })).toBe(true);
    expect(batchHasWork({ ...emptyBatchForm(), mail: true })).toBe(true);
  });

  it('sends only the chosen steps', () => {
    expect(batchBody({ ...emptyBatchForm(), orderStatusId: 5 }, [3])).toEqual({ orderIds: [3], orderStatusId: 5 });
    expect(batchBody({ ...emptyBatchForm(), documentTypeId: 2, overwrite: true, attachDocument: true }, [3, 4])).toEqual({
      orderIds: [3, 4],
      document: { typeId: 2, overwrite: true },
      attachDocument: false,
    });
    expect(batchBody({ ...emptyBatchForm(), documentTypeId: 1, mail: true, attachDocument: true, autoSend: true, merge: true }, [3])).toEqual({
      orderIds: [3],
      document: { typeId: 1, overwrite: false },
      attachDocument: true,
      mail: true,
    });
  });

  it('works in steps', () => {
    expect(batchChunks([1, 2, 3])).toEqual([[1], [2], [3]]);
    expect(batchChunks([1, 2, 3], 2)).toEqual([[1, 2], [3]]);
    expect(batchChunks([])).toEqual([]);
  });

  it('says why there is no mail', () => {
    expect(batchMailState(result({}))).toBe('none');
    expect(batchMailState(result({ mailError: true }))).toBe('failed');
    expect(batchMailState(result({ mailSkipped: 'nothing_changed' }))).toBe('nothing_changed');
  });

  it('names the outcome of each order', () => {
    expect(batchOutcome(result({}))).toEqual({ key: 'orderBatch.done', params: {} });
    expect(batchOutcome(result({ document: { id: 9, number: '20005' } }))).toEqual({ key: 'orderBatch.documentCreated', params: { number: '20005' } });
    expect(batchOutcome(result({ documentSkipped: 'accounting_document_exists' }))).toEqual({ key: 'orderBatch.skipped.accounting_document_exists', params: {} });
    expect(batchOutcome(result({ ok: false, error: { status: 422, code: 'invoice_missing', detail: 'x' } })).key).toBe('orderBatch.error.invoice_missing');
    expect(batchOutcome(result({ ok: false, error: { status: 500, code: 'failed', detail: 'Broken' } }))).toEqual({ key: 'orderBatch.error.failed', params: { detail: 'Broken' } });
    expect(batchOutcome(result({ ok: false, error: { status: 409, code: 'other', detail: null } })).key).toBe('orderBatch.error.failed');
  });
});

describe('cancelled orders (C3b7)', () => {
  it('explains why converting failed', () => {
    expect(convertError({ type: 'about:blank', title: 'Conflict', status: 409, code: 'not_enough_stock', numbers: ['SW1', 'SW2'] })).toEqual({ key: 'cancelledOrders.notEnoughStock', params: { numbers: 'SW1, SW2' } });
    expect(convertError({ type: 'about:blank', title: 'Conflict', status: 409, code: 'customer_missing' }).key).toBe('cancelledOrders.customerMissing');
    expect(convertError({ type: 'about:blank', title: 'Forbidden', status: 403 }).key).toBe('cancelledOrders.forbidden');
    expect(convertError({ type: 'about:blank', title: 'Not Found', status: 404 }).key).toBe('cancelledOrders.gone');
    expect(convertError(null).key).toBe('cancelledOrders.convertFailed');
  });
});
