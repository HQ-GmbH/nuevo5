// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { FieldValue } from './common';

/** Row of GET /v1/taxes */
export interface TaxListItem extends Record<string, unknown> {
  id: number;
  name: string;
  rate: number;
  articleCount: number;
  ruleCount: number;
  activeRuleCount: number;
}

export type TaxRuleIssue = 'never' | 'incomplete' | 'duplicate';

export interface TaxRule {
  id: number;
  name: string;
  rate: number;
  active: boolean;
  customerGroupId: number;
  customerGroup: string | null;
  areaId: number | null;
  area: string | null;
  countryId: number | null;
  country: string | null;
  stateId: number | null;
  state: string | null;
  ossSuggestion: boolean;
  issue: TaxRuleIssue | null;
  changed: string;
}

export interface Tax {
  id: number;
  name: string;
  rate: number;
  changed: string;
  articleCount: number;
  sameRate: Array<{ id: number; name: string }>;
  rules: TaxRule[];
}

/** Answer of GET /v1/taxes/{id}/resolve */
export interface TaxResolution {
  rate: number;
  ruleId: number | null;
  matchingRuleIds: number[];
  ambiguous: boolean;
  countryTaxFree: boolean;
  countryTaxFreeWithVatId: boolean;
}

/** Row of GET /v1/customer-groups */
export interface CustomerGroupListItem extends Record<string, unknown> {
  id: number;
  key: string;
  name: string;
  showGross: boolean;
  discount: number;
  minimumOrder: number;
  customerCount: number;
}

export interface BasketDiscount {
  from: number;
  discount: number;
}

export type KeyUsageType = 'customer' | 'article' | 'configuratorPrice' | 'riskRule' | 'newsletter' | 'mailTemplate';

export interface CustomerGroup {
  id: number;
  key: string;
  name: string;
  showGross: boolean;
  enterGross: boolean;
  discountActive: boolean;
  discount: number;
  minimumOrder: number;
  minimumOrderSurcharge: number;
  basketDiscounts: BasketDiscount[];
  attributes: Record<string, FieldValue>;
  changed: string;
  default: boolean;
  keyLocked: boolean;
  keyUsages: Array<{ type: KeyUsageType; count: number }>;
  customerCount: number;
  pendingCustomerCount: number;
  taxRules: { active: number; activeOfOthers: number };
}

/** Answer of POST /v1/customer-groups/{id}/customers/move */
export interface MoveStep {
  moved: number;
  failed: Array<{ id: number; number: string }>;
  lastId: number;
  remaining: number;
  finished: boolean;
}

/** Row of GET /v1/price-groups */
export interface PriceGroupListItem extends Record<string, unknown> {
  id: number;
  name: string;
  discountCount: number;
  highestDiscount: number | null;
  articleCount: number;
}

export interface PriceGroupDiscount {
  customerGroupId: number;
  from: number;
  discount: number;
}

export interface PriceGroup {
  id: number;
  name: string;
  discounts: PriceGroupDiscount[];
  changed: string;
  articleCount: number;
}
