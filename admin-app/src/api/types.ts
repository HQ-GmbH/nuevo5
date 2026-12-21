// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

/** Answer of POST /v1/auth/login and GET /v1/me (docs/admin-api/openapi.yaml, schema Session). */
export interface SessionData {
  user: {
    id: number;
    username: string;
    name: string;
    email: string;
    locale: string | null;
    role: { id: number; name: string; admin: boolean } | null;
  };
  csrfToken: string;
  paths: { admin: string; adminApi: string; legacyBackend: string };
}

/** Entry of GET /v1/menu (schema MenuItem). */
export interface MenuItem {
  id: number;
  label: string;
  icon: string | null;
  controller: string | null;
  action: string | null;
  shortcut: string | null;
  target: 'legacy';
  hasLegacyHandler: boolean;
  children: MenuItem[];
}

/** Entry of GET /v1/integration-tokens (schema IntegrationToken). */
export interface IntegrationToken {
  id: number;
  name: string;
  prefix: string;
  role: { id: number; name: string | null };
  createdBy: number | null;
  createdAt: string;
  expiresAt: string | null;
  revokedAt: string | null;
  lastUsedAt: string | null;
}

/** Answer of POST /v1/integration-tokens: the token is only in this answer. */
export interface CreatedIntegrationToken {
  id: number;
  token: string;
  expiresAt: string | null;
}

/** Entry of GET /v1/roles. */
export interface BackendRole {
  id: number;
  name: string;
  description: string;
  enabled: boolean;
  admin: boolean;
}

/** Field types of the generic form (docs/BACKEND-ARCHITEKTUR.md, C2). */
export type FieldType =
  | 'text'
  | 'textarea'
  | 'password'
  | 'html'
  | 'color'
  | 'boolean'
  | 'integer'
  | 'float'
  | 'select'
  | 'date'
  | 'datetime'
  | 'time'
  | 'interval';

export type FieldValue = string | number | boolean | Array<string | number | boolean> | null;

/**
 * Field description of the Admin API (schema ConfigField). date values are 'YYYY-MM-DD', datetime values
 * 'YYYY-MM-DD hh:mm:ss', time values 'hh:mm:ss', interval values whole seconds.
 */
export interface ConfigField {
  name: string;
  type: FieldType;
  label: string;
  help: string | null;
  required: boolean;
  scope: 'shop' | 'global' | 'record';
  default: FieldValue;
  value: FieldValue;
  inherited: boolean;
  readOnly: boolean;
  isSet?: boolean;
  translatable?: boolean;
  maxLength?: number;
  min?: number;
  max?: number;
  multiple?: boolean;
  options?: Array<{ value: string | number | boolean; label: string }>;
}

/** Free text field of GET /v1/attributes/{table} (schema AttributeField); values come with the records (C3). */
export type AttributeField = Omit<ConfigField, 'value' | 'inherited' | 'isSet' | 'min' | 'max' | 'scope'> & {
  scope: 'record';
  translatable: boolean;
};

/** Answer of GET /v1/attributes/{table}. */
export interface AttributeFields {
  table: string;
  fields: AttributeField[];
  unsupported: Array<{ name: string; label: string; reason: 'type' }>;
}

/** Answer of GET/PUT /v1/plugins/{name}/config (schema PluginConfig). */
export interface PluginConfig {
  plugin: { name: string; label: string; description: string | null };
  shopId: number;
  shops: Array<{ id: number; name: string; default: boolean; mainId: number | null }>;
  fields: ConfigField[];
  unsupported: Array<{ name: string; label: string; reason: 'type' | 'extjs' }>;
}

/** Entry of GET /v1/plugins/configurable. */
export interface ConfigurablePlugin {
  name: string;
  label: string;
  active: boolean;
}

/** Column of a list (schema ListSchema). */
export interface ListColumnSchema {
  name: string;
  type: 'string' | 'integer' | 'boolean' | 'datetime';
  sortable: boolean;
  /** Sortable without database index (free text fields): slow on large tables. */
  slowSort?: boolean;
  filters: string[];
  searchable: boolean;
}

/** Answer of GET /v1/<area>/schema. */
export interface ListSchema {
  columns: ListColumnSchema[];
  defaultSort: string;
  maxLimit: number;
}

