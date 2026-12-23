// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Plugins: list (C2b), configuration from config.xml (C2a), migration of plugins (M1c2), installing, updating and
// removing (docs/backend/plugin-management.md). The classic entry PluginManager/Index stays reachable during the preview.
// The emergency page PluginRescueView.vue has its route in router.ts: it must open without a session and the layout.

export default {
  routes: [
    { path: '/plugins', name: 'plugins', component: () => import('./PluginsView.vue') },
    { path: '/plugins/:name([A-Za-z][A-Za-z0-9_]*)', name: 'plugin', component: () => import('./PluginView.vue'), props: true },
    { path: '/plugin-upload', name: 'plugin-upload', component: () => import('./PluginUploadView.vue') },
    { path: '/plugin-config/:name([A-Za-z][A-Za-z0-9_]*)?', name: 'plugin-config', component: () => import('./PluginConfigView.vue'), props: true },
    { path: '/plugin-migration/:id([0-9]{8}-[0-9]{6}-[0-9a-f]{16})?', name: 'plugin-migration', component: () => import('./PluginMigrationView.vue'), props: true },
  ],
  classicPages: [{ controller: 'PluginManager', action: 'Index', route: 'plugins', preview: true }],
  navPages: [
    { route: 'plugins', area: 'settings', group: 'plugins', order: 10 },
    { route: 'plugin-config', area: 'settings', group: 'plugins', order: 20, rights: [['config', 'read']], listed: false },
    { route: 'plugin-migration', area: 'settings', group: 'plugins', order: 30, adminOnly: true },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          plugins: { label: 'Plugin Manager', hint: 'Installieren, aktualisieren, abschalten' },
          'plugin-config': { label: 'Plugin-Einstellungen', hint: 'Einstellungen aller Plugins an einem Ort', was: 'Plugin Manager' },
          'plugin-migration': { label: 'Plugin anpassen', hint: 'Shopware-5-Plugin umstellen' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          plugins: { label: 'Plugin Manager', hint: 'Install, update, disable' },
          'plugin-config': { label: 'Plugin settings', hint: 'Settings of all plugins in one place', was: 'Plugin Manager' },
          'plugin-migration': { label: 'Adapt plugin', hint: 'Convert a Shopware 5 plugin' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('./managementTexts'), () => import('../../i18n/shared'), () => import('../../extensions/i18n')],
} satisfies AdminModule;
