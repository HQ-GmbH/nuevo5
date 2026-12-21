// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// HQ Enterprise Suche: pages of the bundled plugin HQGmbHEnterpriseSearch, reached through the menu entry of the plugin

export default {
  routes: [
    { path: '/hq-enterprise-search', name: 'hq-enterprise-search', component: () => import('./EnterpriseSearchView.vue') },
    { path: '/hq-enterprise-search/synonym-groups/new', name: 'hq-synonym-group-new', component: () => import('./SynonymGroupDetailView.vue') },
    { path: '/hq-enterprise-search/synonym-groups/:id(\\d+)', name: 'hq-synonym-group', component: () => import('./SynonymGroupDetailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'HQGmbHEnterpriseSearch', route: 'hq-enterprise-search' },
  ],
  messages: [() => import('./i18n')],
} satisfies AdminModule;
