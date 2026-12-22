// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Access tokens for integrations (C1d)

export default {
  routes: [
    { path: '/integration-tokens', name: 'integration-tokens', component: () => import('./IntegrationTokensView.vue') },
  ],
  extraPages: [
    { route: 'integration-tokens', label: 'tokens.nav', after: [{ controller: 'UserManager', action: 'Index' }], order: 100 },
  ],
  navTexts: {
    de: { tokens: { nav: 'Zugangsschlüssel' } },
    en: { tokens: { nav: 'Access tokens' } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
