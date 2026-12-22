// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Forms of the shop, e.g. the contact form (docs/backend/forms.md)

export default {
  routes: [
    { path: '/forms', name: 'forms', component: () => import('./FormsView.vue') },
    { path: '/forms/new', name: 'form-new', component: () => import('./FormNewView.vue') },
    { path: '/forms/:id(\\d+)', name: 'form', component: () => import('./FormView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Form', action: 'Index', route: 'forms' },
  ],
  navPages: [
    { route: 'forms', area: 'content', order: 30 },
  ],
  navTexts: {
    de: { nav: { pages: { forms: { label: 'Formulare', hint: 'Kontakt- und Anfrageformulare' } } } },
    en: { nav: { pages: { forms: { label: 'Forms', hint: 'Contact and inquiry forms' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
