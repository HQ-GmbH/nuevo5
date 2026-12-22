// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Entries of the content types (docs/backend/content-entries.md); the types themselves: features/content-types

const NAME = ':name([A-Za-z0-9][A-Za-z0-9_-]*)';

export default {
  routes: [
    { path: `/content-entries/${NAME}`, name: 'content-entries', component: () => import('./ContentEntriesView.vue'), props: true },
    { path: `/content-entries/${NAME}/new`, name: 'content-entry-new', component: () => import('./ContentEntryView.vue'), props: true },
    { path: `/content-entries/${NAME}/:id(\\d+)`, name: 'content-entry', component: () => import('./ContentEntryView.vue'), props: true },
  ],
  contentTypePage: 'content-entries',
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
