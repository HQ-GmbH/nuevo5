// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Access tokens for integrations (C1d)

export default {
  routes: [
    { path: '/integration-tokens', name: 'integration-tokens', component: () => import('./IntegrationTokensView.vue') },
  ],
  navPages: [
    { route: 'integration-tokens', area: 'settings', group: 'access', order: 30, rights: [['usermanager', 'read']], listed: false },
  ],
  navTexts: {
    de: { nav: { pages: { 'integration-tokens': { label: 'Zugangsschlüssel', hint: 'Verbindung zu Warenwirtschaft und Diensten' } } } },
    en: { nav: { pages: { 'integration-tokens': { label: 'Access tokens', hint: 'Connection to ERP systems and services' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
