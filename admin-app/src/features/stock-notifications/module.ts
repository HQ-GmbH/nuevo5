// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Who wants to know when an article is available again (docs/backend/stock-notifications.md)

export default {
  routes: [
    { path: '/stock-notifications', name: 'stock-notifications', component: () => import('./StockNotificationsView.vue') },
  ],
  classicPages: [
    { controller: 'Notification', action: 'Index', route: 'stock-notifications' },
  ],
  navPages: [
    { route: 'stock-notifications', area: 'reports', order: 40 },
  ],
  navTexts: {
    de: { nav: { pages: { 'stock-notifications': { label: 'E-Mail-Benachrichtigung', hint: 'Nachfrage nach ausverkauften Artikeln', was: 'Marketing' } } } },
    en: { nav: { pages: { 'stock-notifications': { label: 'Email notification', hint: 'Demand for sold-out items', was: 'Marketing' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
