// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Reviews of articles: approve, answer, delete (docs/backend/reviews.md)

export default {
  routes: [
    { path: '/reviews', name: 'reviews', component: () => import('./ReviewsView.vue') },
    { path: '/reviews/:id(\\d+)', name: 'review', component: () => import('./ReviewView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Vote', action: 'Index', route: 'reviews' },
  ],
  navPages: [
    { route: 'reviews', area: 'articles', order: 70 },
  ],
  navTexts: {
    de: { nav: { pages: { reviews: { label: 'Bewertungen', hint: 'Kundenbewertungen freischalten' } } } },
    en: { nav: { pages: { reviews: { label: 'Reviews', hint: 'Approve customer reviews' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
