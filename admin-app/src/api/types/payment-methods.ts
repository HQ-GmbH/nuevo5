// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Payment methods and risk rules (docs/admin-api/payment-methods.md).
import type { Problem } from '../client';
import type { FieldValue } from './common';

export type PaymentOwner = 'core' | 'plugin' | 'own';

/** Rows of lists are types: an interface does not fit the Record<string, unknown> of ResourceList. */
export type PaymentMethodListItem = {
  id: number;
  name: string;
  description: string;
  active: boolean;
  position: number;
  owner: PaymentOwner;
  plugin: string | null;
  esdActive: boolean;
  mobileInactive: boolean;
  surcharge: number;
  debitPercent: number;
  countrySurcharges: boolean;
  currency: string;
  /** 0: everywhere */
  countryCount: number;
  shopCount: number;
  riskRuleCount: number;
  shippingMethodCount: number;
  fallback: boolean;
};

export interface CountrySurcharge {
  iso: string;
  /** null: the stored value is not a number */
  amount: number | null;
}

export interface PaymentMethod {
  id: number;
  name: string;
  description: string;
  additionalDescription: string;
  active: boolean;
  position: number;
  esdActive: boolean;
  mobileInactive: boolean;
  surcharge: number;
  debitPercent: number;
  /** empty: in all countries */
  countryIds: number[];
  /** empty: in all shops */
  shopIds: number[];
  countrySurcharges: CountrySurcharge[];
  class: string;
  template: string;
  table: string;
  embedIFrame: string;
  owner: PaymentOwner;
  plugin: string | null;
  action: string;
  lockedFields: string[];
  deletable: boolean;
  /** Shops that use it when no other payment method is left */
  fallbackShops: string[];
  shippingMethods: { count: number; examples: string[] };
  riskRuleCount: number;
  currency: string;
  attributes: Record<string, FieldValue>;
  changed: string;
}

export interface PaymentConsequence {
  type: 'all_countries' | 'all_shops' | 'product_exports';
  effect: 'check';
  count: number;
  examples: string[];
}

export interface PaymentMethodProblem extends Problem {
  consequences?: PaymentConsequence[];
}

export type RiskRuleListItem = {
  id: number;
  description: string;
  name: string;
  active: boolean;
  position: number;
  ruleCount: number;
};

export type RiskValueKind = 'none' | 'amount' | 'integer' | 'text' | 'pattern' | 'zip' | 'customer_group' | 'country' | 'countries' | 'zone' | 'shop'
  | 'currency' | 'category' | 'article_attribute' | 'customer_attribute';
export type RiskRuleGroup = 'order' | 'customer' | 'address' | 'payment_history' | 'shop' | 'plugin';

export interface RiskRule {
  name: string;
  group: RiskRuleGroup;
  kind: RiskValueKind;
  /** Only rules of plugins; the texts of the others are in i18n.ts */
  label: { de: string; en: string } | null;
  sentence: { de: string; en: string } | null;
}

export interface RiskOption {
  value: string;
  label: string;
}

export interface RiskRuleCatalog {
  currency: string;
  rules: RiskRule[];
  options: Record<'customerGroups' | 'countries' | 'zones' | 'shops' | 'currencies' | 'articleAttributes' | 'customerAttributes', RiskOption[]>;
}

export type RiskIssue = 'matches_all' | 'invalid' | 'missing' | 'several_countries' | 'not_runnable';

export interface RiskCondition {
  rule: string;
  value: string;
  label: string | null;
  known: boolean;
  issue: RiskIssue | null;
}

export interface RiskRuleSet {
  payment: { id: number; name: string; description: string; active: boolean; fallbackShops: string[] };
  rules: Array<{ id: number; first: RiskCondition | null; second: RiskCondition | null }>;
  changed: string;
}
