// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Articles with missing manufacturer details (GPSR, R4)

export default {
  routes: [
    { path: '/legal/gpsr', name: 'gpsr', component: () => import('./GpsrView.vue') },
  ],
  extraPages: [
    { route: 'gpsr', label: 'gpsr.nav', after: [{ controller: 'ArticleList', action: 'Index' }, { controller: 'Supplier', action: 'Index' }], order: 20 },
  ],
  navTexts: {
    de: { gpsr: { nav: 'Herstellerangaben (GPSR)' } },
    en: { gpsr: { nav: 'Manufacturer details (GPSR)' } },
  },
  messages: [() => import('./i18n')],
} satisfies AdminModule;
