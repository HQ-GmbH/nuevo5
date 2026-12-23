// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Banners of categories and the partner program (docs/backend/banners-partners.md)

export default {
  routes: [
    { path: '/banners', name: 'banners', component: () => import('./BannersView.vue') },
    { path: '/banners/new', name: 'banner-new', component: () => import('./BannerView.vue') },
    { path: '/banners/:id(\\d+)', name: 'banner', component: () => import('./BannerView.vue'), props: true },
    { path: '/partners', name: 'partners', component: () => import('./PartnersView.vue') },
    { path: '/partners/new', name: 'partner-new', component: () => import('./PartnerView.vue') },
    { path: '/partners/:id(\\d+)', name: 'partner', component: () => import('./PartnerView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Banner', action: 'Index', route: 'banners' },
    { controller: 'Partner', action: 'Index', route: 'partners' },
  ],
  navPages: [
    { route: 'banners', area: 'marketing', order: 20 },
    { route: 'partners', area: 'marketing', order: 70 },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          banners: { label: 'Banner', hint: 'Werbeflächen in Kategorien' },
          partners: { label: 'Partnerprogramm', hint: 'Partnerlinks und Provisionen' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          banners: { label: 'Banners', hint: 'Ad spaces in categories' },
          partners: { label: 'Partner program', hint: 'Partner links and commissions' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared'), () => import('../../i18n/charts')],
} satisfies AdminModule;
