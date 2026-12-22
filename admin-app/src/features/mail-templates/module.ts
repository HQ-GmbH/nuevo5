// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Mail templates (docs/backend/mail-templates.md)

export default {
  routes: [
    { path: '/mail-templates', name: 'mail-templates', component: () => import('./MailTemplatesView.vue') },
    { path: '/mail-templates/:id(\\d+)', name: 'mail-template', component: () => import('./MailTemplateView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Mail', action: 'Index', route: 'mail-templates' },
  ],
  navPages: [
    { route: 'mail-templates', area: 'settings', group: 'system', overview: 'documents', order: 10 },
  ],
  navTexts: {
    de: { nav: { pages: { 'mail-templates': { label: 'E-Mail-Verwaltung', hint: 'Vorlagen aller Shop-E-Mails' } } } },
    en: { nav: { pages: { 'mail-templates': { label: 'Email management', hint: 'Templates of all shop emails' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
