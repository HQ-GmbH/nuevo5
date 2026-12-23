// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Cancelled orders and abandoned carts (docs/backend/cancelled-orders.md). Takes over the classic module "canceled_order".

export default {
  routes: [
    { path: '/orders/cancelled', name: 'cancelled-orders', component: () => import('./CancelledOrdersView.vue') },
    { path: '/orders/cancelled/:id(\\d+)', name: 'cancelled-order', component: () => import('./CancelledOrderView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'CanceledOrder', action: 'Index', route: 'cancelled-orders' },
  ],
  navPages: [
    { route: 'cancelled-orders', area: 'orders', order: 30, rights: [['canceledorder', 'read']] },
  ],
  navTexts: {
    de: { nav: { pages: { 'cancelled-orders': { label: 'Abgebrochene Bestellungen', hint: 'Auswerten, nachfragen, umwandeln', was: 'Abbruch-Analyse' } } } },
    en: { nav: { pages: { 'cancelled-orders': { label: 'Abandoned orders', hint: 'Analyze, ask, convert', was: 'Cancellation analysis' } } } },
  },
  messages: [() => import('./i18n'), () => import('../orders/i18n'), () => import('../customers/i18n'), () => import('../reports/i18n'), () => import('../../i18n/charts'), () => import('../../i18n/shared')],
} satisfies AdminModule;
