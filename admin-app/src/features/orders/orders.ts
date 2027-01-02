// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Orders (C3b1, C3b2): filter panel of the order list and the form of the order page, as in the Ext JS order module.
import type { Problem } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { OrderAddress, OrderBatchResult, OrderDetail, OrderDocument, OrderDocumentHistory, OrderPosition } from '../../api/types/orders';
import { ADDRESS_TEXT_FIELDS, addressBody, addressState, type AddressEdit } from '../customers/customers';
import { correctionProblem } from './corrections';

export interface OrderFilterState {
  from: string;
  to: string;
  orderStatusId: number | null;
  paymentStatusId: number | null;
  paymentId: number | null;
  dispatchId: number | null;
  shopId: number | null;
  customerGroupKey: string | null;
  partnerId: string | null;
  billingCountryId: number | null;
  shippingCountryId: number | null;
  supplierId: number | null;
  articleNumber: string;
  /** Only orders with a withdrawal: one that still needs an answer, or processed ones */
  withdrawal: 'open' | 'processed' | null;
}

export function emptyOrderFilters(): OrderFilterState {
  return {
    from: '',
    to: '',
    orderStatusId: null,
    paymentStatusId: null,
    paymentId: null,
    dispatchId: null,
    shopId: null,
    customerGroupKey: null,
    partnerId: null,
    billingCountryId: null,
    shippingCountryId: null,
    supplierId: null,
    articleNumber: '',
    withdrawal: null,
  };
}

/** Filters in the address: "?orderStatus=5&paymentStatus=12" and "?openWithdrawal=1", links from the start page. */
export function orderFiltersFromQuery(query: Record<string, unknown>): OrderFilterState {
  const id = (value: unknown): number | null => (typeof value === 'string' && /^\d{1,4}$/.test(value) ? Number.parseInt(value, 10) : null);

  return { ...emptyOrderFilters(), orderStatusId: id(query.orderStatus), paymentStatusId: id(query.paymentStatus), withdrawal: query.openWithdrawal === '1' ? 'open' : null };
}

const DATE = /^(\d{4})-(\d{2})-(\d{2})$/;

/** The day after a date ("2026-02-28" → "2026-03-01"), so that "to" includes the whole day; null if invalid. */
export function nextDay(value: string): string | null {
  const match = DATE.exec(value);
  if (match === null) {
    return null;
  }
  const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]) + 1));

  return date.toISOString().slice(0, 10);
}

/** Filter panel to operator filters of the list schema (GET /v1/orders/schema). */
export function orderOperatorFilters(state: OrderFilterState): Record<string, Record<string, string | number | null>> {
  const filters: Record<string, Record<string, string | number | null>> = {};
  if (DATE.test(state.from)) {
    filters.orderTime = { gte: state.from };
  }
  const to = nextDay(state.to);
  if (to !== null) {
    filters.orderTime = { ...filters.orderTime, lt: to };
  }
  const equal = {
    orderStatusId: state.orderStatusId,
    paymentStatusId: state.paymentStatusId,
    paymentId: state.paymentId,
    dispatchId: state.dispatchId,
    shopId: state.shopId,
    customerGroupKey: state.customerGroupKey,
    partnerId: state.partnerId,
    billingCountryId: state.billingCountryId,
    shippingCountryId: state.shippingCountryId,
    supplierId: state.supplierId,
  };
  for (const [key, value] of Object.entries(equal)) {
    if (value !== null && value !== '') {
      filters[key] = { eq: value };
    }
  }
  const articleNumber = state.articleNumber.trim();
  if (articleNumber !== '') {
    filters.articleNumber = { contains: articleNumber };
  }
  if (state.withdrawal !== null) {
    filters[state.withdrawal === 'open' ? 'openWithdrawal' : 'processedWithdrawal'] = { eq: 'true' };
  }

  return filters;
}

