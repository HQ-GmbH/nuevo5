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
  navPages: [
    { route: 'customers', area: 'customers', order: 10 },
    { route: 'customer-new', area: 'customers', order: 20 },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          customers: { label: 'Kundenliste', hint: 'Kunden suchen und bearbeiten' },
          'customer-new': { label: 'Anlegen', hint: 'Neues Kundenkonto erfassen' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          customers: { label: 'Customer list', hint: 'Search and edit customers' },
          'customer-new': { label: 'Create', hint: 'Add a new customer account' },
        },
      },
    },
  },
  messages: [() => import('../../i18n/shared'), () => import('../../extensions/i18nLists'), () => import('./i18n'), () => import('../../i18n/charts'), () => import('../../extensions/i18n'), () => import('../../extensions/i18nRecord')],
} satisfies AdminModule;
