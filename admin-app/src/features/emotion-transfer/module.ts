// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Presets, export and import of shopping worlds (docs/backend/emotion-transfer.md). No entry in the menu: the entry of
// the shopping worlds keeps opening the classic module, the designer links to these pages.

export default {
  routes: [
    { path: '/emotion-presets', name: 'emotion-presets', component: () => import('./EmotionPresetsPage.vue') },
    { path: '/emotion-import', name: 'emotion-import', component: () => import('./EmotionImportPage.vue') },
  ],
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
