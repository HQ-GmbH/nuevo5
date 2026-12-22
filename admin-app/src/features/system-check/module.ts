// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Traffic light of the shop and the warning if the cron jobs stop (docs/backend/system-check.md). The classic backend
// has nothing like it.

export default {
  routes: [{ path: '/system-checks', name: 'system-checks', component: () => import('./SystemChecksView.vue') }],
  navPages: [
    { route: 'system-checks', area: 'settings', group: 'system', order: 65, rights: [['systeminfo', 'read']] },
  ],
  navTexts: {
    de: { nav: { pages: { 'system-checks': { label: 'Systemprüfung', hint: 'Zustand des Shops mit Empfehlungen' } } } },
    en: { nav: { pages: { 'system-checks': { label: 'System check', hint: 'State of the shop with advice' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
