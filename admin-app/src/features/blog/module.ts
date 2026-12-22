// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Blog articles and comments (docs/backend/blog.md)

export default {
  routes: [
    { path: '/blog', name: 'blog', component: () => import('./BlogView.vue') },
    { path: '/blog/new', name: 'blog-article-new', component: () => import('./BlogArticleView.vue') },
    { path: '/blog/:id(\\d+)', name: 'blog-article', component: () => import('./BlogArticleView.vue'), props: true },
    { path: '/blog/comments', name: 'blog-comments', component: () => import('./BlogCommentsView.vue') },
  ],
  classicPages: [
    { controller: 'Blog', action: 'Index', route: 'blog' },
  ],
  navPages: [
    { route: 'blog', area: 'content', order: 20 },
  ],
  navTexts: {
    de: { nav: { pages: { blog: { label: 'Blog', hint: 'Beiträge schreiben und planen' } } } },
    en: { nav: { pages: { blog: { label: 'Blog', hint: 'Write and schedule posts' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
