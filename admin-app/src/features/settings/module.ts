// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Settings: overview with search and the generic forms. The classic entry stays until all areas (taxes, countries …)
// have a page; other modules add theirs with "settingsPages" in their module.ts (docs/backend/settings.md).

export default {
  routes: [
    { path: '/settings', name: 'settings', component: () => import('./SettingsView.vue') },
    { path: '/settings/:name', name: 'settings-form', component: () => import('./SettingsFormView.vue'), props: true },
  ],
  classicPages: [{ controller: 'Config', action: 'Index', route: 'settings', preview: true }],
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
