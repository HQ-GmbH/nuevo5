// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// System information, logs and cron jobs (docs/backend/system-info.md). The cron jobs are a form of the basic settings
// in the classic backend and open from the settings here as well.

export default {
  routes: [
    { path: '/system-info', name: 'system-info', component: () => import('./SystemInfoView.vue') },
    { path: '/logs', name: 'logs', component: () => import('./LogsView.vue') },
    { path: '/cronjobs', name: 'cronjobs', component: () => import('./CronjobsView.vue') },
    { path: '/cronjobs/new', name: 'cronjob-new', component: () => import('./CronjobView.vue') },
    { path: '/cronjobs/:id(\\d+)', name: 'cronjob', component: () => import('./CronjobView.vue'), props: true },
  ],
  classicPages: [
    { controller: 'Systeminfo', action: 'Index', route: 'system-info' },
    { controller: 'Log', action: 'Index', route: 'logs' },
  ],
  settingsPages: [{ form: 'CronJob', route: 'cronjobs' }],
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
