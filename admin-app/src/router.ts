// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createRouter, createWebHistory, type Router } from 'vue-router';
import type { AdminConfig } from './config';
import { loadModuleMessages, type MessageModule } from './i18n';
import { useSessionStore } from './stores/session';
import LoginView from './views/LoginView.vue';

export function createAdminRouter(config: AdminConfig): Router {
  const router = createRouter({
    history: createWebHistory(`${config.baseUrl}/${config.adminPath}/`),
    routes: [
      { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
      { path: '/', name: 'home', component: () => import('./views/HomeView.vue') },
      // Compatibility mode (C1c): Ext JS module of a menu entry
      { path: '/legacy/:id(\\d+)', name: 'legacy', component: () => import('./views/LegacyModuleView.vue'), props: true },
      { path: '/integration-tokens', name: 'integration-tokens', component: () => import('./views/IntegrationTokensView.vue') },
      // Generic list (C2b)
      { path: '/plugins', name: 'plugins', component: () => import('./views/PluginsView.vue') },
      // Generic form (C2a): configuration of plugins from config.xml
      { path: '/plugin-config/:name([A-Za-z][A-Za-z0-9_]*)?', name: 'plugin-config', component: () => import('./views/PluginConfigView.vue'), props: true },
      // Plugin migration (M1c2): upload, report, consent, changes, download
      { path: '/plugin-migration/:id([0-9]{8}-[0-9]{6}-[0-9a-f]{16})?', name: 'plugin-migration', component: () => import('./views/PluginMigrationView.vue'), props: true },
      // Customers (C3a1, preview); new modules are loaded on demand
      { path: '/customers', name: 'customers', component: () => import('./views/CustomersView.vue') },
      // Customer detail and new customer (C3a2, preview)
      { path: '/customers/new', name: 'customer-new', component: () => import('./views/CustomerDetailView.vue') },
      { path: '/customers/:id(\\d+)', name: 'customer', component: () => import('./views/CustomerDetailView.vue'), props: true },
      // Customer streams (C3a6, preview)
      { path: '/customer-streams', name: 'customer-streams', component: () => import('./views/CustomerStreamsView.vue') },
      { path: '/customer-streams/new', name: 'customer-stream-new', component: () => import('./views/CustomerStreamDetailView.vue') },
      { path: '/customer-streams/:id(\\d+)', name: 'customer-stream', component: () => import('./views/CustomerStreamDetailView.vue'), props: true },
      // Orders (C3b1, preview)
      { path: '/orders', name: 'orders', component: () => import('./views/OrdersView.vue') },
      // Order page (C3b2, preview)
      { path: '/orders/:id(\\d+)', name: 'order', component: () => import('./views/OrderDetailView.vue'), props: true },
      // Articles (C3c1, preview): article overview
      { path: '/articles', name: 'articles', component: () => import('./views/ArticlesView.vue'), meta: { messages: 'articles' } },
      // Article page and new article (C3c2 master data, C3c3 prices, preview)
      // Import of articles (CSV, XLSX); the export is part of the article overview
      { path: '/articles/import', name: 'article-import', component: () => import('./views/ArticleImportView.vue'), meta: { messages: 'articles' } },
      { path: '/articles/new', name: 'article-new', component: () => import('./views/ArticleDetailView.vue'), meta: { messages: 'articles' } },
      { path: '/articles/:id(\\d+)', name: 'article', component: () => import('./views/ArticleDetailView.vue'), props: true, meta: { messages: 'articles' } },
      // Articles with missing manufacturer details (GPSR, R4)
      { path: '/legal/gpsr', name: 'gpsr', component: () => import('./views/GpsrView.vue') },
      // DATEV export: export page and settings (docs/handbuch/datev-export.md)
      { path: '/datev', name: 'datev-export', component: () => import('./views/DatevExportView.vue'), meta: { messages: 'datev' } },
      { path: '/datev/settings', name: 'datev-settings', component: () => import('./views/DatevSettingsView.vue'), meta: { messages: 'datev' } },
      // Pages of bundled plugins (modules.ts); the menu entry of the plugin links here
      { path: '/hq-enterprise-search', name: 'hq-enterprise-search', component: () => import('./views/EnterpriseSearchView.vue'), meta: { messages: 'hqSearch' } },
      { path: '/hq-enterprise-search/synonym-groups/new', name: 'hq-synonym-group-new', component: () => import('./views/SynonymGroupDetailView.vue'), meta: { messages: 'hqSearch' } },
      { path: '/hq-enterprise-search/synonym-groups/:id(\\d+)', name: 'hq-synonym-group', component: () => import('./views/SynonymGroupDetailView.vue'), props: true, meta: { messages: 'hqSearch' } },
      // Cancelled orders (C3b7, preview)
      { path: '/orders/cancelled', name: 'cancelled-orders', component: () => import('./views/CancelledOrdersView.vue') },
      { path: '/:pathMatch(.*)*', redirect: { name: 'home' } },
    ],
  });

  router.beforeEach(async (to) => {
    const session = useSessionStore();
    if (!session.checked) {
      await session.restore();
    }
    if (!to.meta.public && !session.isAuthenticated) {
      return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} };
    }
    if (to.name === 'login' && session.isAuthenticated) {
      return { name: 'home' };
    }
    const messages = to.meta.messages as MessageModule | undefined;
    if (messages) {
      await loadModuleMessages(messages);
    }
    return true;
  });

  return router;
}