/** Answer of a list endpoint. */
export interface ListPage<T> {
  data: T[];
  /** next: cursor for the parameter "after" (keyset pagination), null on the last page. */
  meta: { total: number; page: number; limit: number; next?: string | null };
}

/** Entry of GET /v1/plugins. */
export interface PluginListItem {
  name: string;
  label: string;
  version: string;
  author: string | null;
  source: string;
  active: boolean;
  installed: boolean;
  installedAt: string | null;
  updatedAt: string | null;
  hasConfig: boolean;
}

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
}

/** GET /v1/customers/filter-options */
export interface CustomerFilterOptions {
  customerGroups: Array<{ id: number; name: string }>;
  shops: Array<{ id: number; name: string }>;
  countries: Array<{ id: number; name: string; active: boolean }>;
}

/** Row of GET /v1/articles (schema ArticleListItem): one variant, as in the article overview of the Ext JS backend. */
export interface ArticleListItem {
  id: number;
  articleId: number;
  number: string;
  name: string;
  additionalText: string | null;
  supplier: { id: number; name: string } | null;
  active: boolean;
  variantActive: boolean;
  mainVariant: boolean;
  price: number | null;
  pseudoPrice: number | null;
  tax: { id: number; name: string; rate: number } | null;
  inStock: number;
  stockMin: number;
  lastStock: boolean;
  highlight: boolean;
  ean: string | null;
  supplierNumber: string | null;
  added: string | null;
  changed: string | null;
  releaseDate: string | null;
  configurator: boolean;
  hasImage: boolean;
  hasCategory: boolean;
  /** Free text fields asked for with the query parameter "attributes" (C3c13), by column, e.g. { attr1: 'blue' } */
  attributes?: Record<string, string | number | boolean | null>;
}

/** Free text field of s_articles_attributes that can be a column of the article list (C3c13). */
export interface ArticleAttributeColumn {
  /** "attr.<column>": name in the list schema and in the row editing */
  name: string;
  column: string;
  label: string;
  type: 'text' | 'textarea' | 'html' | 'select' | 'integer' | 'float' | 'boolean' | 'date' | 'datetime';
  /** Can also be changed in the row editing (not read-only, not legal information) */
  editable: boolean;
  maxLength?: number;
  options?: Array<{ value: string; label: string }>;
}

/** Answer of GET /v1/articles/filter-options. */
export interface ArticleFilterOptions {
  suppliers: Array<{ id: number; name: string }>;
  taxes: Array<{ id: number; name: string; rate: number }>;
  customerGroups: Array<{ key: string; name: string }>;
  /** Menu entry Article/Detail that opens one article for editing; null without article/read (decided 19.12.2026). */
  editModuleId: number | null;
  /** C3c13: free text fields that can be columns; whether the user may edit rows (editSingleArticle and article/save). */
  attributeColumns?: ArticleAttributeColumn[];
  canEditRows?: boolean;
  /** Nacharbeit C3c: whether the user may run a mass edit (doMultiEdit and article/save); without it the entries are hidden. */
  canMassEdit?: boolean;
  /** Whether the user may restore and delete runs of the mass edit (doBackup); keeps the list of runs reachable. */
  canManageRuns?: boolean;
}

/** Answer of PUT /v1/articles/rows/{id} (row editing of the article list, C3c13). */
export interface ArticleRowSaved {
  row: ArticleListItem | null;
  saved: boolean;
  warnings: Array<{ customerGroupKey: string; from: number; previousFrom: number; code: string }>;
}

/** Entry of GET /v1/articles/category-options. */
export interface CategoryOption {
  id: number;
  name: string;
  path: string[];
  active: boolean;
}

/** Answer of GET /v1/articles/form-options (article page, C3c2). */
export interface ArticleFormOptions {
  suppliers: Array<{ id: number; name: string }>;
  taxes: Array<{ id: number; name: string; rate: number }>;
  /** In the order of the price tabs of the Ext JS module; taxInput: prices entered gross. */
  customerGroups: Array<{ key: string; name: string; taxInput: boolean; requiresPrices: boolean }>;
  priceGroups: Array<{ id: number; name: string }>;
  units: Array<{ id: number; unit: string; name: string }>;
  templates: Array<{ value: string; label: string }>;
  numberSuggestion: string | null;
  attributes: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
  /** Menu entry of the classic article module for variants, images, categories and the other tabs. */
  classicModuleId: number | null;
}

