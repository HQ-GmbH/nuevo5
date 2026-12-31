// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Article page (C3c2, C3c3): edit state of the master data, the main variant and the graduated prices.
import type { FieldError } from '../../api/client';
import type { ArticleDetail, ArticleFormOptions, ArticlePrice, ArticleVariant } from '../../api/types/articles';

/** Fields of the main variant entered as text: whole numbers, decimals and texts. */
const VARIANT_INTEGERS = ['inStock', 'stockMin', 'minPurchase', 'purchaseSteps', 'maxPurchase'] as const;
const VARIANT_DECIMALS = ['weight', 'width', 'height', 'length', 'purchasePrice', 'purchaseUnit', 'referenceUnit'] as const;
const VARIANT_TEXTS = ['additionalText', 'shippingTime', 'ean', 'supplierNumber', 'packUnit'] as const;

/** Fields that must have a value (the others send null when empty). */
const REQUIRED_NUMBERS = new Set<string>(['inStock', 'minPurchase', 'purchasePrice']);

export interface VariantEdit {
  number: string;
  additionalText: string;
  inStock: string;
  stockMin: string;
  lastStock: boolean;
  shippingTime: string;
  releaseDate: string;
  weight: string;
  width: string;
  height: string;
  length: string;
  ean: string;
  supplierNumber: string;
  purchasePrice: string;
  unitId: number | null;
  purchaseUnit: string;
  referenceUnit: string;
  packUnit: string;
  minPurchase: string;
  purchaseSteps: string;
  maxPurchase: string;
  shippingFree: boolean;
}

export interface ArticleEdit {
  name: string;
  /** Manufacturer: id of an existing one or the name of a new one (combobox, as the Ext JS form). */
  supplier: number | string | null;
  taxId: number | null;
  active: boolean;
  highlight: boolean;
  description: string;
  descriptionLong: string;
  keywords: string;
  metaTitle: string;
  added: string;
  pseudoSales: string;
  notification: boolean;
  template: string;
  priceGroupId: number | null;
  priceGroupActive: boolean;
  hiddenForCustomerGroups: string[];
  mainVariant: VariantEdit;
}

/** Price row as entered: amounts and quantity as text (decimal comma or point). */
export interface PriceRowEdit {
  from: string;
  price: string;
  pseudoPrice: string;
  percent: string;
  regulationPrice: string;
}

/** Price tables by customer group key; a group without rows uses the prices of the shop's customer group. */
export type PriceEdit = Record<string, PriceRowEdit[]>;

/** Amount for an input field: two decimals in the notation of the locale, without grouping; '' for none. */
export function amountInput(value: number | null | undefined, locale: string): string {
  if (value === null || value === undefined || !Number.isFinite(value)) {
    return '';
  }
  return new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false }).format(value);
}

/** Number for an input field without forced decimals (weights, units). */
function numberInput(value: number | null | undefined, locale: string): string {
  if (value === null || value === undefined || !Number.isFinite(value)) {
    return '';
  }
  return new Intl.NumberFormat(locale, { maximumFractionDigits: 4, useGrouping: false }).format(value);
}

/**
 * Number typed by the user: decimal comma or point, no grouping. '' is null; anything else that is not a number is
 * returned as typed, so that the server answers with the field error "type".
 */
export function parseNumber(text: string): number | string | null {
  const value = text.trim();
  if (value === '') {
    return null;
  }
  const normalized = value.replace(',', '.');
  if (!/^-?\d+(\.\d+)?$/.test(normalized)) {
    return value;
  }
  return Number(normalized);
}

/** Edit state of the fields of a variant (main variant of the article page, variant dialog of C3c6). */
export function variantEditState(variant: ArticleVariant | null, locale: string): VariantEdit {
  return {
    number: variant?.number ?? '',
    additionalText: variant?.additionalText ?? '',
    inStock: String(variant?.inStock ?? 0),
    stockMin: variant?.stockMin === null || variant?.stockMin === undefined ? '' : String(variant.stockMin),
    lastStock: variant?.lastStock ?? false,
    shippingTime: variant?.shippingTime ?? '',
    releaseDate: variant?.releaseDate ?? '',
    weight: numberInput(variant?.weight, locale),
    width: numberInput(variant?.width, locale),
    height: numberInput(variant?.height, locale),
    length: numberInput(variant?.length, locale),
    ean: variant?.ean ?? '',
    supplierNumber: variant?.supplierNumber ?? '',
    purchasePrice: amountInput(variant?.purchasePrice ?? 0, locale),
    unitId: variant?.unitId ?? null,
    purchaseUnit: numberInput(variant?.purchaseUnit, locale),
    referenceUnit: numberInput(variant?.referenceUnit, locale),
    packUnit: variant?.packUnit ?? '',
    minPurchase: String(variant?.minPurchase ?? 1),
    purchaseSteps: variant?.purchaseSteps === null || variant?.purchaseSteps === undefined ? '' : String(variant.purchaseSteps),
    maxPurchase: variant?.maxPurchase === null || variant?.maxPurchase === undefined ? '' : String(variant.maxPurchase),
    shippingFree: variant?.shippingFree ?? false,
  };
}

