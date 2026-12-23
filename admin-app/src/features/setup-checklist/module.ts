// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// What is still missing after the installation or the change to nuevo5 (docs/backend/setup-checklist.md). The assistant of
// the classic backend is no entry of its menu, so nothing is replaced there.

export default {
  routes: [{ path: '/setup-checklist', name: 'setup-checklist', component: () => import('./SetupChecklistView.vue') }],
  navPages: [
    { route: 'setup-checklist', area: 'settings', group: 'shop', order: 5, rights: [['config', 'read']], listed: false },
  ],
  navTexts: {
    de: { nav: { pages: { 'setup-checklist': { label: 'Einrichtung', hint: 'Was dem Shop noch fehlt', was: 'Erstassistent' } } } },
    en: { nav: { pages: { 'setup-checklist': { label: 'Setup', hint: 'What the shop still needs', was: 'First run wizard' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
