// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Log of the mails the shop has sent (docs/backend/mail-log.md)

export default {
  routes: [
    { path: '/mail-log', name: 'mail-log', component: () => import('./MailLogView.vue') },
    { path: '/mail-log/:id(\\d+)', name: 'mail-log-mail', component: () => import('./MailView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'MailLog', action: 'Index', route: 'mail-log' },
  ],
  navPages: [
    { route: 'mail-log', area: 'settings', group: 'system', overview: 'documents', order: 15 },
  ],
  navTexts: {
    de: { nav: { pages: { 'mail-log': { label: 'E-Mail-Log', hint: 'Welche E-Mail wann versendet wurde' } } } },
    en: { nav: { pages: { 'mail-log': { label: 'Email log', hint: 'Which email was sent when' } } } },
  },
  // Names of the mail templates
  messages: [() => import('./i18n'), () => import('../mail-templates/i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
