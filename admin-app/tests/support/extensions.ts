// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Plugins for tests: list of the server, a window without a browser, and a router with the real start of the plugins.
import { createPinia, setActivePinia } from 'pinia';
import { vi } from 'vitest';
import type { Router } from 'vue-router';
import { createMemoryHistory } from 'vue-router';
import type { AdminSdk } from '../../../plugin-sdk/admin/index';
import { ApiError, type AdminApiClient } from '../../src/api/client';
import { parseConfig } from '../../src/config';
import { parts } from '../../src/extensions/files';
import { forgetExtensions } from '../../src/extensions/loader';
import type { ExtensionList, StartableEntry } from '../../src/extensions/types';
import { createAdminRouter } from '../../src/router';
import { useSessionStore } from '../../src/stores/session';

type RegisterFunction = (sdk: AdminSdk) => unknown;

/** Entry of GET /v1/extensions as the server sends it */
export function entry(plugin: string, values: Partial<StartableEntry> = {}): StartableEntry {
  const prefix = values.prefix ?? plugin.replace(/(?<=[a-z])(?=[A-Z])/g, '-').toLowerCase();
  return { plugin, label: `${plugin} Label`, version: '1.0.0', prefix, status: 'ok', sdk: ['1.0'], baseUrl: `/custom/plugins/${plugin}/Resources/admin/`, entry: 'index.js', styles: [], hash: '9f3c2a71b0d4e856', ...values };
}

export interface World {
  router: Router;
  /** Paths of the requests */
  requests: string[];
  /** Addresses of the imported files */
  imported: string[];
  /** Style sheets in the page */
  styles: Set<{ href: string }>;
  storage: Map<string, string>;
  reload: ReturnType<typeof vi.fn>;
  assign: ReturnType<typeof vi.fn>;
  leave: () => void;
  signIn: (id: number) => void;
  /** Answer of the server from now on */
  server: { list: ExtensionList | ApiError; menuState: string | null; answer: (path: string) => unknown };
}

export function problem(status: number, code?: string): ApiError {
  return new ApiError({ type: 'about:blank', title: 'Error', status, ...(code !== undefined ? { code } : {}) });
}

/** $plugins: the default export of the entry file of each plugin, by its name. */
export function world(plugins: Record<string, RegisterFunction | Error | Promise<never>>, list: Partial<ExtensionList> | ApiError = {}, storage = new Map<string, string>()): World {
  setActivePinia(createPinia());
  forgetExtensions();
  const styles = new Set<{ href: string }>();
  const listeners = new Set<() => void>();
  const reload = vi.fn();
  const assign = vi.fn();
  vi.stubGlobal('sessionStorage', { getItem: (key: string) => storage.get(key) ?? null, setItem: (key: string, value: string) => { storage.set(key, value); }, removeItem: (key: string) => { storage.delete(key); } });
  vi.stubGlobal('window', {
    location: { reload, assign },
    addEventListener: (name: string, listener: () => void) => { if (name === 'pagehide') { listeners.add(listener); } },
    removeEventListener: (_name: string, listener: () => void) => { listeners.delete(listener); },
  });
  vi.stubGlobal('document', { createElement: () => { const link = { href: '', remove: () => { styles.delete(link); } }; return link; }, head: { append: (link: { href: string }) => { styles.add(link); } } });
  const requests: string[] = [];
  const imported: string[] = [];
  const server: World['server'] = {
    list: list instanceof ApiError ? list : { enabled: true, sdk: '1.0', state: 'a', data: Object.keys(plugins).map((name) => entry(name)), ...list },
    menuState: null,
    answer: () => { throw problem(404); },
  };
  const send = (path: string): Promise<unknown> => {
    requests.push(path);
    try {
      const answer = path === '/extensions' ? server.list : path === '/menu' ? { items: [], extensions: server.menuState ?? undefined } : server.answer(path);
      return answer instanceof Error ? Promise.reject(answer) : Promise.resolve(answer);
    } catch (error) {
      return Promise.reject(error as Error);
    }
  };
  parts.importModule = (url) => {
    imported.push(url);
    const register = plugins[/plugins\/([^/]+)\//.exec(url)?.[1] ?? ''];
    return register instanceof Error ? Promise.reject(register) : register instanceof Promise ? register : Promise.resolve({ default: register });
  };
  const session = useSessionStore();
  session.use({ get: send, post: send, put: send, patch: send, request: (_method: string, path: string) => send(path), setCsrfToken: () => undefined } as unknown as AdminApiClient);
  const signIn = (id: number): void => { session.session = { user: { id, username: 'demo', name: 'Demo', locale: 'de_DE', role: null }, csrfToken: 'x' } as never; };
  session.checked = true;
  signIn(1);

  return { router: createAdminRouter(parseConfig(null), createMemoryHistory()), requests, imported, styles, storage, reload, assign, leave: () => listeners.forEach((listener) => listener()), signIn, server };
}
