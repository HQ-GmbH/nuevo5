// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Taxes with their rules, customer groups, price groups. In the classic backend they are forms of the basic settings
// without menu entries of their own, therefore only extra pages.

const AFTER = [{ controller: 'Config', action: 'Index' }];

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
  extraPages: [
    { route: 'taxes', label: 'taxes.nav', after: AFTER, order: 110 },
    { route: 'customer-groups', label: 'customerGroups.nav', after: AFTER, order: 120 },
    { route: 'price-groups', label: 'priceGroups.nav', after: AFTER, order: 130 },
  ],
  navTexts: {
    de: { taxes: { nav: 'Steuern' }, customerGroups: { nav: 'Kundengruppen' }, priceGroups: { nav: 'Preisgruppen' } },
    en: { taxes: { nav: 'Taxes' }, customerGroups: { nav: 'Customer groups' }, priceGroups: { nav: 'Price groups' } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared'), () => import('../datev/i18n')],
} satisfies AdminModule;