/** Kind of a position (s_order_details.modus and voucher_type) as translation key; unknown kinds fall back to "other". */
export function positionMode(mode: number, voucherType: string | null = null): string {
  if (mode === 2 && voucherType === 'discount') {
    return 'promotion';
  }
  return ['product', 'premium', 'voucher', 'discount', 'surcharge'][mode] ?? 'other';
}

/** Name of the customer of an order: company, then "Lastname, Firstname"; "–" if there is none. */
export function customerName(customer: { company: string | null; firstname: string; lastname: string }): string {
  const name = [customer.lastname, customer.firstname].filter((part) => part.trim() !== '').join(', ');
  const company = customer.company?.trim() ?? '';

  return name !== '' ? name : company !== '' ? company : '–';
}

/** The column "customer" in an export of orders: company and names in columns of their own. */
export function customerExportColumns(t: (key: string) => string): Array<{ key: string; title: string }> {
  return (['company', 'firstname', 'lastname'] as const).map((key) => ({ key: `customer.${key}`, title: t(`customers.${key}`) }));
}

/** The amount in an export of orders: the number, with its currency beside it. */
export function amountExportColumns(t: (key: string) => string): Array<{ key: string; title: string }> {
  return [{ key: 'invoiceAmount', title: t('orders.amount') }, { key: 'currency', title: t('orderList.currency') }];
}

// Order page (C3b2)

/** Fields of the order page that PUT /v1/orders/{id} changes. Amounts as text, as typed. */
export interface OrderEdit {
  clearedDate: string;
  trackingCode: string;
  invoiceShipping: string;
  invoiceShippingNet: string;
  invoiceShippingTaxRate: string;
  comment: string;
  customerComment: string;
  internalComment: string;
}

/** Form state of an order; amounts with the decimal separator of the language of the user ("," or "."). */
export function orderEditState(order: OrderDetail, decimal: ',' | '.' = '.'): OrderEdit {
  const amount = (value: number): string => String(value).replace('.', decimal);

  return {
    clearedDate: order.clearedDate ?? '',
    trackingCode: order.trackingCode,
    invoiceShipping: amount(order.invoiceShipping),
    invoiceShippingNet: amount(order.invoiceShippingNet),
    invoiceShippingTaxRate: order.invoiceShippingTaxRate === null ? '' : amount(order.invoiceShippingTaxRate),
    comment: order.comment,
    customerComment: order.customerComment,
    internalComment: order.internalComment,
  };
}

/** "5,95" or "5.95" as number; null for empty or invalid input. */
export function parseAmount(value: string): number | null {
  const text = value.trim().replace(',', '.');
  if (!/^-?\d+(\.\d+)?$/.test(text)) {
    return null;
  }

  return Number(text);
}

/**
 * Changed fields for PUT /v1/orders/{id}; amounts that cannot be read are sent as they are typed, so the server
 * names the field. Unchanged fields are not sent.
 */
export function orderChanges(original: OrderEdit, edited: OrderEdit): Record<string, string | number | null> {
  const changes: Record<string, string | number | null> = {};
  for (const name of Object.keys(original) as Array<keyof OrderEdit>) {
    if (edited[name] === original[name]) {
      continue;
    }
    if (name === 'invoiceShipping' || name === 'invoiceShippingNet' || name === 'invoiceShippingTaxRate') {
      changes[name] = parseAmount(edited[name]) ?? edited[name];
    } else if (name === 'clearedDate') {
      changes[name] = edited[name] === '' ? null : edited[name];
    } else {
      changes[name] = edited[name];
    }
  }

  return changes;
}

/**
 * Shipping costs after a change of the positions, which can change net amount and tax rate: new values for the fields
 * that are not being edited.
 */
export function withNewShipping(original: OrderEdit, edited: OrderEdit, saved: OrderEdit): [OrderEdit, OrderEdit] {
  const [nextOriginal, nextEdited] = [{ ...original }, { ...edited }];
  for (const name of ['invoiceShipping', 'invoiceShippingNet', 'invoiceShippingTaxRate'] as const) {
    if (edited[name] === original[name]) {
      nextEdited[name] = saved[name];
    }
    nextOriginal[name] = saved[name];
  }

  return [nextOriginal, nextEdited];
}

