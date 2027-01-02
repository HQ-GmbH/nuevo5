// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AttributeField, FieldValue } from './common';
import type { AddressFormOptions } from './customers';

// Orders (C3b1)

/** Row of the order list (GET /v1/orders). */
export interface OrderListItem {
  id: number;
  number: string;
  orderTime: string | null;
  invoiceAmount: number;
  currency: string;
  transactionId: string | null;
  payment: { id: number; name: string } | null;
  dispatch: { id: number; name: string } | null;
  shop: { id: number; name: string } | null;
  /** Empty texts are null; name and company from the billing address of the order. */
  customer: { id: number; deleted: boolean; number: string | null; email: string | null; company: string | null; firstname: string; lastname: string };
  orderStatus: { id: number; name: string };
  paymentStatus: { id: number; name: string };
  comment: string | null;
  customerComment: string | null;
  internalComment: string | null;
  /** For PUT /v1/orders/{id}/status (C3b3). */
  changed: string | null;
}

/** Choices of the filter panel (GET /v1/orders/filter-options). */
export interface OrderFilterOptions {
  orderStates: Array<{ id: number; name: string }>;
  paymentStates: Array<{ id: number; name: string }>;
  payments: Array<{ id: number; name: string; active: boolean }>;
  dispatches: Array<{ id: number; name: string; active: boolean }>;
  shops: Array<{ id: number; name: string }>;
  countries: Array<{ id: number; name: string }>;
  customerGroups: Array<{ key: string; name: string }>;
  suppliers: Array<{ id: number; name: string }>;
  partners: Array<{ id: string; name: string }>;
}

/** Position of an order (GET /v1/orders/{id}/positions). */
export interface OrderPosition {
  id: number;
  articleId: number | null;
  variantId: number | null;
  number: string;
  name: string;
  quantity: number;
  price: number;
  total: number;
  taxId: number | null;
  taxRate: number;
  mode: number;
  /** Type stored with the order for a discount or voucher code (mode 2). */
  voucherType: 'discount' | null;
  status: { id: number; name: string };
  inStock: number | null;
  attributes: Record<string, FieldValue>;
}

/** Answer of GET /v1/orders/position-options (C3b5). */
export interface OrderPositionOptions {
  statuses: Array<{ id: number; name: string }>;
  taxes: Array<{ id: number; name: string; rate: number }>;
  attributes: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
}

/** Variant of GET /v1/orders/{id}/product-search (C3b5). */
export interface OrderProduct {
  variantId: number;
  articleId: number;
  number: string;
  name: string;
  supplier: string | null;
  active: boolean;
  inStock: number;
  taxId: number;
  taxRate: number;
  price: number | null;
}

/** Shipping costs of an order with one tax rate. */
export interface ShippingTax {
  taxRate: number;
  gross: number;
  net: number;
  tax: number;
}

/** Answer of adding, changing and deleting positions (C3b5). */
export interface OrderPositionsResult {
  items: OrderPosition[];
  order: { changed: string | null; invoiceAmount: number; invoiceAmountNet: number; invoiceShipping: number; invoiceShippingNet: number; invoiceShippingTaxRate: number | null; proportionalTaxCalculation: boolean; shippingTaxes: ShippingTax[] };
  id?: number;
}

/** Document of an order (GET /v1/orders/{id}/documents). */
export interface OrderDocument {
  id: number;
  date: string;
  /** key: invoice, delivery_note, credit, cancellation or a custom key; null if the type was deleted. */
  type: { id: number; key: string | null; name: string };
  number: string;
  amount: number;
  /** Accounting document (all but delivery notes): kept as created, never deleted (C3b6). */
  accounting: boolean;
  /** Invoice that a credit note or cancellation refers to; empty for older documents. */
  referenceNumber: string;
  /** What can still be cancelled or credited of an invoice; null for other types and if it is not known. */
  openAmount: number | null;
}

/** Position of an invoice in the dialog for cancellations and credit notes. Goods count by quantity, the rest by amount. */
export interface CorrectionPosition {
  position: number;
  kind: 'product' | 'discount' | 'surcharge' | 'shipping';
  number: string;
  name: string;
  taxRate: number;
  quantity: number;
  unitPrice: number;
  amount: number;
  openQuantity: number;
  openAmount: number;
}

