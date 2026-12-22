// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Shops and language shops. In the classic backend a form of the basic settings without a menu entry of its own.

export default {
  routes: [
    { path: '/shops', name: 'shops', component: () => import('./ShopsView.vue') },
    { path: '/shops/new', name: 'shop-new', component: () => import('./ShopDetailView.vue') },
    { path: '/shops/:id(\\d+)', name: 'shop', component: () => import('./ShopDetailView.vue'), props: true },
  ],
  settingsPages: [{ form: 'Shop', route: 'shops' }],
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
