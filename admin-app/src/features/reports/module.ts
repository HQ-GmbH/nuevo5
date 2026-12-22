// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Reports and overview (docs/backend/reports.md). The report is a query parameter: with a parameter in the path the page
// would count as a record and open a tab of its own.

export default {
  routes: [
    { path: '/reports', name: 'reports', component: () => import('./ReportsView.vue') },
    { path: '/reports/overview', name: 'reports-overview', component: () => import('./OverviewView.vue') },
  ],
  classicPages: [
    { controller: 'Overview', action: 'Index', route: 'reports-overview' },
    { controller: 'Analytics', action: 'Index', route: 'reports' },
  ],
  navPages: [
    { route: 'reports-overview', area: 'reports', order: 10 },
    { route: 'reports', area: 'reports', order: 20 },
  ],
  navTexts: {
    de: { nav: { pages: {
      'reports-overview': { label: 'Übersicht', hint: 'Umsatz und Besucher je Tag', was: 'Marketing' },
      reports: { label: 'Statistiken / Diagramme', hint: 'Umsatz nach Artikel, Land und mehr', was: 'Marketing' },
    } } },
    en: { nav: { pages: {
      'reports-overview': { label: 'Overview', hint: 'Revenue and visitors per day', was: 'Marketing' },
      reports: { label: 'Statistics / charts', hint: 'Revenue by item, country and more', was: 'Marketing' },
    } } },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/charts'), () => import('../../i18n/shared')],
} satisfies AdminModule;
