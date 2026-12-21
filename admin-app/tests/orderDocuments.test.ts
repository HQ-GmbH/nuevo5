// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { documentBody, documentCreateError, documentMailTemplate, documentPreviewQuery, emptyDocumentForm, localDate, refersToInvoice } from '../src/features/orders/orders';

describe('documents (C3b6)', () => {
  it('starts with the date of today on the document', () => {
    expect(localDate(new Date(2026, 0, 5))).toBe('2026-01-05');
    expect(emptyDocumentForm('2026-12-18')).toEqual({ typeId: null, taxFree: false, invoiceNumber: '', displayDate: '2026-12-18', deliveryDate: '', comment: '', voucherId: null });
  });

  it('sends only the filled options', () => {
    const form = { ...emptyDocumentForm('2026-12-18'), typeId: 1 };
    expect(documentBody(form)).toEqual({ typeId: 1, taxFree: false, displayDate: '2026-12-18' });
    expect(documentBody({ ...form, invoiceNumber: ' 20001 ', deliveryDate: '2026-12-20', comment: 'Hallo', voucherId: 3, taxFree: true }, true)).toEqual({
      typeId: 1,
      taxFree: true,
      invoiceNumber: '20001',
      displayDate: '2026-12-18',
      deliveryDate: '2026-12-20',
      comment: 'Hallo',
      voucherId: 3,
      overwrite: true,
    });
    expect(documentBody({ ...form, comment: '   ' })).not.toHaveProperty('comment');
  });

  it('sends the invoice reference only for credit notes and cancellations', () => {
    const form = { ...emptyDocumentForm('2026-12-18'), typeId: 1, invoiceNumber: '20001' };
    expect(documentBody(form, false, 'invoice')).not.toHaveProperty('invoiceNumber');
    expect(documentBody(form, false, 'delivery_note')).not.toHaveProperty('invoiceNumber');
    expect(new URLSearchParams(documentPreviewQuery(form, 'invoice')).has('invoiceNumber')).toBe(false);
    expect(documentBody(form, false, 'cancellation')).toHaveProperty('invoiceNumber', '20001');
    expect(new URLSearchParams(documentPreviewQuery(form, 'credit')).get('invoiceNumber')).toBe('20001');
    expect(refersToInvoice('invoice')).toBe(false);
    expect(refersToInvoice('delivery_note')).toBe(false);
    expect(refersToInvoice(null)).toBe(false);
    expect(refersToInvoice('cancellation')).toBe(true);
    expect(refersToInvoice('credit')).toBe(true);
  });

  it('builds the preview query without voucher', () => {
    const query = new URLSearchParams(documentPreviewQuery({ ...emptyDocumentForm('2026-12-18'), typeId: 4, taxFree: true, voucherId: 2, comment: 'a & b' }));
    expect(query.get('typeId')).toBe('4');
    expect(query.get('taxFree')).toBe('1');
    expect(query.get('comment')).toBe('a & b');
    expect(query.get('displayDate')).toBe('2026-12-18');
    expect(query.has('voucherId')).toBe(false);
    expect(query.has('invoiceNumber')).toBe(false);
  });

  it('asks before a delivery note is created again and explains kept records', () => {
    expect(documentCreateError({ type: 'about:blank', title: 'Conflict', status: 409, code: 'document_exists', documents: ['5'] }))
      .toEqual({ kind: 'confirm', key: 'orderDocument.overwriteText', params: { documents: '5' } });
    expect(documentCreateError({ type: 'about:blank', title: 'Conflict', status: 409, code: 'accounting_document_exists', documents: ['20001', '20002'] }))
      .toEqual({ kind: 'message', key: 'orderDocument.accountingExists', params: { documents: '20001, 20002' } });
    expect(documentCreateError({ type: 'about:blank', title: 'Forbidden', status: 403 }).key).toBe('order.forbidden');
    expect(documentCreateError({ type: 'about:blank', title: 'Unprocessable', status: 422 }).key).toBe('order.invalid');
    expect(documentCreateError(null).key).toBe('orderDocument.createFailed');
  });

  it('uses the mail template of the document type if the shop has it', () => {
    const templates = [{ name: 'sORDERDOCUMENTS' }, { name: 'document_invoice' }];
    expect(documentMailTemplate('invoice', templates)).toBe('document_invoice');
    expect(documentMailTemplate('credit', templates)).toBeNull();
    expect(documentMailTemplate(null, templates)).toBeNull();
  });
});
