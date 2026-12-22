// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Orders (C3b, preview): list with batch processing, order page

export default {
  routes: [
    { path: '/orders', name: 'orders', component: () => import('./OrdersView.vue') },
    { path: '/orders/batch-runs/:id(\\d+)?', name: 'order-batch-runs', component: () => import('./OrderBatchRunsView.vue'), props: true },
    { path: '/orders/:id(\\d+)', name: 'order', component: () => import('./OrderDetailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Order', action: 'Index', route: 'orders' },
  ],
  // Customer texts: names, salutations and the address form; hints of the background processing
  messages: [() => import('./i18n'), () => import('../customers/i18n'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
