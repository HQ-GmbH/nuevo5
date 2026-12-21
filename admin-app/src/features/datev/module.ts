// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// DATEV export: export page and settings (docs/handbuch/datev-export.md)

export default {
  routes: [
    { path: '/datev', name: 'datev-export', component: () => import('./DatevExportView.vue') },
    { path: '/datev/settings', name: 'datev-settings', component: () => import('./DatevSettingsView.vue') },
  ],
  extraPages: [
    { route: 'datev-export', label: 'datev.nav', after: [{ controller: 'Order', action: 'Index' }], order: 50 },
    { route: 'datev-settings', label: 'datev.navSettings', after: [{ controller: 'Payment', action: 'Index' }, { controller: 'Config', action: 'Index' }], order: 60 },
  ],
  navTexts: {
    de: { datev: { nav: 'DATEV-Export', navSettings: 'DATEV-Einstellungen' } },
    en: { datev: { nav: 'DATEV export', navSettings: 'DATEV settings' } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
