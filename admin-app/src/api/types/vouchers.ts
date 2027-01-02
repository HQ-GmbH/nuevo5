// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Vouchers (docs/admin-api/vouchers.md)
import type { FieldValue } from './common';

export type VoucherMode = 'general' | 'individual';

/** If it is worth more than the articles: "discount" is reduced, "none" (not set) leaves the cart and stays valid */
export type VoucherType = 'discount' | 'none';

export type VoucherStatus = 'active' | 'planned' | 'expired' | 'exhausted' | 'no_codes';

/** Row of GET /v1/vouchers. */
export interface VoucherListItem {
  id: number;
  description: string;
  type: VoucherType;
  mode: VoucherMode;
  /** null with individual codes */
  voucherCode: string | null;
  orderCode: string;
  status: VoucherStatus;
  percental: boolean;
  value: number;
  currency: string | null;
  minimumCharge: number;
  shippingFree: boolean;
  redeemed: number;
  numberOfUnits: number;
  validFrom: string | null;
  validTo: string | null;
  shopId: number | null;
  shop: string | null;
}

export interface VoucherCodeCounts {
  total: number;
  free: number;
  reserved: number;
  redeemed: number;
  /** Free ones a customer has in the cart at the moment */
  inCart: number;
}

/** Creating of codes: answer of POST /v1/vouchers/{id}/codes/runs. */
export interface VoucherCodeRun {
  id: number;
  status: 'creating' | 'removing' | 'done' | 'cancelled';
  finished: boolean;
  mode: 'append' | 'replace';
  total: number;
  created: number;
  removeTotal: number;
  removed: number;
  background: boolean;
  backgroundError: string | null;
  createdAt: string;
  finishedAt: string | null;
}

/** Answer of GET, POST and PUT /v1/vouchers/{id}. */
export interface Voucher {
  id: number;
  description: string;
  type: VoucherType;
  mode: VoucherMode;
  voucherCode: string | null;
  orderCode: string;
  numberOfUnits: number;
  perCustomer: number;
  percental: boolean;
  value: number;
  minimumCharge: number;
  shippingFree: boolean;
  validFrom: string | null;
  validTo: string | null;
  /** "default", "auto", "none" or the id of a tax rate */
  tax: string;
  manufacturerId: number | null;
  strict: boolean;
  articleNumbers: string[];
  shopId: number | null;
  customerGroupId: number | null;
  customerStreamIds: number[];
  currency: string | null;
  redeemed: number;
  status: VoucherStatus;
  /** Only with individual codes */
  codes: VoucherCodeCounts | null;
  /** Codes are being created */
  run: VoucherCodeRun | null;
  attributes: Record<string, FieldValue>;
  changed: string;
}

/** Answer of GET /v1/vouchers/form-options. */
export interface VoucherFormOptions {
  currency: string | null;
  /** Rate of the tax "default" */
  defaultTaxRate: number;
  taxes: Array<{ id: number; name: string; rate: number }>;
}

/** Answer of POST /v1/vouchers/delete. */
export interface VoucherDeleteResult {
  deleted: number[];
  notFound: number[];
  inUse: Array<{ id: number; description: string; forceable: boolean }>;
}

/** Row of GET /v1/vouchers/{id}/codes. */
export interface VoucherCode {
  id: number;
  code: string;
  state: 'free' | 'reserved' | 'redeemed';
  inCart: boolean;
  customerId: number | null;
  customerNumber: string | null;
  firstName: string | null;
  lastName: string | null;
}
