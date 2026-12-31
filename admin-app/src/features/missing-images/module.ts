// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Variants without a picture and pictures without a file (docs/backend/missing-images.md). Menu "Articles", also opened from the system check.

export default {
  routes: [{ path: '/missing-images', name: 'missing-images', component: () => import('./MissingImagesView.vue') }],
  navPages: [
    { route: 'missing-images', area: 'articles', order: 100, rights: [['article', 'read']] },
  ],
  navTexts: {
    de: { nav: { pages: { 'missing-images': { label: 'Fehlende Bilder', hint: 'Varianten ohne Bild, Bilder ohne Datei' } } } },
    en: { nav: { pages: { 'missing-images': { label: 'Missing pictures', hint: 'Variants without picture, pictures without file' } } } },
  },
  messages: [() => import('./i18n'), () => import('../maintenance-runs/i18n'), () => import('../../i18n/shared'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