export interface CorrectionInvoice {
  id: number;
  number: string;
  date: string;
  amount: number;
  currency: string | null;
  /** Amounts of the positions are net amounts. */
  net: boolean;
  /** Older invoice: positions taken from the order, which still has the same amount. */
  derived: boolean;
  /** Why only the whole invoice can be corrected. */
  problem: 'positions_unknown' | 'positions_changed' | 'corrections_changed' | 'whole_only' | null;
  open: boolean;
  openAmount: number | null;
  state: string;
  corrections: Array<{ id: number; number: string; typeKey: string; date: string }>;
  positions: CorrectionPosition[];
}

/** Answer of GET /v1/orders/{id}/corrections. */
export interface CorrectionOverview {
  invoices: CorrectionInvoice[];
  /** Withdrawals that are not processed yet, with the quantities of the positions of each invoice. */
  withdrawals: Array<{ id: number; receivedAt: string; scope: string; everything: boolean; invoices: Array<{ invoiceId: number; positions: Array<{ position: number; quantity: number }> }> }>;
  types: Array<{ id: number; key: string; name: string; nextNumber: string | null }>;
}

/** Answer of POST /v1/orders/{id}/corrections/proposal. */
export interface CorrectionProposal {
  positions: Array<{ position: number; quantity: number; amount: number }>;
  net: number;
  gross: number;
  taxes: Array<{ rate: number; net: number; tax: number }>;
  left: number;
}

/** Answer of GET /v1/orders/{id}/documents/history. */
export interface OrderDocumentHistory {
  items: Array<{
    id: number;
    documentId: number;
    number: string;
    typeId: number;
    typeName: string;
    action: 'created' | 'recreated' | 'sent' | 'downloaded' | 'exported' | 'deleted';
    origin: 'user' | 'token' | 'plugin' | 'shop' | 'console';
    userName: string;
    /** Export that contains the document, or "xml" for the file of the e-invoice. */
    reference: string;
    createdAt: string;
  }>;
  files: Array<{ documentId: number; state: 'ok' | 'changed' | 'missing' | 'unknown' }>;
}

/** Answer of GET /v1/orders/document-options (C3b6). */
export interface OrderDocumentOptions {
  types: Array<{ id: number; key: string; name: string; accounting: boolean }>;
  vouchers: Array<{ id: number; description: string; code: string; value: number; percental: boolean; minimumCharge: number }>;
}

/** Address of an order (billing or shipping), as stored with the order. */
export interface OrderAddress {
  company: string | null;
  department: string | null;
  salutation: string | null;
  title: string | null;
  firstname: string;
  lastname: string;
  street: string;
  additionalAddressLine1: string | null;
  additionalAddressLine2: string | null;
  zipcode: string;
  city: string;
  state: string | null;
  country: string | null;
  phone: string | null;
  vatId: string | null;
  /** Since C3b4. */
  countryId: number | null;
  stateId: number | null;
  attributes: Record<string, FieldValue>;
}

/** GET /v1/orders/form-options (C3b4). */
export interface OrderFormOptions extends AddressFormOptions {
  attributes: {
    billingAddress: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
    shippingAddress: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
  };
}

/** An order (GET /v1/orders/{id}, C3b2). */
export interface OrderDetail {
  id: number;
  number: string;
  orderTime: string | null;
  changed: string | null;
  invoiceAmount: number;
  invoiceAmountNet: number;
  invoiceShipping: number;
  invoiceShippingNet: number;
  invoiceShippingTaxRate: number | null;
  proportionalTaxCalculation: boolean;
  /** Empty for orders from before the lines were stored. */
  shippingTaxes: ShippingTax[];
  currency: string;
  currencyFactor: number;
  net: boolean;
  taxFree: boolean;
  transactionId: string | null;
  clearedDate: string | null;
  trackingCode: string;
  comment: string;
  customerComment: string;
  internalComment: string;
  referer: string | null;
  remoteAddress: string | null;
  deviceType: string | null;
  partnerId: string | null;
  shop: { id: number; name: string } | null;
  languageShop: { id: number; name: string } | null;
  payment: { id: number; name: string } | null;
  dispatch: { id: number; name: string } | null;
  orderStatus: { id: number; name: string };
  paymentStatus: { id: number; name: string };
  customer: { id: number; deleted: boolean; number: string | null; email: string | null; customerGroup: { key: string; name: string } | null };
  billingAddress: OrderAddress | null;
  shippingAddress: OrderAddress | null;
  attributes: Record<string, FieldValue>;
}

