// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createRouter, createWebHistory, type Router, type RouteRecordRaw, type RouterHistory } from 'vue-router';
import { ApiError } from './api/client';
import type { AdminConfig } from './config';
import { startExtensions } from './extensions/loader';
import { loadExtensionMessages, loadModuleMessages, loadSharedMessages } from './i18n';
import { MODULES } from './modules';
import { useSessionStore } from './stores/session';
import LoginView from './views/LoginView.vue';

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in */
    public?: boolean;
    /** Module of the page (folder below features/), its texts are loaded before the page is shown */
    module?: string;
    /** Uses the whole width of the layout */
    fluid?: boolean;
    /** Technical name of the plugin the page belongs to */
    extension?: string;
  }
}

/**
 * Pages of the shell and of all modules inside the common layout, which stays in place when the page changes. The pages
 * of the modules are declared in features/<module>/module.ts.
 */
export function pageRoutes(): RouteRecordRaw {
  const children: RouteRecordRaw[] = [
    // Compatibility mode (C1c): Ext JS module of a menu entry
    { path: '/legacy/:id(\\d+)', name: 'legacy', component: () => import('./views/LegacyModuleView.vue'), props: true, meta: { fluid: true } },
    ...MODULES.flatMap((module) => module.routes.map(({ fluid, ...route }): RouteRecordRaw => ({ ...route, meta: { module: module.name, fluid } }))),
    // Every other address, inside the layout so that menu and search help on
    { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('./views/NotFoundView.vue') },
  ];

  // plugins add their pages to it by this name (extensions/loader.ts)
  return { path: '/', name: 'shell', component: () => import('./layouts/ShellLayout.vue'), children };
}

/** $history is only passed by the tests, which have no browser. */
export function createAdminRouter(config: AdminConfig, history: RouterHistory = createWebHistory(`${config.baseUrl}/${config.adminPath}/`)): Router {
  const router = createRouter({
    history,
    routes: [
      { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
      // Emergency page for plugins that stop the shop: without the layout, whose menu does not load then
      { path: '/plugin-rescue', name: 'plugin-rescue', component: () => import('./features/plugins/PluginRescueView.vue'), meta: { public: true, module: 'plugins' } },
      pageRoutes(),
    ],
  });

  router.beforeEach(async (to) => {
    const session = useSessionStore();
    if (to.name === 'plugin-rescue') {
      await loadModuleMessages('plugins');
      return true;
    }
    if (!session.checked) {
      try {
        await session.restore();
      } catch (error) {
        // The shop answers nothing but errors, most often because of a plugin
        if (error instanceof ApiError && error.status >= 500) {
          return { name: 'plugin-rescue' };
        }
        throw error;
      }
    }
    if (!to.meta.public && !session.isAuthenticated) {
      return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} };
    }
    if (to.name === 'login' && session.isAuthenticated) {
      return { name: 'home' };
    }
    if (!to.meta.public) {
      const address = await startExtensions(router, config, to);
      if (address !== null) {
        return address;
      }
      if (!session.isAuthenticated) {
        return { name: 'login', query: { redirect: to.fullPath } };
      }
    }
    if (to.meta.extension !== undefined) {
      await Promise.all([loadExtensionMessages(), loadSharedMessages()]);
    }
    if (to.meta.module !== undefined) {
      await loadModuleMessages(to.meta.module);
    }
    return true;
  });

  return router;
}
