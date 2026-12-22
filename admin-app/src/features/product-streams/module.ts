// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

export default {
  routes: [
    { path: '/product-streams', name: 'product-streams', component: () => import('./ProductStreamsView.vue') },
    { path: '/product-streams/new', name: 'product-stream-new', component: () => import('./ProductStreamDetailView.vue') },
    { path: '/product-streams/:id(\\d+)', name: 'product-stream', component: () => import('./ProductStreamDetailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'ProductStream', action: 'index', route: 'product-streams' },
  ],
  navPages: [
    { route: 'product-streams', area: 'articles', order: 60 },
  ],
  navTexts: {
    de: { nav: { pages: { 'product-streams': { label: 'Product Streams', hint: 'Artikel automatisch gruppieren' } } } },
    en: { nav: { pages: { 'product-streams': { label: 'Product Streams', hint: 'Group items automatically' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/productConditions'), () => import('../../i18n/shared')],
} satisfies AdminModule;
