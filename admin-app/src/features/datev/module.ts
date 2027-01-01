// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// DATEV export: export page and settings (docs/handbuch/datev-export.md)

export default {
  routes: [
    { path: '/datev', name: 'datev-export', component: () => import('./DatevExportView.vue') },
    { path: '/datev/settings', name: 'datev-settings', component: () => import('./DatevSettingsView.vue') },
    { path: '/datev/exports/:id(\\d+)', name: 'datev-export-detail', props: true, component: () => import('./DatevExportDetailView.vue') },
  ],
  navPages: [
    { route: 'datev-export', area: 'orders', order: 60, rights: [['datev', 'read']] },
    { route: 'datev-settings', area: 'settings', group: 'documents', order: 60, rights: [['datev', 'read']], listed: false },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          'datev-export': { label: 'DATEV-Export', hint: 'Belege an die Steuerberatung geben' },
          'datev-settings': { label: 'DATEV-Einstellungen', hint: 'Kontenrahmen und Konten' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          'datev-export': { label: 'DATEV export', hint: 'Send documents to accounting' },
          'datev-settings': { label: 'DATEV settings', hint: 'Chart of accounts and accounts' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
