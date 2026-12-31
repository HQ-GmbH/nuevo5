// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
/** What the customer has already received: a question for the reason, a voucher or both */
export type CancelledOrderContact = 'none' | 'question' | 'voucher' | 'both';
export type ContactType = 'question' | 'voucher';

/** Row of GET /v1/orders/cancelled. */
export interface CancelledOrder {
  id: number;
  orderTime: string | null;
  invoiceAmount: number;
  currency: string;
  payment: { id: number; name: string } | null;
  shop: { id: number; name: string } | null;
  customer: { id: number; email: string; company: string | null; firstname: string; lastname: string } | null;
  positions: number;
  transactionId: string;
  deviceType: string;
  contact: CancelledOrderContact;
  /** As in contact, for exports */
  questionSent: boolean;
  voucherSent: boolean;
}

export interface CancelledOrderItem {
  id: number;
  number: string;
  name: string;
  /** null for vouchers, surcharges and articles that no longer exist */
  articleId: number | null;
  quantity: number;
  price: number;
  total: number;
}

/** GET /v1/orders/cancelled/{id} */
export interface CancelledOrderDetail extends CancelledOrder {
  shipping: number;
  /** Prices of the positions are net prices */
  net: boolean;
  items: CancelledOrderItem[];
  comment: string;
  customerComment: string;
  /** Started so recently that the customer may still be ordering */
  running: boolean;
  possibleContacts: ContactType[];
  /** Other cancelled orders of the last 90 days for which the customer has already received a mail */
  otherContactedOrders: number;
}

export interface ContactVoucher {
  id: number;
  name: string;
  value: number;
  percental: boolean;
  minimumCharge: number;
  validFrom: string | null;
  validTo: string | null;
  /** false: the customer already has an unused code, which is sent again */
  free: boolean;
}

/** POST /v1/orders/cancelled/{id}/contact/preview */
export interface ContactPreview {
  to: string;
  subject: string | null;
  fromMail: string | null;
  fromName: string | null;
  text: string | null;
  html: string | null;
  error: { message: string } | null;
  /** Amounts, periods and dates written out in the template; they do not follow the chosen voucher */
  fixedDetails: string[];
}
