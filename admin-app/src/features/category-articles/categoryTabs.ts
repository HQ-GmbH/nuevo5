// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { CategoryTab } from '../categories/categoryTabs';

export default [
  { key: 'articles', title: 'categoryArticles.tab.articles', order: 10, component: () => import('./CategoryArticlesTab.vue') },
  { key: 'listing', title: 'categoryArticles.tab.listing', order: 20, component: () => import('./CategoryListingTab.vue') },
  { key: 'order', title: 'categoryArticles.tab.order', order: 30, component: () => import('./CategoryOrderTab.vue') },
] satisfies CategoryTab[];
