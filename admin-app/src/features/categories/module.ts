// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Category tree and master data. The preview flag goes when articles, listing and manual sorting have moved as well.

export default {
  routes: [
    { path: '/categories', name: 'categories', component: () => import('./CategoriesView.vue') },
    { path: '/categories/new', name: 'category-new', component: () => import('./CategoryDetailView.vue') },
    { path: '/categories/:id(\\d+)', name: 'category', component: () => import('./CategoryDetailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Category', action: 'Index', route: 'categories', preview: true },
  ],
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
