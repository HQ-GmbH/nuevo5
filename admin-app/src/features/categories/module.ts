// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Category tree and master data; articles, listing, order by hand and duplicating come from ../category-articles.

export default {
  routes: [
    { path: '/categories', name: 'categories', component: () => import('./CategoriesView.vue') },
    { path: '/categories/new', name: 'category-new', component: () => import('./CategoryDetailView.vue') },
    { path: '/categories/:id(\\d+)', name: 'category', component: () => import('./CategoryDetailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Category', action: 'Index', route: 'categories' },
  ],
  navPages: [
    { route: 'categories', area: 'articles', order: 30 },
  ],
  navTexts: {
    de: { nav: { pages: { categories: { label: 'Kategorien', hint: 'Shop-Navigation aufbauen' } } } },
    en: { nav: { pages: { categories: { label: 'Categories', hint: 'Build the shop navigation' } } } },
  },
  messages: [() => import('./i18n'), () => import('../category-articles/i18n'), () => import('../../i18n/shared'), () => import('../../extensions/i18n'), () => import('../../extensions/i18nRecord')],
} satisfies AdminModule;