/** Preselected for a new article: the highest rate, reduced ones and 0 % are the exception. */
export function standardTax(taxes: Array<{ id: number; rate: number }>): number | null {
  return taxes.reduce<{ id: number; rate: number } | null>((best, tax) => (best === null || tax.rate > best.rate ? tax : best), null)?.id ?? null;
}

export function editState(article: ArticleDetail | null, locale: string, today = new Date().toISOString().slice(0, 10)): ArticleEdit {
  const variant = article?.mainVariant ?? null;
  return {
    name: article?.name ?? '',
    supplier: article?.supplierId ?? null,
    taxId: article?.taxId ?? null,
    active: article?.active ?? true,
    highlight: article?.highlight ?? false,
    description: article?.description ?? '',
    descriptionLong: article?.descriptionLong ?? '',
    keywords: article?.keywords ?? '',
    metaTitle: article?.metaTitle ?? '',
    added: article ? (article.added ?? '') : today,
    pseudoSales: String(article?.pseudoSales ?? 0),
    notification: article?.notification ?? false,
    template: article?.template ?? '',
    priceGroupId: article?.priceGroupId ?? null,
    priceGroupActive: article?.priceGroupActive ?? false,
    hiddenForCustomerGroups: [...(article?.hiddenForCustomerGroups ?? [])],
    mainVariant: variantEditState(variant, locale),
  };
}

function nullable(text: string): string | null {
  return text.trim() === '' ? null : text;
}

/** Request body for all fields of the form (without prices and free text fields). */
export function articleBody(edit: ArticleEdit, suppliers: ArticleFormOptions['suppliers']): Record<string, unknown> {
  const body: Record<string, unknown> = {
    name: edit.name,
    taxId: edit.taxId,
    active: edit.active,
    highlight: edit.highlight,
    description: nullable(edit.description),
    descriptionLong: edit.descriptionLong,
    keywords: nullable(edit.keywords),
    metaTitle: nullable(edit.metaTitle),
    added: edit.added,
    pseudoSales: parseNumber(edit.pseudoSales) ?? 0,
    notification: edit.notification,
    template: edit.template,
    priceGroupId: edit.priceGroupId,
    priceGroupActive: edit.priceGroupActive,
    hiddenForCustomerGroups: [...edit.hiddenForCustomerGroups].sort(),
  };
  if (typeof edit.supplier === 'string') {
    // A typed name of an existing manufacturer selects it
    const existing = suppliers.find((supplier) => supplier.name === edit.supplier);
    if (existing) {
      body.supplierId = existing.id;
    } else {
      body.supplierName = edit.supplier;
    }
  } else {
    body.supplierId = edit.supplier;
  }

  body.mainVariant = variantBody(edit.mainVariant);

  return body;
}

/** Request body for the fields of a variant (without prices and free text fields). */
export function variantBody(edit: VariantEdit): Record<string, unknown> {
  const variant: Record<string, unknown> = {
    number: edit.number.trim(),
    lastStock: edit.lastStock,
    shippingFree: edit.shippingFree,
    releaseDate: nullable(edit.releaseDate),
    unitId: edit.unitId,
  };
  for (const name of VARIANT_TEXTS) {
    variant[name] = nullable(edit[name]);
  }
  for (const name of [...VARIANT_INTEGERS, ...VARIANT_DECIMALS]) {
    const value = parseNumber(edit[name]);
    variant[name] = value === null && REQUIRED_NUMBERS.has(name) ? (name === 'minPurchase' ? 1 : 0) : value;
  }
  return variant;
}

