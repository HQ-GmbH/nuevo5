// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Articles with missing manufacturer details (GPSR, R4)

export default {
  routes: [
    { path: '/legal/gpsr', name: 'gpsr', component: () => import('./GpsrView.vue') },
  ],
  navPages: [
    { route: 'gpsr', area: 'articles', order: 90, rights: [['article', 'read']] },
  ],
  navTexts: {
    de: { nav: { pages: { gpsr: { label: 'Herstellerangaben (GPSR)', hint: 'Fehlende Pflichtangaben finden' } } } },
    en: { nav: { pages: { gpsr: { label: 'Manufacturer details (GPSR)', hint: 'Find missing mandatory details' } } } },
  },
  messages: [() => import('./i18n')],
} satisfies AdminModule;
