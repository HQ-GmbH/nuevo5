// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shipping methods and holidays (docs/admin-api/shipping-methods.md).
import type { Problem } from '../client';
import type { FieldValue } from './common';

/** 0 standard, 1 fallback, 2 surcharge, 3 discount, 4 surcharge as an item of its own */
export type ShippingType = 0 | 1 | 2 | 3 | 4;
/** Unit of the cost table: 0 weight, 1 price, 2 quantity, 3 own calculation */
export type ShippingCalculation = 0 | 1 | 2 | 3;

/** Rows of lists are types: an interface does not fit the Record<string, unknown> of ResourceList. */
export type ShippingMethodListItem = {
  id: number;
  name: string;
  comment: string;
  type: ShippingType;
  active: boolean;
  position: number;
  calculation: ShippingCalculation;
  shippingFreeFrom: number | null;
  shopId: number | null;
  /** null with a shopId: the shop was deleted */
  shopName: string | null;
  customerGroupId: number | null;
  customerGroupName: string | null;
  /** 0: never offered (except type 1) */
  countryCount: number;
  paymentCount: number;
  costCount: number;
  minCost: number | null;
  maxCost: number | null;
  hasFactor: boolean;
  ownSql: boolean;
  currency: string;
};

export interface ShippingCostRow {
  from: number;
  /** null: no end */
  to: number | null;
  value: number;
  /** Percent, added to the value */
  factor: number;
}

export interface ShippingMethod {
  id: number;
  name: string;
  description: string;
  comment: string;
  statusLink: string;
  active: boolean;
  position: number;
  type: ShippingType;
  calculation: ShippingCalculation;
  surchargeCalculation: number;
  /** null: the highest tax rate in the cart */
  taxId: number | null;
  shippingFreeFrom: number | null;
  /** null: all shops */
  shopId: number | null;
  /** null: all customer groups */
  customerGroupId: number | null;
  /** empty: nowhere */
  countryIds: number[];
  /** empty: with none */
  paymentIds: number[];
  categoryIds: number[];
  holidayIds: number[];
  bindShippingFree: number;
  bindInStock: number;
  bindLastStock: boolean;
  timeFrom: string | null;
  timeTo: string | null;
  weekdayFrom: number | null;
  weekdayTo: number | null;
  weightFrom: number | null;
  weightTo: number | null;
  priceFrom: number | null;
  priceTo: number | null;
  costs: ShippingCostRow[];
  /** null also without the right to see it, then hasBindSql tells whether there is some */
  bindSql: string | null;
  calculationSql: string | null;
  hasBindSql: boolean;
  hasCalculationSql: boolean;
  sqlEditable: boolean;
  shopMissing: boolean;
  customerGroupMissing: boolean;
  currency: string;
  attributes: Record<string, FieldValue>;
  changed: string;
}

export interface ShippingConsequence {
  type: 'countries_without_shipping' | 'countries_partly_without_shipping' | 'countries_only_fallback' | 'payments_without_shipping' | 'product_exports';
  effect: 'check';
  count: number;
  examples: string[];
}

export interface ShippingMethodProblem extends Problem {
  consequences?: ShippingConsequence[];
}

/** Answer of GET /v1/shipping-methods/coverage. */
export interface ShippingCoverage {
  countries: Array<{ id: number; name: string; everywhere: boolean; shops: string[]; customerGroups: string[] }>;
  payments: Array<{ id: number; name: string }>;
  fallback: { id: number; name: string } | null;
}

export interface ShippingSqlProblem {
  code: string;
  term: string | null;
}

/** Answer of POST /v1/shipping-methods/test-sql. */
export interface ShippingSqlTrial {
  problem: ShippingSqlProblem | null;
  samples: Array<{ customer: boolean; applies?: boolean; value?: number | null }>;
  exportProblem: ShippingSqlProblem | null;
}

export type HolidayRule = { type: 'fixed'; month: number; day: number } | { type: 'easter'; offset: number } | { type: 'other' };

export interface Holiday {
  id: number;
  name: string;
  rule: HolidayRule;
  /** Next day it is on */
  date: string;
  shippingMethodCount: number;
  changed: string;
}