/** Fields that differ from the loaded article; for a new article (original null) all fields. */
export function changedFields(original: Record<string, unknown> | null, current: Record<string, unknown>): Record<string, unknown> {
  if (original === null) {
    return current;
  }
  const changes: Record<string, unknown> = {};
  for (const [key, value] of Object.entries(current)) {
    if (key === 'mainVariant') {
      const variant = changedFields((original.mainVariant ?? {}) as Record<string, unknown>, value as Record<string, unknown>);
      if (Object.keys(variant).length > 0) {
        changes.mainVariant = variant;
      }
    } else if (JSON.stringify(value) !== JSON.stringify(original[key])) {
      changes[key] = value;
    }
  }
  // supplierId and supplierName replace each other
  if ('supplierName' in changes || 'supplierId' in changes) {
    delete changes.supplierId;
    delete changes.supplierName;
    if ('supplierName' in current) {
      changes.supplierName = current.supplierName;
    } else {
      changes.supplierId = current.supplierId;
    }
  }
  return changes;
}

/** Price tables of the loaded article by customer group, in the order of the form options. */
export function priceState(prices: readonly ArticlePrice[], locale: string): PriceEdit {
  const state: PriceEdit = {};
  for (const price of [...prices].sort((a, b) => a.from - b.from)) {
    (state[price.customerGroupKey] ??= []).push({
      from: String(price.from),
      price: amountInput(price.price, locale),
      pseudoPrice: amountInput(price.pseudoPrice, locale),
      percent: price.percent === null ? '' : amountInput(price.percent, locale),
      regulationPrice: amountInput(price.regulationPrice, locale),
    });
  }
  return state;
}

/** "to" of a row as the Ext JS grid shows it: the quantity before the next row, null for "beliebig". */
export function rowTo(rows: readonly PriceRowEdit[], index: number): number | null {
  const next = rows[index + 1];
  if (!next) {
    return null;
  }
  const from = parseNumber(next.from);
  return typeof from === 'number' ? from - 1 : null;
}

/** New row after the last one: next quantity and the same price, as a start for the user. */
export function addRow(rows: readonly PriceRowEdit[]): PriceRowEdit[] {
  const last = rows[rows.length - 1];
  if (!last) {
    return [{ from: '1', price: '', pseudoPrice: '', percent: '', regulationPrice: '' }];
  }
  const from = parseNumber(last.from);
  const next = typeof from === 'number' && Number.isInteger(from) ? from + 1 : 2;
  return [...rows, { from: String(next), price: last.price, pseudoPrice: '', percent: '', regulationPrice: '' }];
}

/** Removes a row; the first row stays while others follow (every table starts at quantity 1). */
export function removeRow(rows: readonly PriceRowEdit[], index: number): PriceRowEdit[] {
  if (index === 0 && rows.length > 1) {
    return [...rows];
  }
  return rows.filter((_, position) => position !== index);
}

/** Copy of the rows of another customer group, as the Ext JS module fills an empty price tab with the EK prices. */
export function copyRows(rows: readonly PriceRowEdit[] | undefined): PriceRowEdit[] {
  return (rows ?? []).map((row) => ({ ...row }));
}

/**
 * Discount of a step against the first row, as the price grid of the Ext JS module computes it when a price is
 * entered: 100 - price / first price * 100, two decimals. null for the first row or without valid prices.
 */
export function percentOf(rows: readonly PriceRowEdit[], index: number): number | null {
  if (index === 0) {
    return null;
  }
  const base = parseNumber(rows[0]?.price ?? '');
  const price = parseNumber(rows[index]?.price ?? '');
  if (typeof base !== 'number' || typeof price !== 'number' || base <= 0) {
    return null;
  }
  return Math.max(0, Math.round((100 - (price / base) * 100) * 100) / 100);
}

/** Price of a step from its discount against the first row, as the Ext JS grid when the percent is entered. */
export function priceFromPercent(rows: readonly PriceRowEdit[], percent: number): number | null {
  const base = parseNumber(rows[0]?.price ?? '');
  if (typeof base !== 'number' || base <= 0 || percent < 0 || percent > 100) {
    return null;
  }
  return Math.round(base * (100 - percent)) / 100;
}

/** The other amount for the hint under a price: net for gross input and the other way round. */
export function otherAmount(value: string, taxInput: boolean, taxRate: number): number | null {
  const amount = parseNumber(value);
  if (typeof amount !== 'number') {
    return null;
  }
  return taxInput ? amount / (1 + taxRate / 100) : amount * (1 + taxRate / 100);
}

/**
 * Checks the price tables as the server does, so that errors show while typing. Keys: "<group>.<index>.<field>"
 * and "<group>" for a group that needs prices; codes as the Admin API (first, order, min, max, type, required).
 */
