// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Media manager (docs/backend/media.md)

export default {
  routes: [
    { path: '/media', name: 'media', component: () => import('./MediaView.vue'), fluid: true },
    { path: '/media/cleanup', name: 'media-cleanup', component: () => import('./MediaCleanupView.vue') },
  ],
  classicPages: [
    { controller: 'MediaManager', action: 'Index', route: 'media' },
  ],
  navPages: [
    { route: 'media', area: 'content', order: 40 },
  ],
  navTexts: {
    de: { nav: { pages: { media: { label: 'Medienverwaltung', hint: 'Bilder und Dateien ablegen' } } } },
    en: { nav: { pages: { media: { label: 'Media manager', hint: 'Store images and files' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared'), () => import('../../i18n/listExport'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
