// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

export default {
  routes: [
    { path: '/search-settings', name: 'search-settings', component: () => import('./SearchView.vue') },
    { path: '/search-settings/filters', name: 'search-facets', component: () => import('./FacetsView.vue') },
    { path: '/search-settings/filters/new', name: 'search-facet-new', component: () => import('./FacetDetailView.vue') },
    { path: '/search-settings/filters/:id(\\d+)', name: 'search-facet', component: () => import('./FacetDetailView.vue'), props: true },
    { path: '/search-settings/sortings', name: 'search-sortings', component: () => import('./SortingsView.vue') },
    { path: '/search-settings/sortings/new', name: 'search-sorting-new', component: () => import('./SortingDetailView.vue') },
    { path: '/search-settings/sortings/:id(\\d+)', name: 'search-sorting', component: () => import('./SortingDetailView.vue'), props: true },
  ],
  settingsPages: [
    { form: 'Search', route: 'search-settings' },
    { form: 'CustomSearch', route: 'search-facets' },
  ],
  navPages: [
    { route: 'search-settings', area: 'settings', group: 'shop', order: 50, rights: [['config', 'read']], listed: false },
  ],
  navTexts: {
    de: { nav: { pages: { 'search-settings': { label: 'Suche und Filter', hint: 'Relevanz, Filter und Sortierungen', was: 'Grundeinstellungen' } } } },
    en: { nav: { pages: { 'search-settings': { label: 'Search and filters', hint: 'Relevance, filters and sortings', was: 'Basic settings' } } } },
  },
  // Texts of the settings: the page of the search contains their form
  messages: [() => import('./i18n'), () => import('../settings/i18n'), () => import('../../i18n/productConditions'), () => import('../../i18n/backgroundRuns'), () => import('../../i18n/shared')],
} satisfies AdminModule;
