// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Report after the change from Shopware 5 (docs/backend/migration-report.md). The migration assistant leads here.

export default {
  routes: [{ path: '/migration-report', name: 'migration-report', component: () => import('./MigrationReportView.vue') }],
  navPages: [
    { route: 'migration-report', area: 'settings', group: 'shop', order: 6, rights: [['config', 'read']], listed: false },
  ],
  navTexts: {
    de: { nav: { pages: { 'migration-report': { label: 'Prüfbericht zum Umstieg', hint: 'Was nach dem Umstieg von Shopware 5 stimmt und was offen ist' } } } },
    en: { nav: { pages: { 'migration-report': { label: 'Migration report', hint: 'What is right after the change from Shopware 5 and what is open' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
