// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Designer of the shopping worlds (docs/backend/emotion-designer.md). It needs a shopping world, so it has no entry in
// the menu; the list of the shopping worlds leads to it.

export default {
  routes: [
    { path: '/emotions/:id(\\d+)/designer', name: 'emotion-designer', component: () => import('./EmotionDesignerPage.vue'), props: true, fluid: true },
  ],
  messages: [() => import('./i18n'), () => import('../emotions/i18n/pages'), () => import('../emotions/i18n/hints'), () => import('../emotion-autofill/i18n'), () => import('../emotion-preview/i18n'), () => import('../emotion-elements-content/i18n'), () => import('../emotion-elements-catalog/i18n/banner'), () => import('../emotion-transfer/i18n'), () => import('../../extensions/i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
