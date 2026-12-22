// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Management of the free text fields (preview)

export default {
  routes: [
    { path: '/attributes', name: 'free-text-tables', component: () => import('./FreeTextTablesView.vue') },
    { path: '/attributes/:table(s_[a-z0-9_]+)', name: 'free-text-fields', component: () => import('./FreeTextFieldsView.vue'), props: true },
    { path: '/attributes/:table(s_[a-z0-9_]+)/new', name: 'free-text-field-new', component: () => import('./FreeTextFieldView.vue'), props: true },
    { path: '/attributes/:table(s_[a-z0-9_]+)/fields/:name', name: 'free-text-field', component: () => import('./FreeTextFieldView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Attributes', action: 'Index', route: 'free-text-tables', preview: true },
  ],
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
