// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Articles (C3c, preview): overview with mass editing and export, article page, new article

export default {
  routes: [
    { path: '/articles', name: 'articles', component: () => import('./ArticlesView.vue'), fluid: true },
    { path: '/articles/new', name: 'article-new', component: () => import('./ArticleDetailView.vue') },
    { path: '/articles/:id(\\d+)', name: 'article', component: () => import('./ArticleDetailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Article', action: 'Detail', route: 'article-new' },
    { controller: 'ArticleList', action: 'Index', route: 'articles' },
  ],
  navPages: [
    { route: 'articles', area: 'articles', order: 10 },
    { route: 'article-new', area: 'articles', order: 20 },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          articles: { label: 'Übersicht', hint: 'Alle Artikel suchen und bearbeiten' },
          'article-new': { label: 'Anlegen', hint: 'Neuen Artikel erfassen' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          articles: { label: 'Overview', hint: 'Search and edit all items' },
          'article-new': { label: 'Create', hint: 'Add a new item' },
        },
      },
    },
  },
  messages: [
    () => import('../../i18n/shared'), () => import('./i18n/articles'),
    () => import('../../extensions/i18nLists'),
    () => import('./i18n/articleCategoriesImages'),
    () => import('./i18n/articleVariants'),
    () => import('./i18n/articleTabs'),
    () => import('./i18n/articleTranslations'),
    () => import('./i18n/articleEsdStatistic'),
    () => import('./i18n/articleMassEdit'),
    () => import('./i18n/articleRowEdit'),
    // Export dialog of the overview
    () => import('../article-import/i18n'),
    // Missing manufacturer details in the tab of legal information
    () => import('../gpsr/i18n'),
    () => import('../../i18n/filterBuilder'),
    () => import('../../i18n/backgroundRuns'),
    () => import('../../i18n/charts'),
    // Search for blog articles
    () => import('../../i18n/shared'),
    () => import('../../extensions/i18n'), () => import('../../extensions/i18nRecord'),
  ],
} satisfies AdminModule;
