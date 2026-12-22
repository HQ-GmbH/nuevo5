// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Caches, performance settings and sitemap (docs/backend/caches.md). Rebuilding the indexes, repairing the categories
// and warming up the caches: module "maintenance-runs".

export default {
  routes: [
    { path: '/caches', name: 'caches', component: () => import('./CachesView.vue') },
    { path: '/performance', name: 'performance-settings', component: () => import('./PerformanceView.vue') },
    { path: '/sitemap', name: 'sitemap', component: () => import('./SitemapView.vue') },
  ],
  classicPages: [{ controller: 'Performance', action: 'Index', route: 'caches' }],
  settingsPages: [
    { form: 'Performance', route: 'performance-settings' },
    { form: 'Sitemap', route: 'sitemap' },
  ],
  navPages: [
    { route: 'caches', area: 'settings', group: 'system', order: 50 },
    { route: 'performance-settings', area: 'settings', group: 'system', order: 55, rights: [['performance', 'read']], listed: false },
    { route: 'sitemap', area: 'settings', group: 'shop', order: 85, rights: [['performance', 'read']], listed: false },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          caches: { label: 'Performance', hint: 'Cache und Geschwindigkeit' },
          'performance-settings': { label: 'Performance-Einstellungen', hint: 'Seiten-Cache, SEO-URLs und Topseller einstellen', was: 'Performance' },
          sitemap: { label: 'Sitemap', hint: 'Liste aller Seiten für Suchmaschinen', was: 'Performance' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          caches: { label: 'Performance', hint: 'Cache and speed' },
          'performance-settings': { label: 'Performance settings', hint: 'Set up page cache, SEO URLs and top sellers', was: 'Performance' },
          sitemap: { label: 'Sitemap', hint: 'List of all pages for search engines', was: 'Performance' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('../settings/i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
