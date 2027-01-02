// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { Problem } from '../../api/client';
import type { CancelledOrder, ContactVoucher } from '../../api/types/cancelled-orders';
import type { Shop } from '../../api/types/common';
import { shopTitle } from '../../composables/useShops';
import { formatDate, formatMoney, formatPercent } from '../../format';

/** Orders deleted with one request */
export const DELETE_LIMIT = 100;

/** Tabs with figures and the reports they show; two of them by day and by month */
export const FIGURES = {
  history: ['cancelled-orders-daily', 'cancelled-orders-monthly'],
  payments: ['cancelled-payment-methods'],
  baskets: ['baskets-daily', 'baskets-monthly'],
  articles: ['basket-articles'],
  exits: ['exit-pages'],
} as const;
export type FigureTab = keyof typeof FIGURES;
export const TABS = ['orders', ...(Object.keys(FIGURES) as FigureTab[])] as const;
export type Tab = (typeof TABS)[number];

/** Tab of the report in the address; without or with an unknown one the list of orders. */
export function tabOf(report: unknown): Tab {
  return (Object.keys(FIGURES) as FigureTab[]).find((tab) => (FIGURES[tab] as readonly unknown[]).includes(report)) ?? 'orders';
}

export function customerName(customer: CancelledOrder['customer']): string {
  if (customer === null) {
    return '';
  }
  const name = `${customer.firstname} ${customer.lastname}`.trim();
  if (customer.company) {
    return `${customer.company}${name ? ` (${name})` : ''}`;
  }
  return name || customer.email;
}

/** Name of the shop as everywhere in the backend; the one of the answer while the shops are loading or if it is gone. */
export function shopName(shop: CancelledOrder['shop'], shops: readonly Shop[]): string {
  const known = shops.find(({ id }) => id === shop?.id);

  return known ? shopTitle(known, shops) : shop?.name ?? '';
}

export type Translate = (key: string, values?: Record<string, unknown>) => string;

/** Name of a voucher with its value and last day, e.g. "Comeback (10 %, until 31.01.2027)". */
export function voucherTitle(voucher: ContactVoucher, currency: string, locale: string, t: Translate): string {
  const value = voucher.percental ? formatPercent(voucher.value, locale) : formatMoney(voucher.value, currency, locale);
  return voucher.validTo === null
    ? t('cancelledOrders.contact.voucherItem', { name: voucher.name, value })
    : t('cancelledOrders.contact.voucherItemUntil', { name: voucher.name, value, date: formatDate(voucher.validTo, locale) });
}

/** Message key for a mail that was not sent. */
export function contactError(problem: Problem): string | null {
  return ['already_sent', 'customer_missing', 'voucher_unavailable', 'template_missing', 'send_failed'].includes(problem.code ?? '')
    ? `cancelledOrders.contact.error.${problem.code}`
    : problem.status === 404 ? 'cancelledOrders.gone' : null;
}

/** Message key and parameters for a failed conversion of a cancelled order. */
export function convertError(problem: Problem | null): { key: string; params: Record<string, string> } {
  if (problem?.status === 409 && problem.code === 'not_enough_stock') {
    return { key: 'cancelledOrders.notEnoughStock', params: { numbers: (problem.numbers ?? []).join(', ') } };
  }
  if (problem?.status === 409 && problem.code === 'customer_missing') {
    return { key: 'cancelledOrders.customerMissing', params: {} };
  }
  if (problem?.status === 409 && problem.code === 'negative_amount') {
    return { key: 'cancelledOrders.negativeAmount', params: {} };
  }
  if (problem?.status === 403) {
    return { key: 'cancelledOrders.forbidden', params: {} };
  }
  if (problem?.status === 404) {
    return { key: 'cancelledOrders.gone', params: {} };
  }
  return { key: 'cancelledOrders.convertFailed', params: {} };
}
