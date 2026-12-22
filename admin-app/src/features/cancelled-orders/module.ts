// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Cancelled orders (C3b7, preview). The classic entry CanceledOrder/Index stays: the page does not cover its analysis.

export default {
  routes: [
    { path: '/orders/cancelled', name: 'cancelled-orders', component: () => import('./CancelledOrdersView.vue') },
  ],
  navPages: [
    { route: 'cancelled-orders', area: 'orders', order: 30, rights: [['canceledorder', 'read']] },
  ],
  navTexts: {
    de: { nav: { pages: { 'cancelled-orders': { label: 'Abgebrochene Bestellungen', hint: 'Prüfen und in Bestellung umwandeln', was: 'Abbruch-Analyse' } } } },
    en: { nav: { pages: { 'cancelled-orders': { label: 'Canceled orders', hint: 'Check and convert to orders', was: 'Cancellation analysis' } } } },
  },
  messages: [() => import('./i18n'), () => import('../orders/i18n'), () => import('../customers/i18n')],
} satisfies AdminModule;
