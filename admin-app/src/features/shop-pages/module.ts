// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Shop pages and page groups (docs/backend/shop-pages.md)

export default {
  routes: [
    { path: '/shop-pages', name: 'shop-pages', component: () => import('./ShopPagesView.vue') },
    { path: '/shop-pages/all', name: 'shop-page-list', component: () => import('./ShopPageListView.vue') },
    { path: '/shop-pages/new', name: 'shop-page-new', component: () => import('./ShopPageView.vue') },
    { path: '/shop-pages/:id(\\d+)', name: 'shop-page', component: () => import('./ShopPageView.vue'), props: true },
    { path: '/shop-pages/groups', name: 'page-groups', component: () => import('./PageGroupsView.vue') },
    { path: '/shop-pages/groups/new', name: 'page-group-new', component: () => import('./PageGroupView.vue') },
    { path: '/shop-pages/groups/:id(\\d+)', name: 'page-group', component: () => import('./PageGroupView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Site', action: 'Index', route: 'shop-pages' },
  ],
  settingsPages: [
    { form: 'PageGroup', route: 'page-groups' },
  ],
  navPages: [
    { route: 'shop-pages', area: 'content', order: 10 },
  ],
  navTexts: {
    de: { nav: { pages: { 'shop-pages': { label: 'Shopseiten', hint: 'AGB, Impressum, Infoseiten' } } } },
    en: { nav: { pages: { 'shop-pages': { label: 'Shop pages', hint: 'Terms, legal notice, info pages' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
