// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Text snippets of storefront, documents and backend (docs/backend/snippets.md)

export default {
  routes: [
    { path: '/snippets', name: 'snippets', component: () => import('./SnippetsView.vue') },
    { path: '/snippets/import', name: 'snippet-import', component: () => import('./SnippetImportView.vue') },
  ],
  classicPages: [
    { controller: 'Snippet', action: 'Index', route: 'snippets' },
  ],
  navPages: [
    { route: 'snippets', area: 'settings', group: 'shop', order: 40 },
  ],
  navTexts: {
    de: { nav: { pages: { snippets: { label: 'Textbausteine', hint: 'Texte im Shop ändern' } } } },
    en: { nav: { pages: { snippets: { label: 'Snippets', hint: 'Change texts in the shop' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
