// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Maintenance runs: SEO URLs, sitemap, search index, recommendations, warm-up, repair of the categories
// (docs/backend/maintenance-runs.md). The menu entry of the classic module belongs to the module "caches".

export default {
  routes: [{ path: '/maintenance', name: 'maintenance-runs', component: () => import('./MaintenanceView.vue') }],
  navPages: [
    { route: 'maintenance-runs', area: 'settings', group: 'system', order: 40, rights: [['performance', 'read']] },
  ],
  navTexts: {
    de: { nav: { pages: { 'maintenance-runs': { label: 'Wartungsläufe', hint: 'Suchindex, SEO-Adressen, Sitemap', was: 'Performance' } } } },
    en: { nav: { pages: { 'maintenance-runs': { label: 'Maintenance runs', hint: 'Search index, SEO URLs, sitemap', was: 'Performance' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
