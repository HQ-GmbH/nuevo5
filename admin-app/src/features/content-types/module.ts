// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Management of the content types (preview). The entries have a module of their own.

export default {
  routes: [
    { path: '/content-types', name: 'content-types', component: () => import('./ContentTypesView.vue') },
    { path: '/content-types/new', name: 'content-type-new', component: () => import('./ContentTypeView.vue') },
    { path: '/content-types/types/:name([A-Za-z0-9][A-Za-z0-9_-]*)', name: 'content-type', component: () => import('./ContentTypeView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'ContentTypeManager', action: 'index', route: 'content-types', preview: true },
  ],
  // FieldDialog uses the choices of the free text fields
  messages: [() => import('./i18n'), () => import('../attributes/i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
