// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Import of articles (CSV, XLSX); the export is part of the article overview

export default {
  routes: [
    { path: '/articles/import', name: 'article-import', component: () => import('./ArticleImportView.vue') },
  ],
  classicPages: [
    // Import/export of the classic backend is only an advert for a plugin
    { controller: 'PluginManager', action: 'ImportExport', route: 'article-import' },
  ],
  extraPages: [
    // Reached through "Inhalte > Import/Export" when the role sees that entry, otherwise placed in the article menu
    { route: 'article-import', label: 'importExport.nav', after: [{ controller: 'ArticleList', action: 'Index' }, { controller: 'Article', action: 'Detail' }], order: 10 },
  ],
  navTexts: {
    de: { importExport: { nav: 'Artikel importieren' } },
    en: { importExport: { nav: 'Import articles' } },
  },
  messages: [
    () => import('./i18n'),
    // Operators of the mass editing are used for the values of the import, too
    () => import('../articles/i18n/articleMassEdit'),
    () => import('../../i18n/backgroundRuns'),
  ],
} satisfies AdminModule;
