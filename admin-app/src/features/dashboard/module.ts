// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Start page: tiles the user chooses and sorts (docs/backend/dashboard.md)

export default {
  routes: [
    { path: '/', name: 'home', component: () => import('./HomeView.vue') },
    { path: '/start-page', name: 'home-settings', component: () => import('./HomeSettingsView.vue') },
  ],
  // DATEV texts: threshold for sales to other EU countries; extensions: tiles of plugins
  messages: [() => import('./i18n'), () => import('../../i18n/shared'), () => import('../datev/i18n'), () => import('../../extensions/i18n')],
} satisfies AdminModule;
