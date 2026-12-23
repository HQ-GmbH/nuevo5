// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Start of the plugins with a part in the backend, once after signing in and before the first page is shown. A plugin
// that fails, hangs or is switched off never keeps the backend from starting (docs/backend/plugin-sdk-ui.md).
import { defineComponent, h } from 'vue';
import { type RouteLocationNormalized, type RouteLocationRaw, type Router, type RouteRecordRaw, useRoute } from 'vue-router';
import { ApiError } from '../api/client';
import type { AdminConfig } from '../config';
import { i18n, loadExtensionMessages, loadSharedMessages } from '../i18n';
import { useSessionStore } from '../stores/session';
import { fileUrl, parts } from './files';
import { fetchExtensions, limited, startable, takeOver, TooSlow } from './list';
import { clearRegistry, commit } from './registry';
import { extensions, type FailedExtension, OFF, reloadBackend, resetExtensions, SLOW, STARTING, windowStorage } from './state';
import type { ExtensionList, ExtensionPage, Registration, StartableEntry } from './types';

/** Longest wait for one plugin to load and to add its parts (milliseconds) */
const PLUGIN_LIMIT = 5_000;

function storedObject(key: string): Record<string, unknown> {
  try {
    const value: unknown = JSON.parse(windowStorage.get(key) ?? '{}');
    return typeof value === 'object' && value !== null ? value as Record<string, unknown> : {};
  } catch {
    return {};
  }
}

let startedFor: number | null = null;
let running: Promise<void> | null = null;

/**
 * To be awaited before a page is shown to a signed-in user. Returns another address if the present one has to be opened
 * again: it belongs to a page a plugin has just added, or it switched the plugins off.
 */
export async function startExtensions(router: Router, config: AdminConfig, to: RouteLocationNormalized): Promise<RouteLocationRaw | null> {
  const session = useSessionStore();
  const user = session.session?.user.id;
  if (to.query.extensions === 'off') {
    windowStorage.set(OFF, '1');
    if (extensions.loaded.length > 0) {
      reloadBackend();
    }
    startedFor = null;
    return { path: to.path, query: Object.fromEntries(Object.entries(to.query).filter(([key]) => key !== 'extensions')), hash: to.hash, replace: true };
  }
  if (user === undefined) {
    return null;
  }
  if (startedFor !== user) {
    if (extensions.loaded.length > 0) {
      // modules cannot be unloaded, and the next user may not see all of them
      window.location.assign(router.resolve(to.fullPath).href);
      return null;
    }
    startedFor = user;
    resetExtensions();
    extensions.config = config;
    extensions.canAny = session.canAny;
    extensions.refresh = () => session.loadMenu();
    running = load(router).catch((error: unknown) => {
      console.error(error);
      extensions.mode = 'failed';
    });
  }
  await running;

  // a bookmark of a page that did not exist before
  return to.name === 'not-found' && router.resolve(to.fullPath).name !== 'not-found' ? { path: to.path, query: to.query, hash: to.hash, replace: true } : null;
}

/** For tests. */
export function forgetExtensions(): void {
  startedFor = null;
  running = null;
  resetExtensions();
  clearRegistry();
}

async function load(router: Router): Promise<void> {
  if (windowStorage.get(OFF) !== null) {
    extensions.mode = 'off';
    return;
  }
  const stopped = storedObject(STARTING).names;
  if (Array.isArray(stopped)) {
    extensions.crashed = stopped.filter((name) => typeof name === 'string');
    extensions.mode = 'crashed';
    return;
  }
  const list = await fetchList();
  if (list === null) {
    return;
  }
  takeOver(list);
  const slow = storedObject(SLOW);
  const failed: FailedExtension[] = [];
  const waiting = startable(list.data).filter((entry) => {
    const skipped = slow[entry.plugin] === entry.hash;
    if (skipped) {
      failed.push({ plugin: entry.plugin, label: entry.label, reason: 'slow' });
    }
    return !skipped;
  });
  if (waiting.length > 0) {
    failed.push(...await startAll(waiting, router));
  }
  extensions.failed = failed;
  extensions.mode = 'ready';
}

