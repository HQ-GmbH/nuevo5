// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Webhooks: messages about saved changes to other systems (docs/backend/webhooks.md)

export default {
  routes: [
    { path: '/webhooks', name: 'webhooks', component: () => import('./WebhooksView.vue') },
    { path: '/webhooks/new', name: 'webhook-new', component: () => import('./WebhookView.vue') },
    { path: '/webhooks/:id(\\d+)', name: 'webhook', component: () => import('./WebhookView.vue'), props: true },
  ],
  navPages: [
    { route: 'webhooks', area: 'settings', group: 'access', order: 40, rights: [['webhooks', 'read']], listed: false },
  ],
  navTexts: {
    de: { nav: { pages: { webhooks: { label: 'Webhooks', hint: 'Änderungen an andere Systeme melden' } } } },
    en: { nav: { pages: { webhooks: { label: 'Webhooks', hint: 'Report changes to other systems' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
