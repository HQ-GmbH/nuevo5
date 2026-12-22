// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Product exports for price portals and marketplaces (docs/backend/product-exports.md)

export default {
  routes: [
    { path: '/product-exports', name: 'product-exports', component: () => import('./ProductExportsView.vue') },
    { path: '/product-exports/new', name: 'product-export-new', component: () => import('./ProductExportView.vue') },
    { path: '/product-exports/:id(\\d+)', name: 'product-export', component: () => import('./ProductExportView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'ProductFeed', action: 'Index', route: 'product-exports' },
  ],
  navPages: [
    { route: 'product-exports', area: 'marketing', order: 60 },
  ],
  navTexts: {
    de: { nav: { pages: { 'product-exports': { label: 'Produktexporte', hint: 'Daten für Preisportale' } } } },
    en: { nav: { pages: { 'product-exports': { label: 'Product exports', hint: 'Data for price portals' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
