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
  navPages: [
    { route: 'manufacturers', area: 'articles', order: 40 },
    { route: 'premiums', area: 'marketing', order: 40 },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          manufacturers: { label: 'Hersteller', hint: 'Marken und Herstellerseiten' },
          premiums: { label: 'Prämienartikel', hint: 'Zugaben ab Bestellwert' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          manufacturers: { label: 'Manufacturers', hint: 'Brands and brand pages' },
          premiums: { label: 'Premium items', hint: 'Free gifts from an order value' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
