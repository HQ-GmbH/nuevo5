// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Taxes with their rules, customer groups, price groups. In the classic backend they are forms of the basic settings
// without menu entries of their own, and open from the settings here as well.

export default {
  routes: [
    { path: '/taxes', name: 'taxes', component: () => import('./TaxesView.vue') },
    { path: '/taxes/new', name: 'tax-new', component: () => import('./TaxDetailView.vue') },
    { path: '/taxes/:id(\\d+)', name: 'tax', component: () => import('./TaxDetailView.vue'), props: true },
    { path: '/customer-groups', name: 'customer-groups', component: () => import('./CustomerGroupsView.vue') },
    { path: '/customer-groups/new', name: 'customer-group-new', component: () => import('./CustomerGroupDetailView.vue') },
    { path: '/customer-groups/:id(\\d+)', name: 'customer-group', component: () => import('./CustomerGroupDetailView.vue'), props: true },
    { path: '/price-groups', name: 'price-groups', component: () => import('./PriceGroupsView.vue') },
    { path: '/price-groups/new', name: 'price-group-new', component: () => import('./PriceGroupDetailView.vue') },
    { path: '/price-groups/:id(\\d+)', name: 'price-group', component: () => import('./PriceGroupDetailView.vue'), props: true },
  ],
  settingsPages: [
    { form: 'Tax', route: 'taxes' },
    { form: 'CustomerGroup', route: 'customer-groups' },
    { form: 'PriceGroup', route: 'price-groups' },
  ],
  messages: [() => import('./i18n'), () => import('../../i18n/shared'), () => import('../datev/i18n')],
} satisfies AdminModule;