/** Lines of an address for display; empty parts are left out. */
export function addressLines(address: OrderAddress): string[] {
  return [
    address.company,
    address.department,
    [address.title, address.firstname, address.lastname].filter((part) => part !== null && part.trim() !== '').join(' '),
    address.street,
    address.additionalAddressLine1,
    address.additionalAddressLine2,
    `${address.zipcode} ${address.city}`.trim(),
    [address.state, address.country].filter((part) => part !== null && part !== '').join(', '),
  ].filter((line): line is string => line !== null && line.trim() !== '');
}

/** Decimal separator of a language, e.g. "," for de-DE. */
export function decimalSeparator(locale: string): ',' | '.' {
  return new Intl.NumberFormat(locale).formatToParts(1.5).find((part) => part.type === 'decimal')?.value === ',' ? ',' : '.';
}

/** Body of PUT /orders/{id}/status: only the statuses that differ from the current ones (C3b3). */
export function statusChanges(
  current: { orderStatus: { id: number }; paymentStatus: { id: number } },
  orderStatusId: number,
  paymentStatusId: number,
): { orderStatusId?: number; paymentStatusId?: number } {
  const changes: { orderStatusId?: number; paymentStatusId?: number } = {};
  if (orderStatusId !== current.orderStatus.id) {
    changes.orderStatusId = orderStatusId;
  }
  if (paymentStatusId !== current.paymentStatus.id) {
    changes.paymentStatusId = paymentStatusId;
  }

  return changes;
}

/** Body of POST /orders/{id}/mail: only the body of the chosen format is required, the other is sent if filled. */
export function mailBody(draft: { template: string; subject: string; isHtml: boolean; bodyText: string; bodyHtml: string }, attachments: number[]): Record<string, unknown> {
  const body: Record<string, unknown> = { template: draft.template, subject: draft.subject, isHtml: draft.isHtml, bodyText: draft.bodyText, attachments };
  if (draft.isHtml) {
    body.bodyHtml = draft.bodyHtml;
  }

  return body;
}

/** Editable address of an order (C3b4), in the state of the address form of the customer module. */
export function orderAddressState(address: OrderAddress | null): AddressEdit {
  if (address === null) {
    return addressState(null);
  }
  const fields: Partial<Record<keyof AddressEdit, string | number | null>> = { countryId: address.countryId, stateId: address.stateId };
  for (const name of ADDRESS_TEXT_FIELDS) {
    fields[name] = address[name];
  }

  return addressState(fields);
}

/** Errors of one address ("billingAddress.firstname" → "firstname"), without those of its free text fields. */
export function addressErrors(errors: Record<string, string>, prefix: 'billingAddress' | 'shippingAddress'): { address: Record<string, string>; attributes: Record<string, string> } {
  const address: Record<string, string> = {};
  const attributes: Record<string, string> = {};
  for (const [field, code] of Object.entries(errors)) {
    if (field.startsWith(`${prefix}.attributes.`)) {
      attributes[field.slice(prefix.length + 12)] = code;
    } else if (field.startsWith(`${prefix}.`)) {
      address[field.slice(prefix.length + 1)] = code;
    }
  }

  return { address, attributes };
}

/**
 * Body of an address of an order: always whole (fields not sent are emptied), the shipping address without VAT id;
 * free text fields only if changed.
 */
export function orderAddressBody(address: AddressEdit, attributes: Record<string, FieldValue>, shipping: boolean): Record<string, unknown> {
  const body: Record<string, unknown> = addressBody(address);
  if (shipping) {
    delete body.vatId;
  }
  if (Object.keys(attributes).length > 0) {
    body.attributes = attributes;
  }

  return body;
}

/** Whether two address states differ. */
export function addressChanged(a: AddressEdit, b: AddressEdit): boolean {
  return JSON.stringify(a) !== JSON.stringify(b);
}

