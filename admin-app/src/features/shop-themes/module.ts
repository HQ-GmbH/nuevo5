// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Themes of the shops (docs/backend/shop-themes.md)

export default {
  routes: [
    { path: '/shop-themes', name: 'shop-themes', component: () => import('./ShopThemesView.vue') },
    { path: '/shop-themes/settings', name: 'shop-themes-settings', component: () => import('./ThemeSettingsView.vue') },
    { path: '/shop-themes/:id(\\d+)', name: 'shop-theme', component: () => import('./ThemeConfigView.vue'), props: true },
  ],
  classicPages: [{ controller: 'Theme', action: 'Index', route: 'shop-themes' }],
  navPages: [
    { route: 'shop-themes', area: 'settings', group: 'shop', order: 30 },
  ],
  navTexts: {
    de: { nav: { pages: { 'shop-themes': { label: 'Theme Manager', hint: 'Aussehen des Shops' } } } },
    en: { nav: { pages: { 'shop-themes': { label: 'Theme Manager', hint: 'Appearance of the shop' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