export function priceErrors(state: PriceEdit, requiredGroups: readonly string[]): Record<string, string> {
  const errors: Record<string, string> = {};
  for (const [group, rows] of Object.entries(state)) {
    let previous: number | null = null;
    rows.forEach((row, index) => {
      const key = `${group}.${index}`;
      const from = parseNumber(row.from);
      if (typeof from !== 'number' || !Number.isInteger(from)) {
        errors[`${key}.from`] = 'type';
      } else if (index === 0 && from !== 1) {
        errors[`${key}.from`] = 'first';
      } else if (previous !== null && from <= previous) {
        errors[`${key}.from`] = 'order';
      }
      previous = typeof from === 'number' ? from : previous;

      const price = parseNumber(row.price);
      if (price === null) {
        errors[`${key}.price`] = 'required';
      } else if (typeof price !== 'number') {
        errors[`${key}.price`] = 'type';
      } else if (price <= 0) {
        errors[`${key}.price`] = 'min';
      }
      for (const name of ['pseudoPrice', 'percent', 'regulationPrice'] as const) {
        const value = parseNumber(row[name]);
        if (typeof value === 'string') {
          errors[`${key}.${name}`] = 'type';
        } else if (value !== null && value < 0) {
          errors[`${key}.${name}`] = 'min';
        } else if (name === 'percent' && value !== null && value > 100) {
          errors[`${key}.${name}`] = 'max';
        }
      }
    });
  }
  for (const group of requiredGroups) {
    if ((state[group] ?? []).length === 0) {
      errors[group] = 'required';
    }
  }
  return errors;
}

/** Errors of priceErrors() without the empty fields, for a form nobody has filled in yet. */
export function withoutMissing(errors: Record<string, string>): Record<string, string> {
  return Object.fromEntries(Object.entries(errors).filter(([, code]) => code !== 'required'));
}

/**
 * Steps whose price is not lower than the price of the step before, as the server reports them in priceWarnings.
 * A hint only (decided 19.12.2026): the Ext JS grid refused such prices, here saving stays possible. Keys
 * "<group>.<index>", value: "from" of the step before.
 */
export function priceWarnings(state: PriceEdit): Record<string, string> {
  const warnings: Record<string, string> = {};
  for (const [group, rows] of Object.entries(state)) {
    rows.forEach((row, index) => {
      const before = rows[index - 1];
      if (!before) {
        return;
      }
      const price = parseNumber(row.price);
      const previous = parseNumber(before.price);
      if (typeof price === 'number' && typeof previous === 'number' && price >= previous) {
        warnings[`${group}.${index}`] = before.from;
      }
    });
  }
  return warnings;
}

/** Price rows for the request (all groups, in the order of the customer groups). */
export function pricesBody(state: PriceEdit, groupOrder: readonly string[]): Array<Record<string, unknown>> {
  const body: Array<Record<string, unknown>> = [];
  const groups = [...groupOrder, ...Object.keys(state).filter((key) => !groupOrder.includes(key))];
  for (const group of groups) {
    for (const row of state[group] ?? []) {
      body.push({
        customerGroupKey: group,
        from: parseNumber(row.from),
        price: parseNumber(row.price),
        pseudoPrice: parseNumber(row.pseudoPrice),
        percent: parseNumber(row.percent),
        regulationPrice: parseNumber(row.regulationPrice),
      });
    }
  }
  return body;
}

/**
 * Field errors of a 422 answer split by part of the page: "attributes.x" and "prices.<index>.x" (mapped to
 * "<group>.<index in group>.x" with the rows sent) and "prices.<group>"; other fields stay as they are.
 */
export function splitErrors(
  errors: readonly FieldError[] | undefined,
  sentPrices: ReadonlyArray<Record<string, unknown>> = [],
): { article: Record<string, string>; attributes: Record<string, string>; prices: Record<string, string> } {
  const result = { article: {} as Record<string, string>, attributes: {} as Record<string, string>, prices: {} as Record<string, string> };
  const positions: string[] = [];
  const counters: Record<string, number> = {};
  for (const row of sentPrices) {
    const group = String(row.customerGroupKey);
    counters[group] = (counters[group] ?? -1) + 1;
    positions.push(`${group}.${counters[group]}`);
  }
  for (const error of errors ?? []) {
    if (error.field.startsWith('attributes.')) {
      result.attributes[error.field.slice(11)] = error.code;
      continue;
    }
    const row = /^prices\.(\d+)\.(\w+)$/.exec(error.field);
    if (row) {
      const position = positions[Number(row[1])];
      if (position !== undefined) {
        result.prices[`${position}.${row[2]}`] = error.code;
        continue;
      }
    }
    if (error.field.startsWith('prices.')) {
      result.prices[error.field.slice(7)] = error.code;
    } else {
      result.article[error.field] = error.code;
    }
  }
  return result;
}
