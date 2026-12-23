// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Shopping worlds: list, settings and templates (docs/backend/emotions.md). On purpose without classicPages and navPages:
// the menu keeps opening the classic module, the pages are reached by their address.

export default {
  routes: [
    { path: '/emotions', name: 'emotions', component: () => import('./EmotionsView.vue') },
    { path: '/emotions/new', name: 'emotions-create', component: () => import('./EmotionsView.vue') },
    { path: '/emotions/templates', name: 'emotion-templates', component: () => import('./EmotionTemplatesView.vue') },
    { path: '/emotions/:id(\\d+)/settings', name: 'emotion-settings', component: () => import('./EmotionSettingsView.vue'), props: true },
  ],
  messages: [() => import('./i18n/pages'), () => import('./i18n/hints'), () => import('../emotion-preview/i18n'), () => import('../emotion-transfer/i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
