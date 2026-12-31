// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Orders (C3b, preview): list with batch processing, order page

export default {
  routes: [
    { path: '/orders', name: 'orders', component: () => import('./OrdersView.vue') },
    { path: '/orders/batch-runs/:id(\\d+)?', name: 'order-batch-runs', component: () => import('./OrderBatchRunsView.vue'), props: true },
    { path: '/orders/withdrawals', name: 'unassigned-withdrawals', component: () => import('./UnassignedWithdrawalsView.vue') },
    { path: '/orders/:id(\\d+)', name: 'order', component: () => import('./OrderDetailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Order', action: 'Index', route: 'orders' },
  ],
  navPages: [
    // own right: the classic entry hangs below "Kunden" and is missing for roles without rights for customers
    { route: 'orders', area: 'orders', order: 10, rights: [['order', 'read']] },
    { route: 'order-batch-runs', area: 'orders', order: 20, rights: [['order', 'read']] },
    { route: 'unassigned-withdrawals', area: 'orders', order: 25, rights: [['order', 'read']] },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          orders: { label: 'Alle Bestellungen', hint: 'Suchen, prüfen, Status ändern', was: 'Kunden' },
          'order-batch-runs': { label: 'Stapelläufe', hint: 'Viele Bestellungen auf einmal' },
          'unassigned-withdrawals': { label: 'Widerrufe ohne Bestellung', hint: 'Zum Beispiel mit vertippter Bestellnummer' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          orders: { label: 'All orders', hint: 'Search, check, change status', was: 'Customers' },
          'order-batch-runs': { label: 'Batch runs', hint: 'Many orders at once' },
          'unassigned-withdrawals': { label: 'Withdrawals without an order', hint: 'For example with a mistyped order number' },
        },
      },
    },
  },
  // Customer texts: names, salutations and the address form; hints of the background processing
  messages: [() => import('../../i18n/shared'), () => import('../../extensions/i18nLists'), () => import('./i18n'), () => import('../customers/i18n'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
