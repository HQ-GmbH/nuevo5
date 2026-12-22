// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Traffic light of the shop and the warning if the cron jobs stop (docs/backend/system-check.md). The classic backend
// has nothing like it.

export default {
  routes: [{ path: '/system-checks', name: 'system-checks', component: () => import('./SystemChecksView.vue') }],
  extraPages: [{ route: 'system-checks', label: 'systemChecksNav.title', after: [{ controller: 'Systeminfo', action: 'Index' }], order: 5 }],
  navTexts: {
    de: { systemChecksNav: { title: 'Systemprüfung' } },
    en: { systemChecksNav: { title: 'System check' } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
