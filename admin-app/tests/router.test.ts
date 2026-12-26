// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Guard of the router (sign-in, texts of the modules) and reloading of the menu when the page changes.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, reactive } from 'vue';
import { createMemoryHistory, type Router } from 'vue-router';
import { AdminApiClient } from '../src/api/client';
import { parseConfig } from '../src/config';
import { i18n, LOCALES } from '../src/i18n';
import { useMenuReload } from '../src/menuReload';
import { type Messages, MODULES } from '../src/modules';
import { createAdminRouter } from '../src/router';
import { useSessionStore } from '../src/stores/session';

const config = parseConfig(null);

/** Router of the application with an Admin API that answers GET /me only. */
function routerFor(signedIn: boolean): Router {
  setActivePinia(createPinia());
  const answer = signedIn
    ? { status: 200, body: { user: { id: 1, username: 'demo', name: 'Demo', locale: 'de_DE', role: null }, csrfToken: 'token' } }
    : { status: 401, body: { type: 'about:blank', title: 'Unauthorized', status: 401 } };
  useSessionStore().use(new AdminApiClient(config, () => Promise.resolve(new Response(JSON.stringify(answer.body), {
    status: answer.status,
    headers: { 'Content-Type': signedIn ? 'application/json' : 'application/problem+json' },
  }))));

  return createAdminRouter(config, createMemoryHistory());
}

/** Paths of all texts: { a: { b: 'x' } } → ['a.b'] */
function keysOf(texts: Messages, prefix = ''): string[] {
  return Object.entries(texts).flatMap(([key, value]) => (
    typeof value === 'object' && value !== null && !Array.isArray(value) ? keysOf(value as Messages, `${prefix}${key}.`) : [`${prefix}${key}`]
  ));
}

describe('router', () => {
  it('asks for the sign-in first, keeps the address and loads no texts', async () => {
    const router = routerFor(false);
    await router.push('/legal/gpsr');
    expect(router.currentRoute.value.name).toBe('login');
    expect(router.currentRoute.value.query).toEqual({ redirect: '/legal/gpsr' });
    expect(i18n.global.te('gpsr.title', 'de')).toBe(false);
  });

  it('leads from the sign-in to the start page while signed in', async () => {
    const router = routerFor(true);
    await router.push('/login');
    expect(router.currentRoute.value.name).toBe('home');
  }, 20_000);

  it('requests page and texts while the session is checked, if the browser was signed in before', async () => {
    const stored = new Map([['nuevo5.signedIn', '1']]);
    vi.stubGlobal('localStorage', { getItem: (key: string) => stored.get(key) ?? null, setItem: (key: string, value: string) => stored.set(key, value), removeItem: (key: string) => stored.delete(key) });
    try {
      const router = routerFor(false);
      const requested = vi.fn(() => Promise.resolve({ render: () => null }));
      router.addRoute({ path: '/early', name: 'early', component: requested });
      await router.push('/early');
      expect(requested).toHaveBeenCalledTimes(1);
      expect(router.currentRoute.value.name).toBe('login');
      // The session has ended: the next visit waits for the sign-in
      expect(stored.has('nuevo5.signedIn')).toBe(false);
    } finally {
      vi.unstubAllGlobals();
    }
  });

  // Each module with texts and a page that can be opened without parameter
  const withTexts = MODULES.flatMap(({ name, routes, messages = [] }) => {
    const page = routes.find((route) => !route.path.includes(':'));
    return page !== undefined && messages.length > 0 ? [{ name, page: page.name, messages }] : [];
  });

  it.each(withTexts)('loads the texts of the module "$name" before its page', async ({ page, messages }) => {
    const router = routerFor(true);
    // Runs after the guard of the application: the component of the page is not needed here
    const reached = vi.fn(() => false);
    router.beforeEach(reached);
    await router.push({ name: page });
    expect(reached).toHaveBeenCalledTimes(1);

    const files = await Promise.all(messages.map((load) => load()));
    for (const locale of LOCALES) {
      const keys = files.flatMap((file) => keysOf(file.default[locale]));
      expect(keys.length).toBeGreaterThan(0);
      expect(keys.filter((key) => !i18n.global.te(key, locale))).toEqual([]);
    }
  });
});

describe('menu', () => {
  const route = reactive<{ name: string; meta: { public?: boolean } }>({ name: 'home', meta: {} });
  const loadMenu = vi.fn<() => Promise<void>>();

  beforeEach(() => {
    Object.assign(route, { name: 'home', meta: {} });
    loadMenu.mockReset().mockResolvedValue(undefined);
  });

  it('is loaded at once and again with every page, but not for the sign-in', async () => {
    const scope = effectScope();
    scope.run(() => useMenuReload(route, { loadMenu }));
    expect(loadMenu).toHaveBeenCalledTimes(1);
    Object.assign(route, { name: 'orders' });
    await nextTick();
    expect(loadMenu).toHaveBeenCalledTimes(2);
    Object.assign(route, { name: 'login', meta: { public: true } });
    await nextTick();
    expect(loadMenu).toHaveBeenCalledTimes(2);
    scope.stop();
  });

  it('reports a failure until it could be loaded again', async () => {
    loadMenu.mockRejectedValueOnce(new Error('network'));
    const scope = effectScope();
    const { failed } = scope.run(() => useMenuReload(route, { loadMenu }))!;
    await vi.waitFor(() => expect(failed.value).toBe(true));
    Object.assign(route, { name: 'orders' });
    await vi.waitFor(() => expect(failed.value).toBe(false));
    scope.stop();
  });
});
