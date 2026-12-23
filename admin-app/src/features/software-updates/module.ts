// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Signed updates of nuevo5 (docs/backend/software-updates.md), instead of the classic module "SwagUpdate".

export default {
  routes: [{ path: '/software-updates', name: 'software-updates', component: () => import('./SoftwareUpdatesView.vue') }],
  classicPages: [{ controller: 'SwagUpdate', action: 'Index', route: 'software-updates' }],
  navPages: [
    { route: 'software-updates', area: 'settings', group: 'system', order: 30 },
  ],
  navTexts: {
    de: { nav: { pages: { 'software-updates': { label: 'Updates', hint: 'nuevo5 prüfen und aktualisieren' } } } },
    en: { nav: { pages: { 'software-updates': { label: 'Updates', hint: 'Check and update nuevo5' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
