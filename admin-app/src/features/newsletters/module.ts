// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Newsletters, their recipients, groups and senders (docs/backend/newsletters.md)

export default {
  routes: [
    { path: '/newsletters', name: 'newsletters', component: () => import('./NewslettersView.vue') },
    { path: '/newsletters/new', name: 'newsletter-new', component: () => import('./NewsletterView.vue') },
    { path: '/newsletters/recipients', name: 'newsletter-recipients', component: () => import('./NewsletterRecipientsView.vue') },
    { path: '/newsletters/groups', name: 'newsletter-groups', component: () => import('./NewsletterGroupsView.vue') },
    { path: '/newsletters/:id(\\d+)', name: 'newsletter', component: () => import('./NewsletterView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'NewsletterManager', action: 'Index', route: 'newsletters' },
  ],
  navPages: [
    { route: 'newsletters', area: 'marketing', order: 50 },
  ],
  navTexts: {
    de: { nav: { pages: { newsletters: { label: 'Newsletter', hint: 'Empfänger, Inhalte, Versand' } } } },
    en: { nav: { pages: { newsletters: { label: 'Newsletter', hint: 'Recipients, content, sending' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
