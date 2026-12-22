// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Maintenance runs: SEO URLs, sitemap, search index, recommendations, warm-up, repair of the categories
// (docs/backend/maintenance-runs.md). The menu entry of the classic module belongs to the module "caches".

export default {
  routes: [{ path: '/maintenance', name: 'maintenance-runs', component: () => import('./MaintenanceView.vue') }],
  extraPages: [{ route: 'maintenance-runs', label: 'maintenanceNav.title', after: [{ controller: 'Performance', action: 'Index' }], order: 30 }],
  navTexts: {
    de: { maintenanceNav: { title: 'Wartungsläufe' } },
    en: { maintenanceNav: { title: 'Maintenance runs' } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