/** Form state of a position (C3b5); quantity and price as typed. */
export interface PositionEdit {
  articleNumber: string;
  articleName: string;
  quantity: string;
  price: string;
  taxId: number | null;
  statusId: number | null;
}

export function positionEditState(position: OrderPosition | null, decimal: ',' | '.' = '.'): PositionEdit {
  if (!position) {
    return { articleNumber: '', articleName: '', quantity: '1', price: '', taxId: null, statusId: 0 };
  }

  return {
    articleNumber: position.number,
    articleName: position.name,
    quantity: String(position.quantity),
    price: String(position.price).replace('.', decimal),
    taxId: position.taxId,
    statusId: position.status.id,
  };
}

/**
 * Body of POST /orders/{id}/positions (original null: all fields) or PUT /orders/{id}/positions/{positionId} (only
 * changed fields). Values that cannot be read are sent as typed, so the server names the field.
 */
export function positionBody(original: PositionEdit | null, edited: PositionEdit, attributes: Record<string, FieldValue>): Record<string, unknown> {
  const body: Record<string, unknown> = {};
  for (const name of Object.keys(edited) as Array<keyof PositionEdit>) {
    if (original && original[name] === edited[name]) {
      continue;
    }
    const value = edited[name];
    if (name === 'quantity') {
      const text = edited.quantity.trim();
      body[name] = /^\d+$/.test(text) ? Number(text) : text;
    } else if (name === 'price') {
      body[name] = parseAmount(edited.price) ?? edited.price;
    } else if (value !== null) {
      body[name] = typeof value === 'string' ? value.trim() : value;
    }
  }
  if (Object.keys(attributes).length > 0) {
    body.attributes = attributes;
  }

  return body;
}

/**
 * Message key and parameters for a failed deletion of an order. Orders with invoices, credit notes, cancellations or
 * other accounting documents are kept by the API (409, code "accounting_documents"; GoBD). While a document is being
 * created for the order, it waits and then gives up (409, code "order_busy").
 */
export function orderDeleteError(problem: Problem | null): { key: string; params: Record<string, string> } {
  if (problem?.status === 409 && problem.code === 'accounting_documents') {
    return { key: 'orderList.keptForAccounting', params: { documents: (problem.documents ?? []).join(', ') } };
  }
  if (problem?.status === 409 && problem.code === 'order_busy') {
    return { key: 'orderList.busy', params: {} };
  }
  if (problem?.status === 403) {
    return { key: 'orderList.deleteForbidden', params: {} };
  }
  if (problem?.status === 404) {
    return { key: 'orderList.gone', params: {} };
  }
  return { key: 'orderList.deleteFailed', params: {} };
}

// Documents (C3b6)

/** Form state of the document form of the order page, as the tab "Documents" of the Ext JS order module. */
export interface DocumentForm {
  typeId: number | null;
  taxFree: boolean;
  invoiceNumber: string;
  displayDate: string;
  deliveryDate: string;
  comment: string;
  voucherId: number | null;
}

/** Empty form; the date on the document defaults to today, as there. */
export function emptyDocumentForm(today: string): DocumentForm {
  return { typeId: null, taxFree: false, invoiceNumber: '', displayDate: today, deliveryDate: '', comment: '', voucherId: null };
}

