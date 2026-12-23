// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Articles in the free areas of a shopping world (docs/backend/emotion-autofill.md). On purpose without an entry in the
// menu, as the other pages of a shopping world; the grid of the designer shows the result as well.

export default {
  routes: [
    { path: '/emotions/:id(\\d+)/autofill', name: 'emotion-autofill', component: () => import('./EmotionAutofillPage.vue'), props: true },
  ],
  messages: [() => import('./i18n'), () => import('../emotions/i18n/pages'), () => import('../emotions/i18n/hints'), () => import('../emotion-designer/i18n'), () => import('../emotion-preview/i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
