// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Customer streams (C3a6, preview)

export default {
  routes: [
    { path: '/customer-streams', name: 'customer-streams', component: () => import('./CustomerStreamsView.vue') },
    { path: '/customer-streams/new', name: 'customer-stream-new', component: () => import('./CustomerStreamDetailView.vue') },
    { path: '/customer-streams/:id(\\d+)', name: 'customer-stream', component: () => import('./CustomerStreamDetailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Customer', action: 'customer_stream', route: 'customer-streams' },
  ],
  extraPages: [
    { route: 'customer-streams', label: 'streams.nav', after: [{ controller: 'Customer', action: 'Index' }], order: 30 },
  ],
  navTexts: {
    de: { streams: { nav: 'Customer Streams (Vorschau)' } },
    en: { streams: { nav: 'Customer streams (preview)' } },
  },
  messages: [() => import('./i18n'), () => import('../customers/i18n'), () => import('../../i18n/charts')],
} satisfies AdminModule;
