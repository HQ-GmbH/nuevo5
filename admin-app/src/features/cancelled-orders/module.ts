// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Cancelled orders (C3b7, preview). The classic entry CanceledOrder/Index stays: the page does not cover its analysis.

export default {
  routes: [
    { path: '/orders/cancelled', name: 'cancelled-orders', component: () => import('./CancelledOrdersView.vue') },
  ],
  extraPages: [
    { route: 'cancelled-orders', label: 'cancelledOrders.nav', after: [{ controller: 'Order', action: 'Index' }, { controller: 'CanceledOrder', action: 'Index' }], order: 40 },
  ],
  navTexts: {
    de: { cancelledOrders: { nav: 'Abgebrochene Bestellungen (Vorschau)' } },
    en: { cancelledOrders: { nav: 'Cancelled orders (preview)' } },
  },
  messages: [() => import('./i18n'), () => import('../orders/i18n'), () => import('../customers/i18n')],
} satisfies AdminModule;
