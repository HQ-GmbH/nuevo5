// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Shipping methods and holidays (docs/backend/shipping-methods.md)

export default {
  routes: [
    { path: '/shipping-methods', name: 'shipping-methods', component: () => import('./ShippingMethodsView.vue') },
    { path: '/shipping-methods/new', name: 'shipping-method-new', component: () => import('./ShippingMethodView.vue') },
    { path: '/shipping-methods/:id(\\d+)', name: 'shipping-method', component: () => import('./ShippingMethodView.vue'), props: true },
    { path: '/holidays', name: 'holidays', component: () => import('./HolidaysView.vue') },
  ],
  classicPages: [
    { controller: 'Shipping', action: 'Index', route: 'shipping-methods' },
  ],
  navPages: [
    { route: 'shipping-methods', area: 'settings', group: 'sales', order: 20 },
    { route: 'holidays', area: 'settings', group: 'sales', order: 40, rights: [['shipping', 'read']], listed: false },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          'shipping-methods': { label: 'Versandkosten', hint: 'Versandarten und Preise' },
          holidays: { label: 'Feiertage', hint: 'Tage ohne Versand', was: 'Versandkosten' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          'shipping-methods': { label: 'Shipping costs', hint: 'Shipping methods and prices' },
          holidays: { label: 'Holidays', hint: 'Days without shipping', was: 'Shipping costs' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
