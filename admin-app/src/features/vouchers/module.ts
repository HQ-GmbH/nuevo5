// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Discount promotions and gift vouchers with a general code or individual codes (docs/backend/vouchers.md)

export default {
  routes: [
    { path: '/vouchers', name: 'vouchers', component: () => import('./VouchersView.vue') },
    { path: '/vouchers/new', name: 'voucher-new', component: () => import('./VoucherView.vue') },
    { path: '/vouchers/:id(\\d+)', name: 'voucher', component: () => import('./VoucherView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Voucher', action: 'Index', route: 'vouchers' },
  ],
  navPages: [
    { route: 'vouchers', area: 'marketing', order: 30 },
  ],
  navTexts: {
    de: { nav: { pages: { vouchers: { label: 'Rabattaktionen und Gutscheine', hint: 'Codes und Rabatte verwalten' } } } },
    en: { nav: { pages: { vouchers: { label: 'Discount promotions and gift vouchers', hint: 'Manage codes and discounts' } } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared'), () => import('../../i18n/backgroundRuns')],
} satisfies AdminModule;
