// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Caches, performance settings and sitemap (docs/backend/caches.md). Preview: rebuilding the indexes, repairing the
// category tree and warming up the caches are still in the classic module.

export default {
  routes: [
    { path: '/caches', name: 'caches', component: () => import('./CachesView.vue') },
    { path: '/performance', name: 'performance-settings', component: () => import('./PerformanceView.vue') },
    { path: '/sitemap', name: 'sitemap', component: () => import('./SitemapView.vue') },
  ],
  classicPages: [{ controller: 'Performance', action: 'Index', route: 'caches', preview: true }],
  extraPages: [
    { route: 'performance-settings', label: 'cachesNav.performance', after: [{ controller: 'Performance', action: 'Index' }], order: 10 },
    { route: 'sitemap', label: 'cachesNav.sitemap', after: [{ controller: 'Performance', action: 'Index' }], order: 20 },
  ],
  settingsPages: [
    { form: 'Performance', route: 'performance-settings' },
    { form: 'Sitemap', route: 'sitemap' },
  ],
  navTexts: {
    de: { cachesNav: { performance: 'Performance-Einstellungen', sitemap: 'Sitemap' } },
    en: { cachesNav: { performance: 'Performance settings', sitemap: 'Sitemap' } },
  },
  messages: [() => import('./i18n'), () => import('../settings/i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
