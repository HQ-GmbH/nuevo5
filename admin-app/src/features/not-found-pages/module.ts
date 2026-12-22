// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Pages visitors did not find, and redirects for them (docs/backend/not-found-pages.md). Opened from the system check.

export default {
  routes: [{ path: '/not-found-pages', name: 'not-found-pages', component: () => import('./NotFoundPagesView.vue') }],
  navPages: [
    { route: 'not-found-pages', area: 'settings', group: 'system', order: 66, rights: [['systeminfo', 'read']], listed: false },
  ],
  navTexts: {
    de: { nav: { pages: { 'not-found-pages': { label: 'Nicht gefundene Seiten', hint: 'Fehlende Adressen (404) weiterleiten' } } } },
    en: { nav: { pages: { 'not-found-pages': { label: 'Pages not found', hint: 'Redirect missing addresses (404)' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