/** Change of order or payment status (GET /v1/orders/{id}/history). */
export interface OrderHistoryEntry {
  id: number;
  date: string | null;
  user: string | null;
  previousOrderStatus: { id: number; name: string } | null;
  orderStatus: { id: number; name: string } | null;
  previousPaymentStatus: { id: number; name: string } | null;
  paymentStatus: { id: number; name: string } | null;
  comment: string | null;
}

/** Draft of a mail for an order (GET /v1/orders/{id}/mail, C3b3). */
export interface OrderMailDraft {
  template: string;
  to: string;
  from: string;
  subject: string;
  bodyText: string;
  bodyHtml: string;
  isHtml: boolean;
}

/** Answer of PUT /v1/orders/{id}/status (C3b3). */
export interface OrderStatusResult {
  changed: string | null;
  orderStatus: { id: number; name: string };
  paymentStatus: { id: number; name: string };
  mail: OrderMailDraft | null;
  mailError: boolean;
}

// Batch processing and cancelled orders (C3b7)

/** Result of one order of POST /v1/orders/batch. */
export interface OrderBatchResult {
  id: number;
  number: string | null;
  ok: boolean;
  orderStatus: { id: number; name: string } | null;
  paymentStatus: { id: number; name: string } | null;
  document: { id: number; number: string } | null;
  documentSkipped: 'accounting_document_exists' | 'document_exists' | null;
  mail: OrderMailDraft | null;
  /** The order had the status already and got no document */
  mailSkipped: 'nothing_changed' | null;
  mailError: boolean;
  attachments: number[];
  error: { status: number; code: string | null; detail: string | null } | null;
}

/** Run of the batch processing in the background (/v1/orders/batch/runs). */
export interface OrderBatchRun {
  id: number;
  status: 'open' | 'done' | 'cancelled';
  userName: string;
  createdAt: string;
  finishedAt: string | null;
  total: number;
  processed: number;
  states: Record<OrderBatchRunItem['state'], number>;
  mails: { draft: number; sent: number; failed: number; unclear: number; no_template: number; nothing_changed: number };
  operations: {
    orderStatus: { id: number; name: string } | null;
    paymentStatus: { id: number; name: string } | null;
    document: { id: number; name: string } | null;
    overwrite: boolean;
    mail: boolean;
    attachDocument: boolean;
    sendMail: boolean;
  };
  /** Parts of the merged PDF (200 orders each) */
  mergeParts: number;
  background: boolean;
  backgroundError: string | null;
}

/** Result of one order of a run. */
export interface OrderBatchRunItem {
  orderId: number;
  number: string | null;
  /** "warning": done, only the mail was not sent; "unclear": interrupted, a person has to look */
  state: 'open' | 'done' | 'warning' | 'failed' | 'unclear';
  document: { id: number; number: string } | null;
  documentSkipped: 'accounting_document_exists' | 'document_exists' | null;
  mailState: 'none' | 'no_template' | 'nothing_changed' | 'draft' | 'sent' | 'failed' | 'unclear';
  mailTemplate: string | null;
  attachments: number[];
  error: string | null;
  errorDetail: string | null;
}

/** Withdrawal received through the withdrawal function of the storefront (GET /v1/orders/{id}/withdrawals, R1). */
export interface OrderWithdrawal {
  id: number;
  receivedAt: string;
  name: string;
  email: string;
  orderNumber: string;
  scope: string;
  positions: Array<{ id: number; number: string; name: string; quantity: number }>;
  receiptSentAt: string | null;
  processedAt: string | null;
  processedBy: string | null;
  /** Assigned to the order by hand; null for those matched on receipt */
  assignedAt: string | null;
  assignedBy: string | null;
}

/** Row of GET /v1/orders/withdrawals: a withdrawal without an order. */
export interface UnassignedWithdrawal {
  id: number;
  receivedAt: string;
  orderNumber: string;
  name: string;
  email: string;
  scope: string;
  positions: OrderWithdrawal['positions'];
  shopId: number | null;
  shop: string | null;
  receiptSentAt: string | null;
  processed: boolean;
  processedAt: string | null;
  processedBy: string | null;
}

/** GET /v1/orders/withdrawals/{id}/suggestions: an order the withdrawal may belong to. */
export interface WithdrawalOrderSuggestion {
  id: number;
  number: string;
  orderTime: string;
  customer: string;
  email: string;
  numberMatches: boolean;
  emailMatches: boolean;
}