/** Today as YYYY-MM-DD in the local time of the browser. */
export function localDate(date: Date = new Date()): string {
  const pad = (value: number): string => String(value).padStart(2, '0');

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * True if documents of the type refer to an invoice of the order ("bid" of the core): credit note (optional) and
 * cancellation. The own number of every document comes from its number range, never from the form.
 */
export function refersToInvoice(typeKey: string | null | undefined): boolean {
  return typeKey === 'credit' || typeKey === 'cancellation';
}

type HistoryEntry = OrderDocumentHistory['items'][number];
type Translate = (key: string, params?: Record<string, unknown>) => string;

/** What happened to a document, with the export or the file it was about. */
export function historyAction(entry: Pick<HistoryEntry, 'action' | 'reference'>, t: Translate): string {
  const action = t(`orderDocument.history.actions.${entry.action}`);
  if (entry.reference === '') {
    return action;
  }
  return t('orderDocument.history.withReference', { action, reference: entry.reference === 'xml' ? t('orderDocument.history.eInvoice') : entry.reference });
}

/** Name of the user; for others also what they are, without a name only that. */
export function historyActor(entry: Pick<HistoryEntry, 'origin' | 'userName'>, t: Translate): string {
  const origin = t(`orderDocument.history.origins.${entry.origin}`);
  if (entry.userName === '') {
    return origin;
  }
  return entry.origin === 'user' ? entry.userName : t('orderDocument.history.withOrigin', { name: entry.userName, origin });
}

/** Numbers of the documents whose file is in the state, with their type; empty if there is none. */
export function documentsInState(history: OrderDocumentHistory | null, documents: OrderDocument[], state: OrderDocumentHistory['files'][number]['state']): string {
  const ids = (history?.files ?? []).filter((file) => file.state === state).map((file) => file.documentId);
  return documents.filter((document) => ids.includes(document.id)).map((document) => `${document.type.name} ${document.number}`).join(', ');
}

/** Numbers of the document form (GET /orders/{id}/documents/numbers). */
export interface DocumentNumbers {
  types: Array<{ id: number; nextNumber: string | null; kept: boolean }>;
  invoices: Array<{ id: number; number: string; date: string }>;
}

/**
 * Body of POST /orders/{id}/documents: empty fields are left out, so the server uses its defaults. With the key of the
 * type, the invoice reference is only sent for types that refer to an invoice (refersToInvoice).
 */
export function documentBody(form: DocumentForm, overwrite = false, typeKey: string | null = null): Record<string, unknown> {
  const body: Record<string, unknown> = { typeId: form.typeId, taxFree: form.taxFree };
  const texts = { invoiceNumber: typeKey !== null && !refersToInvoice(typeKey) ? '' : form.invoiceNumber.trim(), displayDate: form.displayDate, deliveryDate: form.deliveryDate, comment: form.comment };
  for (const [name, value] of Object.entries(texts)) {
    if (value.trim() !== '') {
      body[name] = value;
    }
  }
  if (form.voucherId !== null) {
    body.voucherId = form.voucherId;
  }
  if (overwrite) {
    body.overwrite = true;
  }

  return body;
}

/** Query of GET /orders/{id}/documents/preview: the options of the form without voucher. */
export function documentPreviewQuery(form: DocumentForm, typeKey: string | null = null): string {
  const query = new URLSearchParams();
  query.set('typeId', String(form.typeId ?? ''));
  query.set('taxFree', form.taxFree ? '1' : '0');
  const body = documentBody(form, false, typeKey);
  for (const name of ['invoiceNumber', 'displayDate', 'deliveryDate', 'comment']) {
    if (typeof body[name] === 'string') {
      query.set(name, body[name] as string);
    }
  }

  return query.toString();
}

/**
 * What to do with a failed creation: ask before overwriting a delivery note, explain that accounting documents are
 * kept, or show a message.
 */
export function documentCreateError(problem: Problem | null, typeKey: string | null = null): { kind: 'confirm' | 'message'; key: string; params: Record<string, string> } {
  const documents = (problem?.documents ?? []).join(', ');
  if (problem?.status === 409 && problem.code === 'document_exists') {
    return { kind: 'confirm', key: 'orderDocument.overwriteText', params: { documents } };
  }
  if (problem?.status === 409 && problem.code === 'accounting_document_exists') {
    return { kind: 'message', key: refersToInvoice(typeKey) ? 'orderDocument.correctionExists' : 'orderDocument.accountingExists', params: { documents } };
  }
  if (problem?.status === 403) {
    return { kind: 'message', key: 'order.forbidden', params: {} };
  }
  if (problem?.code?.startsWith('correction_')) {
    return { kind: 'message', key: correctionProblem(problem), params: {} };
  }
  if (problem?.status === 422) {
    return { kind: 'message', key: 'order.invalid', params: {} };
  }
  return { kind: 'message', key: 'orderDocument.createFailed', params: {} };
}

/** Mail template for sending a document: the template of its type ("document_<key>") if the shop has it. */
export function documentMailTemplate(typeKey: string | null, templates: Array<{ name: string }>): string | null {
  if (typeKey === null) {
    return null;
  }
  const name = `document_${typeKey}`;

  return templates.some((template) => template.name === name) ? name : null;
}

// Batch processing and cancelled orders (C3b7)

/** Form state of the batch dialog, as the batch window of the Ext JS order module. */
export interface BatchForm {
  orderStatusId: number | null;
  paymentStatusId: number | null;
  documentTypeId: number | null;
  /** Create delivery notes again; accounting documents are always kept. */
  overwrite: boolean;
  /** Prepare the mail of each order (status mail, else the template of the document type). */
  mail: boolean;
  /** Send the prepared mails without showing them. */
  autoSend: boolean;
  attachDocument: boolean;
  /** Offer one PDF of the documents of all processed orders at the end. */
  merge: boolean;
}

export function emptyBatchForm(): BatchForm {
  return { orderStatusId: null, paymentStatusId: null, documentTypeId: null, overwrite: false, mail: false, autoSend: false, attachDocument: false, merge: false };
}

/** Whether the form asks for anything; the API answers 400 otherwise. */
export function batchHasWork(form: BatchForm): boolean {
  return form.orderStatusId !== null || form.paymentStatusId !== null || form.documentTypeId !== null || form.mail;
}

/** Body of POST /orders/batch for some orders. */
export function batchBody(form: BatchForm, orderIds: number[]): Record<string, unknown> {
  const body: Record<string, unknown> = { orderIds };
  if (form.orderStatusId !== null) {
    body.orderStatusId = form.orderStatusId;
  }
  if (form.paymentStatusId !== null) {
    body.paymentStatusId = form.paymentStatusId;
  }
  if (form.documentTypeId !== null) {
    body.document = { typeId: form.documentTypeId, overwrite: form.overwrite };
    body.attachDocument = form.mail && form.attachDocument;
  }
  if (form.mail) {
    body.mail = true;
  }

  return body;
}

/** The ids in groups of the given size, one request each, so the dialog can show the progress and stop. */
export function batchChunks(ids: number[], size = 1): number[][] {
  const chunks: number[][] = [];
  for (let start = 0; start < ids.length; start += size) {
    chunks.push(ids.slice(start, start + size));
  }
  return chunks;
}

/** State of the mail of one order in the batch. */
export type BatchMailState = 'none' | 'nothing_changed' | 'draft' | 'sent' | 'failed';

/** State of the mail right after the order was processed. */
export function batchMailState(item: OrderBatchResult): BatchMailState {
  if (item.mail !== null) {
    return 'draft';
  }
  return item.mailSkipped ?? (item.mailError ? 'failed' : 'none');
}

/** Message key and parameters for the outcome of one order in the batch. */
export function batchOutcome(item: OrderBatchResult): { key: string; params: Record<string, string> } {
  if (item.error !== null) {
    const known = ['not_found', 'invoice_missing'];
    return { key: `orderBatch.error.${item.error.code !== null && known.includes(item.error.code) ? item.error.code : 'failed'}`, params: { detail: item.error.detail ?? '' } };
  }
  if (item.document !== null) {
    return { key: 'orderBatch.documentCreated', params: { number: item.document.number } };
  }
  if (item.documentSkipped !== null) {
    return { key: `orderBatch.skipped.${item.documentSkipped}`, params: {} };
  }
  return { key: 'orderBatch.done', params: {} };
}

/**
 * Document of the HTML preview of a mail, shown in an iframe with an empty sandbox (no scripts, no forms, own origin).
 * Its own policy also keeps it from loading anything, e.g. tracking images of a template; inline styles and embedded
 * images stay.
 */
export function mailPreviewDocument(html: string): string {
  return `<meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'">${html}`;
}
