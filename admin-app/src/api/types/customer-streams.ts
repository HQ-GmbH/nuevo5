// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AttributeField, FieldValue } from './common';

// Customer streams (C3a6)

/** One condition of a stream: type plus the parameters listed for it in the form options. */
export type StreamCondition = { type: string } & Record<string, unknown>;

/** Row of GET /v1/customer-streams (schema CustomerStreamSummary). */
export interface CustomerStreamSummary {
  id: number;
  name: string;
  description: string;
  static: boolean;
  freezeUp: string | null;
  frozen: boolean;
  hasConditions: boolean;
  customerCount: number;
  newsletterCount: number;
}

/** GET /v1/customer-streams/{id} (schema CustomerStream). */
export interface CustomerStreamDetail extends CustomerStreamSummary {
  conditions: StreamCondition[];
  unsupportedConditions: string[];
  attributes: Record<string, FieldValue>;
}

/** GET /v1/customer-streams/form-options. */
export interface CustomerStreamFormOptions {
  conditionTypes: Array<{ type: string; parameters: Record<string, string> }>;
  customerGroups: Array<{ id: number; name: string }>;
  shops: Array<{ id: number; name: string }>;
  countries: Array<{ id: number; name: string }>;
  payments: Array<{ id: number; name: string }>;
  dispatches: Array<{ id: number; name: string }>;
  manufacturers: Array<{ id: number; name: string }>;
  salutations: Array<{ value: string; label: string }>;
  weekdays: string[];
  devices: string[];
  attributeFields: string[];
  attributes: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
}

/** Customer in the preview and in the assigned customers of a stream. */
export interface CustomerStreamCustomer {
  id: number;
  number: string;
  email: string;
  salutation: string;
  title: string | null;
  firstname: string;
  lastname: string;
  company: string | null;
  customerGroup: string | null;
  age: number | null;
  firstLogin: string | null;
  street: string | null;
  zipcode: string | null;
  city: string | null;
  country: string | null;
  orderCount: number | null;
  totalAmount: number | null;
  averageAmount: number | null;
  averageProductAmount: number | null;
  lastOrder: string | null;
  indexed: boolean;
  streams: Array<{ id: number; name: string }>;
}

export interface CustomerStreamCustomerPage {
  items: CustomerStreamCustomer[];
  total: number;
  page: number;
  limit: number;
}

/** GET /v1/customer-streams/index-state. */
export interface CustomerStreamIndexState {
  customerCount: number;
  notIndexedCount: number;
  lastIndexTime: string | null;
}

/** GET /v1/customer-streams/chart. */
export interface CustomerStreamChart {
  from: string;
  to: string;
  months: Array<{ month: string; orderCount: number; minAmount: number; maxAmount: number; averageProductAmount: number }>;
}

/** GET /v1/customer-streams/chart/amount-per-stream. */
export interface CustomerStreamAmountChart {
  from: string;
  to: string;
  streams: Array<{ id: number; name: string }>;
  months: Array<{ month: string; unassigned: number; streams: Record<string, number> }>;
}
