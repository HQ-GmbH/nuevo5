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
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
