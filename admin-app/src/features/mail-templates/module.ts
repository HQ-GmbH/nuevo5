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
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
