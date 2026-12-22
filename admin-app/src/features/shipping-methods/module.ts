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
  extraPages: [
    { route: 'holidays', label: 'shippingNav.holidays', after: [{ controller: 'Shipping', action: 'Index' }], order: 10 },
  ],
  navTexts: {
    de: { shippingNav: { holidays: 'Feiertage' } },
    en: { shippingNav: { holidays: 'Holidays' } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
