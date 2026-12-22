// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Payment methods and the rules that block them (docs/backend/payment-methods.md)

export default {
  routes: [
    { path: '/payment-methods', name: 'payment-methods', component: () => import('./PaymentMethodsView.vue') },
    { path: '/payment-methods/new', name: 'payment-method-new', component: () => import('./PaymentMethodView.vue') },
    { path: '/payment-methods/:id(\\d+)', name: 'payment-method', component: () => import('./PaymentMethodView.vue'), props: true },
    { path: '/risk-rules', name: 'risk-rules', component: () => import('./RiskRulesView.vue') },
    { path: '/risk-rules/:id(\\d+)', name: 'risk-rule', component: () => import('./RiskRuleView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Payment', action: 'Index', route: 'payment-methods' },
    { controller: 'RiskManagement', action: 'Index', route: 'risk-rules' },
  ],
  navPages: [
    { route: 'payment-methods', area: 'settings', group: 'sales', order: 10 },
    { route: 'risk-rules', area: 'settings', group: 'sales', order: 30 },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          'payment-methods': { label: 'Zahlungsarten', hint: 'Welche Zahlung für wen gilt' },
          'risk-rules': { label: 'Riskmanagement', hint: 'Zahlungsarten einschränken' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          'payment-methods': { label: 'Payment methods', hint: 'Which payment applies to whom' },
          'risk-rules': { label: 'Risk management', hint: 'Restrict payment methods' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
