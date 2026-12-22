// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AttributeField, FieldValue } from './common';

/** Row of GET /v1/customers (C3a1). */
export interface CustomerListItem {
  id: number;
  active: boolean;
  number: string | null;
  email: string;
  salutation: string | null;
  title: string | null;
  company: string | null;
  firstname: string;
  lastname: string;
  zipcode: string | null;
  city: string | null;
  countryId: number | null;
  country: string | null;
  customerGroupId: number | null;
  customerGroup: string | null;
  shopId: number;
  shop: string | null;
  firstLogin: string | null;
  lastLogin: string | null;
  guest: boolean;
  newsletter: boolean;
  lockedUntil: string | null;
  birthday: string | null;
  /** Name of the customer group the customer asks for, null without an open request */
  requestedGroup: string | null;
}

/** Text of the mail to the customer about a request for a merchant group */
export interface MerchantRequestMail {
  fromMail: string;
  fromName: string;
  subject: string;
  content: string;
}

/** Answer of GET /v1/customers/{id}/merchant-request */
export interface MerchantRequest {
  customerId: number;
  name: string;
  company: string | null;
  email: string;
  customerGroup: { key: string; name: string | null };
  mail: MerchantRequestMail;
}

/** GET /v1/customers/filter-options */
export interface CustomerFilterOptions {
  customerGroups: Array<{ id: number; name: string }>;
  shops: Array<{ id: number; name: string }>;
  countries: Array<{ id: number; name: string; active: boolean }>;
}

/** Finding of the plugin migration (report formatVersion 1, as nuevo5:plugin:migrate:check --json). */
/** Address of a customer as GET /v1/customers/{id} returns it (schema CustomerAddress). */
export interface CustomerAddress {
  id: number;
  company: string | null;
  department: string | null;
  salutation: string | null;
  title: string | null;
  firstname: string;
  lastname: string;
  street: string | null;
  additionalAddressLine1: string | null;
  additionalAddressLine2: string | null;
  zipcode: string | null;
  city: string | null;
  state: string | null;
  country: string | null;
  phone: string | null;
  vatId: string | null;
}

/** GET /v1/customers/{id} (schema Customer, C3a2). */
export interface CustomerDetail {
  id: number;
  number: string;
  email: string;
  active: boolean;
  guest: boolean;
  customerGroupKey: string;
  languageShopId: number;
  languageShop: string | null;
  shopId: number;
  shop: string | null;
  language: string | null;
  salutation: string;
  title: string | null;
  firstname: string;
  lastname: string;
  birthday: string | null;
  internalComment: string;
  newsletter: boolean;
  lockedUntil: string | null;
  firstLogin: string | null;
  lastLogin: string | null;
  changed: string | null;
  stats: { orderCount: number; amount: number; paymentFailureAmount: number };
  streams: Array<{ id: number; name: string }>;
  defaultBillingAddress: CustomerAddress | null;
  defaultShippingAddress: CustomerAddress | null;
  /** Payment method (C3a7). */
  paymentId: number;
  /** Stored bank data, one entry per payment method with bank data (C3a7). */
  paymentData: CustomerPaymentData[];
  attributes: Record<string, FieldValue>;
  /** The user may log in as the customer (C3a8, privilege customer/perform_order). */
  canLoginAs: boolean;
}

/** Answer of POST /v1/customers/{id}/login-as (C3a8): one-time link into the shop of the customer. */
export interface CustomerLoginLink {
  url: string;
  /** Seconds the link is valid. */
  expiresIn: number;
  shop: { id: number; name: string };
}

/** Kind of bank data a payment method takes (C3a7). */
export type PaymentKind = 'sepa' | 'debit';

/** Stored bank data of a customer for one payment method (schema CustomerPaymentData, C3a7). */
export interface CustomerPaymentData {
  paymentId: number;
  kind: PaymentKind;
  iban: string;
  bic: string;
  bankName: string;
  useBillingData: boolean;
  accountNumber: string;
  bankCode: string;
  accountHolder: string;
}

/** Address settings of the shop (part of GET /v1/customers/form-options and GET /v1/orders/form-options). */
export interface AddressSettings {
  salutationRequired: boolean;
  showPhone: boolean;
  phoneRequired: boolean;
  showAdditionalAddressLine1: boolean;
  additionalAddressLine1Required: boolean;
  showAdditionalAddressLine2: boolean;
  additionalAddressLine2Required: boolean;
}

/** What the address form needs: salutations, countries with states and the address settings. */
export interface AddressFormOptions {
  countries: Array<{ id: number; name: string; active: boolean; stateRequired: boolean; states: Array<{ id: number; name: string; active: boolean }> }>;
  salutations: Array<{ value: string; label: string }>;
  settings: AddressSettings & { minPasswordLength?: number };
}

/** GET /v1/customers/form-options. */
export interface CustomerFormOptions {
  customerGroups: Array<{ key: string; name: string }>;
  shops: Array<{ id: number; name: string; active: boolean }>;
  countries: Array<{ id: number; name: string; active: boolean; stateRequired: boolean; states: Array<{ id: number; name: string; active: boolean }> }>;
  salutations: Array<{ value: string; label: string }>;
  payments: Array<{ id: number; name: string; active: boolean; kind: PaymentKind | null }>;
  paymentSettings: { showBic: boolean; bicRequired: boolean };
  settings: {
    salutationRequired: boolean;
    managedNumbers: boolean;
    minPasswordLength: number;
    showPhone: boolean;
    phoneRequired: boolean;
    showAdditionalAddressLine1: boolean;
    additionalAddressLine1Required: boolean;
    showAdditionalAddressLine2: boolean;
    additionalAddressLine2Required: boolean;
  };
  attributes: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
}

/** Address in GET /v1/customers/{id}/addresses (schema CustomerAddressItem, C3a3). */
export interface CustomerAddressItem {
  id: number;
  defaultBilling: boolean;
  defaultShipping: boolean;
  company: string;
  department: string;
  vatId: string;
  salutation: string;
  title: string;
  firstname: string;
  lastname: string;
  street: string;
  additionalAddressLine1: string;
  additionalAddressLine2: string;
  zipcode: string;
  city: string;
  countryId: number | null;
  country: string | null;
  stateId: number | null;
  state: string | null;
  phone: string;
  attributes: Record<string, FieldValue>;
}

export interface CustomerAddressList {
  items: CustomerAddressItem[];
  attributes: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
}

/** Order of a customer (GET /v1/customers/{id}/orders, C3a4). */
export interface CustomerOrder {
  id: number;
  number: string;
  orderTime: string | null;
  invoiceAmount: number;
  currency: string;
  payment: { id: number; name: string } | null;
  dispatch: { id: number; name: string } | null;
  orderStatus: { id: number; name: string };
  paymentStatus: { id: number; name: string };
}

export interface CustomerOrderList {
  items: CustomerOrder[];
  total: number;
  page: number;
  limit: number;
}

/** Sales per month (GET /v1/customers/{id}/orders/chart). */
export interface CustomerSalesChart {
  from: string;
  to: string;
  months: { month: string; amount: number; count: number }[];
}
