// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createRouter, createWebHistory, type Router, type RouteRecordRaw } from 'vue-router';
import type { AdminConfig } from './config';
import { loadModuleMessages } from './i18n';
import { MODULES } from './modules';
import { useSessionStore } from './stores/session';
import LoginView from './views/LoginView.vue';

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in */
    public?: boolean;
    /** Module of the page (folder below features/), its texts are loaded before the page is shown */
    module?: string;
  }
}

/** Pages of the shell and of all modules. The pages of the modules are declared in features/<module>/module.ts. */
export function pageRoutes(): RouteRecordRaw[] {
  return [
    { path: '/', name: 'home', component: () => import('./views/HomeView.vue') },
    // Compatibility mode (C1c): Ext JS module of a menu entry
    { path: '/legacy/:id(\\d+)', name: 'legacy', component: () => import('./views/LegacyModuleView.vue'), props: true },
    ...MODULES.flatMap((module) => module.routes.map((route): RouteRecordRaw => ({ ...route, meta: { module: module.name } }))),
  ];
}

export function createAdminRouter(config: AdminConfig): Router {
  const router = createRouter({
    history: createWebHistory(`${config.baseUrl}/${config.adminPath}/`),
    routes: [
      { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
      ...pageRoutes(),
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
    if (to.meta.module !== undefined) {
      await loadModuleMessages(to.meta.module);
    }
    return true;
  });

  return router;
}
