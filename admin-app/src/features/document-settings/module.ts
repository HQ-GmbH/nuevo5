// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Document types with the texts and layout of the PDF documents (docs/backend/document-settings.md). In the classic
// backend a form of the basic settings without a menu entry of its own.

export default {
  routes: [
    { path: '/document-types', name: 'document-types', component: () => import('./DocumentTypesView.vue') },
    { path: '/document-types/:id(\\d+)', name: 'document-type', component: () => import('./DocumentTypeView.vue'), props: true },
  ],
  settingsPages: [
    { form: 'Document', route: 'document-types' },
  ],
  navPages: [
    { route: 'document-types', area: 'settings', group: 'documents', order: 10, rights: [['config', 'read']], listed: false },
  ],
  navTexts: {
    de: { nav: { pages: { 'document-types': { label: 'PDF-Belegerstellung', hint: 'Rechnung, Lieferschein, Gutschrift', was: 'Grundeinstellungen' } } } },
    en: { nav: { pages: { 'document-types': { label: 'PDF document creation', hint: 'Invoice, delivery note, credit', was: 'Basic settings' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
