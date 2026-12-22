// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Manufacturers and premium articles (docs/backend/manufacturers.md)

export default {
  routes: [
    { path: '/manufacturers', name: 'manufacturers', component: () => import('./ManufacturersView.vue') },
    { path: '/manufacturers/new', name: 'manufacturer-new', component: () => import('./ManufacturerView.vue') },
    { path: '/manufacturers/:id(\\d+)', name: 'manufacturer', component: () => import('./ManufacturerView.vue'), props: true },
    { path: '/premiums', name: 'premiums', component: () => import('./PremiumsView.vue') },
    { path: '/premiums/new', name: 'premium-new', component: () => import('./PremiumView.vue') },
    { path: '/premiums/:id(\\d+)', name: 'premium', component: () => import('./PremiumView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Supplier', action: 'Index', route: 'manufacturers' },
    { controller: 'Premium', action: 'Index', route: 'premiums' },
  ],
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
