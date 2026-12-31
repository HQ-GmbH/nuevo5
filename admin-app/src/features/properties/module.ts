// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Property sets, properties and values (docs/backend/properties.md)

export default {
  routes: [
    { path: '/properties', name: 'property-sets', component: () => import('./PropertySetsView.vue') },
    { path: '/properties/sets/new', name: 'property-set-new', component: () => import('./PropertySetView.vue') },
    { path: '/properties/sets/:id(\\d+)', name: 'property-set', component: () => import('./PropertySetView.vue'), props: true },
    { path: '/properties/groups', name: 'property-groups', component: () => import('./PropertyGroupsView.vue') },
    { path: '/properties/groups/new', name: 'property-group-new', component: () => import('./PropertyGroupView.vue') },
    { path: '/properties/groups/:id(\\d+)', name: 'property-group', component: () => import('./PropertyGroupView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Property', action: 'Index', route: 'property-sets' },
  ],
  navPages: [
    { route: 'property-sets', area: 'articles', order: 50 },
  ],
  navTexts: {
    de: { nav: { pages: { 'property-sets': { label: 'Eigenschaften', hint: 'Merkmale für Filter im Shop' } } } },
    en: { nav: { pages: { 'property-sets': { label: 'Properties', hint: 'Attributes for shop filters' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