/** Null if there is nothing to load. */
async function fetchList(): Promise<ExtensionList | null> {
  // in a shop without such plugins the sign-in has said so already
  const known = useSessionStore().session?.extensions;
  if (known) {
    return known;
  }
  try {
    return await fetchExtensions();
  } catch (error) {
    const status = error instanceof ApiError ? error.status : null;
    if (status === 401) {
      // the session has just ended: the next sign-in tries again
      startedFor = null;
    } else {
      // 404: the server does not know extensions
      extensions.mode = status === 404 ? 'ready' : 'failed';
    }
    return null;
  }
}

/** Starts the plugins at the same time and takes over what they have added in the order of the list. */
async function startAll(entries: readonly StartableEntry[], router: Router): Promise<FailedExtension[]> {
  // If the backend hangs from here on, e.g. in an endless loop, the next start finds the mark
  const open = new Set(entries);
  const mark = (): void => windowStorage.set(STARTING, JSON.stringify({ names: [...open].map((entry) => entry.label) }));
  const unmark = (): void => windowStorage.remove(STARTING);
  mark();
  // a page that is left or reloaded did not hang
  window.addEventListener('pagehide', unmark);
  try {
    const [facade] = await Promise.all([import('./facade'), loadSharedMessages(), loadExtensionMessages()]);
    const results = await Promise.all(entries.map(async (entry) => {
      const result = await startOne(entry, facade, router);
      open.delete(entry);
      mark();
      return { entry, result };
    }));
    const failed: FailedExtension[] = [];
    for (const { entry, result } of results) {
      if ('reason' in result) {
        failed.push({ plugin: entry.plugin, label: entry.label, reason: result.reason });
      } else {
        commit(result);
        result.pages.forEach((page) => router.addRoute('shell', pageRoute(page)));
        extensions.loaded = [...extensions.loaded, entry.plugin];
      }
    }
    return failed;
  } finally {
    window.removeEventListener('pagehide', unmark);
    unmark();
  }
}

async function startOne(entry: StartableEntry, facade: typeof import('./facade'), router: Router): Promise<Registration | Pick<FailedExtension, 'reason'>> {
  const connection = facade.connect(entry, router);
  const styles: HTMLLinkElement[] = [];
  try {
    for (const file of entry.styles ?? []) {
      const link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = fileUrl(entry, file);
      styles.push(link);
      document.head.append(link);
    }
    await limited((async () => {
      const module = await parts.importModule(fileUrl(entry, entry.entry ?? ''));
      if (typeof module.default !== 'function') {
        throw new Error('The entry file has no function as default export');
      }
      // too late: the plugin is not even asked any more
      if (connection.isOpen()) {
        await module.default(connection.sdk);
      }
    })(), PLUGIN_LIMIT);
    return connection.close();
  } catch (error) {
    connection.close();
    styles.forEach((link) => link.remove());
    console.error(`Plugin "${entry.plugin}" could not be started`, error);
    if (!(error instanceof TooSlow)) {
      return { reason: 'error' };
    }
    windowStorage.set(SLOW, JSON.stringify({ ...storedObject(SLOW), [entry.plugin]: entry.hash }));
    return { reason: 'slow' };
  }
}

/** Every page has a component of its own, so changing between two pages never keeps parts of the first one. */
function pageRoute(page: ExtensionPage): RouteRecordRaw {
  return {
    path: page.path,
    name: page.route,
    meta: { extension: page.owner.plugin, fluid: page.fluid },
    component: async () => {
      const { default: ExtensionBoundary } = await import('./ExtensionBoundary.vue');

      return defineComponent({
        name: 'ExtensionPage',
        setup() {
          const route = useRoute();
          // another record is a new page, too: the plugin reads the number once
          return () => h(ExtensionBoundary, { key: route.path, component: page.component, plugin: page.owner.label, mode: 'page', heading: i18n.global.t(page.title.key, page.title.values) });
        },
      });
    },
  };
}