/** Price row (schema ArticlePrice); amounts as the customer group enters them (gross with taxInput). */
export interface ArticlePrice {
  customerGroupKey: string;
  from: number;
  /** null for "beliebig"; computed from the next row */
  to: number | null;
  price: number;
  pseudoPrice: number | null;
  percent: number | null;
  regulationPrice: number | null;
}

/** Fields of the main variant (schema ArticleVariantFields). */
export interface ArticleVariant {
  id: number;
  number: string;
  additionalText: string | null;
  inStock: number;
  stockMin: number | null;
  lastStock: boolean;
  shippingTime: string | null;
  releaseDate: string | null;
  weight: number | null;
  width: number | null;
  height: number | null;
  length: number | null;
  ean: string | null;
  supplierNumber: string | null;
  purchasePrice: number;
  unitId: number | null;
  purchaseUnit: number | null;
  referenceUnit: number | null;
  packUnit: string | null;
  minPurchase: number;
  purchaseSteps: number | null;
  maxPurchase: number | null;
  shippingFree: boolean;
}

/** Answer of GET /v1/articles/{id} (schema ArticleDetail). */
export interface ArticleDetail {
  id: number;
  changed: string | null;
  name: string;
  supplierId: number | null;
  supplierName: string | null;
  taxId: number | null;
  taxRate: number;
  active: boolean;
  highlight: boolean;
  description: string | null;
  descriptionLong: string;
  keywords: string | null;
  metaTitle: string | null;
  added: string | null;
  pseudoSales: number;
  notification: boolean;
  template: string;
  priceGroupId: number | null;
  priceGroupActive: boolean;
  hiddenForCustomerGroups: string[];
  configurator: boolean;
  variantCount: number;
  mainVariant: ArticleVariant | null;
  prices: ArticlePrice[];
  /** Hints, not errors: steps not lower than the step before (saving stays possible). */
  priceWarnings: Array<{ customerGroupKey: string; from: number; previousFrom: number; code: 'not_lower' }>;
  attributes: Record<string, FieldValue>;
  canSave: boolean;
}

