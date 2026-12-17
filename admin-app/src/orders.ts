// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Orders (C3b1): filter panel of the order list, as in the Ext JS order module.

export interface OrderFilterState {
  from: string;
  to: string;
  orderStatusId: number | null;
  paymentStatusId: number | null;
  paymentId: number | null;
  dispatchId: number | null;
  shopId: number | null;
  customerGroupKey: string | null;
  partnerId: string | null;
  billingCountryId: number | null;
  shippingCountryId: number | null;
  supplierId: number | null;
  articleNumber: string;
}

export function emptyOrderFilters(): OrderFilterState {
  return {
    from: '',
    to: '',
    orderStatusId: null,
    paymentStatusId: null,
    paymentId: null,
    dispatchId: null,
    shopId: null,
    customerGroupKey: null,
    partnerId: null,
    billingCountryId: null,
    shippingCountryId: null,
    supplierId: null,
    articleNumber: '',
  };
}

const DATE = /^(\d{4})-(\d{2})-(\d{2})$/;

/** The day after a date ("2026-02-28" → "2026-03-01"), so that "to" includes the whole day; null if invalid. */
export function nextDay(value: string): string | null {
  const match = DATE.exec(value);
  if (match === null) {
    return null;
  }
  const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]) + 1));

  return date.toISOString().slice(0, 10);
}

/** Filter panel to operator filters of the list schema (GET /v1/orders/schema). */
export function orderOperatorFilters(state: OrderFilterState): Record<string, Record<string, string | number | null>> {
  const filters: Record<string, Record<string, string | number | null>> = {};
  if (DATE.test(state.from)) {
    filters.orderTime = { gte: state.from };
  }
  const to = nextDay(state.to);
  if (to !== null) {
    filters.orderTime = { ...filters.orderTime, lt: to };
  }
  const equal = {
    orderStatusId: state.orderStatusId,
    paymentStatusId: state.paymentStatusId,
    paymentId: state.paymentId,
    dispatchId: state.dispatchId,
    shopId: state.shopId,
    customerGroupKey: state.customerGroupKey,
    partnerId: state.partnerId,
    billingCountryId: state.billingCountryId,
    shippingCountryId: state.shippingCountryId,
    supplierId: state.supplierId,
  };
  for (const [key, value] of Object.entries(equal)) {
    if (value !== null && value !== '') {
      filters[key] = { eq: value };
    }
  }
  const articleNumber = state.articleNumber.trim();
  if (articleNumber !== '') {
    filters.articleNumber = { contains: articleNumber };
  }

  return filters;
}

/** Number of filters in use, shown on the filter button. */
export function activeFilterCount(state: OrderFilterState): number {
  const filters = orderOperatorFilters(state);
  const dates = filters.orderTime ? Object.keys(filters.orderTime).length - 1 : 0;

  return Object.keys(filters).length + dates;
}

/** Kind of a position (s_order_details.modus) as translation key; unknown kinds fall back to "other". */
export function positionMode(mode: number): string {
  return ['product', 'premium', 'voucher', 'discount', 'surcharge'][mode] ?? 'other';
}

/** Name of the customer of an order: company, then "Lastname, Firstname"; "–" if there is none. */
export function customerName(customer: { company: string | null; firstname: string; lastname: string }): string {
  const name = [customer.lastname, customer.firstname].filter((part) => part.trim() !== '').join(', ');
  const company = customer.company?.trim() ?? '';

  return name !== '' ? name : company !== '' ? company : '–';
}
