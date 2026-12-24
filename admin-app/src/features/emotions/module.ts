// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Shopping worlds: list, settings and templates (docs/backend/emotions.md). The menu entry opens the list; the classic
// module stays reachable from there.

export default {
  routes: [
    { path: '/emotions', name: 'emotions', component: () => import('./EmotionsView.vue') },
    { path: '/emotions/new', name: 'emotions-create', component: () => import('./EmotionsView.vue') },
    { path: '/emotions/templates', name: 'emotion-templates', component: () => import('./EmotionTemplatesView.vue') },
    { path: '/emotions/:id(\\d+)/settings', name: 'emotion-settings', component: () => import('./EmotionSettingsView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Emotion', action: 'Index', route: 'emotions' },
  ],
  navPages: [
    { route: 'emotions', area: 'marketing', order: 10 },
  ],
  navTexts: {
    de: { nav: { pages: { emotions: { label: 'Einkaufswelten', hint: 'Startseite und Aktionsseiten gestalten' } } } },
    en: { nav: { pages: { emotions: { label: 'Shopping worlds', hint: 'Design home and campaign pages' } } } },
  },
  messages: [() => import('./i18n/pages'), () => import('./i18n/hints'), () => import('../emotion-preview/i18n'), () => import('../emotion-transfer/i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
