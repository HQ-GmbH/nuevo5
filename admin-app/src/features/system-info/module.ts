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
  navPages: [
    { route: 'system-info', area: 'settings', group: 'system', order: 70 },
    { route: 'logs', area: 'settings', group: 'system', order: 80 },
    { route: 'cronjobs', area: 'settings', group: 'system', order: 60, rights: [['config', 'read']], listed: false },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          'system-info': { label: 'Systeminfo', hint: 'Versionen und Voraussetzungen' },
          logs: { label: 'Logfile', hint: 'Fehler und Änderungen im Backend' },
          cronjobs: { label: 'Cronjobs', hint: 'Geplante Aufgaben und letzter Lauf', was: 'Grundeinstellungen' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          'system-info': { label: 'System info', hint: 'Versions and requirements' },
          logs: { label: 'Log file', hint: 'Errors and changes in the backend' },
          cronjobs: { label: 'Cron jobs', hint: 'Scheduled tasks and last run', was: 'Basic settings' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
