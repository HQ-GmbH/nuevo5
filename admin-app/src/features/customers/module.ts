// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Customers (C3a, preview): list, customer page, new customer

export default {
  routes: [
    { path: '/customers', name: 'customers', component: () => import('./CustomersView.vue') },
    { path: '/customers/new', name: 'customer-new', component: () => import('./CustomerDetailView.vue') },
    { path: '/customers/:id(\\d+)', name: 'customer', component: () => import('./CustomerDetailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Customer', action: 'Index', route: 'customers' },
    { controller: 'Customer', action: 'Detail', route: 'customer-new' },
  ],
  messages: [() => import('./i18n'), () => import('../../i18n/charts')],
} satisfies AdminModule;
