// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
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
}
