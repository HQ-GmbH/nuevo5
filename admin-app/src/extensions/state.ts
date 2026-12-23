// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// State of the plugins with a part in the backend: what was loaded, what is wrong, and whether plugins were switched
// on, off or updated since. Small and without the loader, as the frame and ExtensionBoundary.vue read it.
import { type AppContext, computed, shallowReactive } from 'vue';
import type { AdminConfig } from '../config';
import type { ExtensionEntry } from './types';

export interface FailedExtension {
  plugin: string;
  label: string;
  /** "slow": took longer than allowed and is not waited for in this window any more */
  reason: 'slow' | 'error';
}

export interface ExtensionState {
  /**
   * "idle": nobody signed in yet; "ready": all loaded that can be; "off": switched off in this window; "crashed": the
   * last start did not end; "failed": the server did not answer
   */
  mode: 'idle' | 'ready' | 'off' | 'crashed' | 'failed';
  /** false: switched off for the shop */
  enabled: boolean;
  /** Version of the SDK on the server */
  sdk: string;
  /** Checksum of the plugins when they were loaded, and the one of the last menu; null: unknown */
  known: string | null;
  seen: string | null;
  entries: readonly ExtensionEntry[];
  /** Technical names */
  loaded: readonly string[];
  failed: readonly FailedExtension[];
  /** Names of the plugins during whose start the backend stopped */
  crashed: readonly string[];
  /** Asks the server for the present state (loader.ts) */
  refresh: (() => Promise<void>) | null;
  /** Whether the role has one of the rights (session.canAny) */
  canAny: (rights: ReadonlyArray<readonly [string, string]>) => boolean;
  /** Of the running application, for questions and addresses of plugins (layouts/ShellLayout.vue) */
  app: AppContext | null;
  config: AdminConfig | null;
}

const START: ExtensionState = { mode: 'idle', enabled: true, sdk: '', known: null, seen: null, entries: [], loaded: [], failed: [], crashed: [], refresh: null, canAny: () => false, app: null, config: null };

export const extensions = shallowReactive<ExtensionState>({ ...START });

export function resetExtensions(): void {
  Object.assign(extensions, START);
}

/** Plugins were switched on, off or updated since the page was loaded. Never a reason to reload it without asking. */
export const pluginsChanged = computed(() => extensions.mode === 'ready' && extensions.known !== null && extensions.seen !== null && extensions.known !== extensions.seen);

/** Asks the server whether plugins have changed, e.g. after a file or a route of a plugin was not found. */
export async function checkPlugins(): Promise<boolean> {
  await extensions.refresh?.().catch(() => undefined);

  return pluginsChanged.value;
}

/** Entries the user cannot use although the plugin is active. Missing rights are no mistake. */
export const extensionProblems = computed(() => extensions.entries.filter((entry) => !['ok', 'missing_rights'].includes(entry.status)));

/** Reloads the page; the browser asks if there is input that is not saved. */
export function reloadBackend(): void {
  window.location.reload();
}

/** Own keys of the session storage of this window; it may be full or forbidden. */
export const windowStorage = {
  get(key: string): string | null {
    try {
      return sessionStorage.getItem(key);
    } catch {
      return null;
    }
  },
  set(key: string, value: string): void {
    try {
      sessionStorage.setItem(key, value);
    } catch {
      // then it only lasts until the page is reloaded
    }
  },
  remove(key: string): void {
    try {
      sessionStorage.removeItem(key);
    } catch {
      // nothing to remove
    }
  },
};

/** Keys in the session storage: the user switched the plugins off / plugins being started / hashes of slow plugins */
export const OFF = 'nuevo5.extensions.off';
export const STARTING = 'nuevo5.extensions.starting';
export const SLOW = 'nuevo5.extensions.slow';

/** Loads the page with all plugins, after "?extensions=off", a start that did not end or for those that were too slow. */
export function startAgain(): void {
  [OFF, STARTING, SLOW].forEach(windowStorage.remove);
  reloadBackend();
}

/** Whether the frame has something to say about the plugins (ExtensionNotice.vue) */
export const hasNotice = computed(() => ['off', 'crashed', 'failed'].includes(extensions.mode) || pluginsChanged.value || extensions.failed.length > 0 || extensionProblems.value.length > 0);