/** Answer of GET /v1/articles/{id}/price-history (R7, read only). */
export interface ArticlePriceHistory {
  taxRate: number;
  periodDays: number;
  groups: Array<{
    customerGroupKey: string;
    name: string;
    taxInput: boolean;
    steps: Array<{ from: number; current: number | null; lowest: number | null }>;
    history: Array<{ from: number; price: number | null; pseudoPrice: number | null; validFrom: string | null; validUntil: string | null; reduction: boolean; seed: boolean }>;
  }>;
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

export interface MigrationFinding {
  rule: string;
  title: string;
  step: string;
  severity: string;
  outcome: MigrationOutcome;
  file: string;
  line: number;
  subject: string | null;
  message: string;
  hint: string | null;
  documentation: string | null;
  fixable: boolean;
  code: string | null;
}

export type MigrationOutcome = 'works' | 'adaptable' | 'blocked';

export interface MigrationReport {
  formatVersion: number;
  plugin: MigrationPlugin;
  outcome: MigrationOutcome;
  complete: boolean;
  filesScanned: number;
  counts: Record<MigrationOutcome, number>;
  findings: MigrationFinding[];
  skipped: Record<string, string>;
}

export interface MigrationPlugin {
  name: string;
  format: string;
  version: string | null;
  label: string | null;
  author: string | null;
  licenses: string[];
  openSource: boolean;
  requiresConsent: boolean;
}

/** Upload of GET /v1/plugin-migration/jobs/{id} (schema MigrationJob). */
export interface MigrationJob {
  id: string;
  createdAt: string;
  expiresAt: string;
  plugin: MigrationPlugin | null;
  consentRequired: boolean;
  consentGivenAt: string | null;
  consentRequest: string | null;
  report: MigrationReport | null;
  applied: { at: string; changedFiles: number; report: MigrationReport | null } | null;
  /** The adapted copy in the shop: copied by install, installed and activated by activate. */
  installed: { at: string; name: string; directory: string; activatedAt: string | null } | null;
}

/** Entry of GET /v1/plugin-migration/jobs. */
export interface MigrationJobSummary {
  id: string;
  createdAt: string;
  expiresAt: string;
  plugin: { name: string | null; label: string | null; version: string | null };
  consentRequired: boolean;
  consentGiven: boolean;
  outcome: MigrationOutcome | null;
  applied: boolean;
  installed: boolean;
  activated: boolean;
}

/** Changed file of GET /v1/plugin-migration/jobs/{id}/changes. */
export interface MigrationChange {
  file: string;
  rules: string[];
  diff: string;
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

/** Answer of adding, changing and deleting positions (C3b5). */
export interface OrderPositionsResult {
  items: OrderPosition[];
  order: { changed: string | null; invoiceAmount: number; invoiceAmountNet: number; invoiceShipping: number; invoiceShippingNet: number };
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
  mailError: boolean;
  attachments: number[];
  error: { status: number; code: string | null; detail: string | null } | null;
}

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
}

// Variants and configurator of an article (C3c6)

/** Option of a configurator group (shared by all articles). */
export interface ConfiguratorOption {
  id: number;
  groupId: number;
  name: string;
  position: number;
}

export interface ConfiguratorGroup {
  id: number;
  name: string;
  description: string | null;
  position: number;
  options: ConfiguratorOption[];
}

export interface ConfiguratorDependency {
  parentId: number;
  childId: number;
}

export interface ConfiguratorPriceVariation {
  options: number[];
  variation: number;
  isGross: boolean;
}

/** 0 standard, 1 selection, 2 picture. */
export type ConfiguratorType = 0 | 1 | 2;

/** Answer of GET /v1/articles/{id}/configurator. */
export interface ArticleConfigurator {
  articleId: number;
  set: { id: number; name: string; type: ConfiguratorType; public: boolean } | null;
  groups: ConfiguratorGroup[];
  dependencies: ConfiguratorDependency[];
  priceVariations: ConfiguratorPriceVariation[];
  taxRate: number;
  mainVariantId: number | null;
  variantCount: number;
  canSave: boolean;
  canDelete: boolean;
}

/** Stored configurator of GET /v1/articles/configurator/sets. */
export interface ConfiguratorSet {
  id: number;
  name: string;
  type: ConfiguratorType;
  groups: ConfiguratorGroup[];
}

export interface ArticleVariantOption {
  groupId: number;
  group: string;
  optionId: number;
  option: string;
}

/** Row of GET /v1/articles/{id}/variants. */
export interface ArticleVariantRow {
  id: number;
  number: string;
  additionalText: string | null;
  optionText: string;
  options: ArticleVariantOption[];
  mainVariant: boolean;
  active: boolean;
  inStock: number;
  /** First price step of the customer group "EK", as it is entered. */
  price: number | null;
  pseudoPrice: number | null;
  priceRows: number;
  ean: string | null;
  weight: number | null;
  shippingTime: string | null;
}

/** Answer of GET /v1/articles/{id}/variants/{variantId}. */
export interface ArticleVariantDetail extends ArticleVariant {
  articleId: number;
  mainVariant: boolean;
  active: boolean;
  options: ArticleVariantOption[];
  taxRate: number;
  prices: ArticlePrice[];
  priceWarnings: ArticleDetail['priceWarnings'];
  attributes: Record<string, FieldValue>;
  articleChanged: string | null;
  canSave: boolean;
}

/** Answer of GET /v1/articles/{id}/variants/generation. */
export interface VariantGenerationPlan {
  combinations: number;
  excluded: number | null;
  existing: number | null;
  otherVariants: number;
  outdatedVariants: number;
  mainVariantOutdated: boolean;
  confirmAbove: number;
  maxCombinations: number;
  tooMany: boolean;
}

/** Answer of one step (generate, numbers, apply-main-data). */
export interface VariantStep {
  offset: number;
  total: number;
  finished: boolean;
}

export interface VariantGenerateStep extends VariantStep {
  created: number[];
  mainVariant: number | null;
  skipped: number;
  errors: Array<{ index: number; code: string; number: string }>;
}

export interface VariantNumbersStep extends VariantStep {
  changed: number;
  errors: Array<{ variantId: number; number: string; code: string }>;
}

export interface VariantDeleteResult {
  deleted: number[];
  notFound: number[];
  refused: number[];
  remaining: number;
}
