// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Plugins: list (C2b), configuration from config.xml (C2a), migration of plugins (M1c2). The classic entry
// PluginManager/Index stays: installing and updating are only possible there.

export default {
  routes: [
    { path: '/plugins', name: 'plugins', component: () => import('./PluginsView.vue') },
    { path: '/plugin-config/:name([A-Za-z][A-Za-z0-9_]*)?', name: 'plugin-config', component: () => import('./PluginConfigView.vue'), props: true },
    { path: '/plugin-migration/:id([0-9]{8}-[0-9]{6}-[0-9a-f]{16})?', name: 'plugin-migration', component: () => import('./PluginMigrationView.vue'), props: true },
  ],
  extraPages: [
    { route: 'plugins', label: 'plugins.nav', after: [{ controller: 'PluginManager', action: 'Index' }], order: 70 },
    { route: 'plugin-config', label: 'pluginConfig.nav', after: [{ controller: 'PluginManager', action: 'Index' }], order: 80 },
    { route: 'plugin-migration', label: 'migration.nav', after: [{ controller: 'PluginManager', action: 'Index' }], order: 90, adminOnly: true },
  ],
  navTexts: {
    de: { plugins: { nav: 'Plugins' }, pluginConfig: { nav: 'Plugin-Konfiguration' }, migration: { nav: 'Plugin anpassen' } },
    en: { plugins: { nav: 'Plugins' }, pluginConfig: { nav: 'Plugin configuration' }, migration: { nav: 'Adapt plugin' } },
  },
  messages: [() => import('./i18n')],
} satisfies AdminModule;
