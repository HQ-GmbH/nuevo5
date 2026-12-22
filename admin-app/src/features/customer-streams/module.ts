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
  navPages: [
    { route: 'customer-streams', area: 'customers', order: 30, rights: [['customerstream', 'read']] },
  ],
  navTexts: {
    de: { nav: { pages: { 'customer-streams': { label: 'Customer Streams', hint: 'Kunden nach Kriterien gruppieren' } } } },
    en: { nav: { pages: { 'customer-streams': { label: 'Customer Streams', hint: 'Group customers by criteria' } } } },
  },
  messages: [() => import('../../i18n/shared'), () => import('./i18n'), () => import('../customers/i18n'), () => import('../../i18n/charts')],
} satisfies AdminModule;
