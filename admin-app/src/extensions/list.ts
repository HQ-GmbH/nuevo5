// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// List of the plugins with a part in the backend (GET /v1/extensions).
import { useSessionStore } from '../stores/session';
import { extensions } from './state';
import type { ExtensionEntry, ExtensionList } from './types';

/** Longest wait for the list (milliseconds) */
const LIMIT = 10_000;

export class TooSlow extends Error {}

export function limited<T>(work: Promise<T>, time: number): Promise<T> {
  let timer: ReturnType<typeof setTimeout> | undefined;

  return Promise.race([work, new Promise<never>((_resolve, reject) => {
    timer = setTimeout(() => reject(new TooSlow(`Not ready within ${time / 1000} seconds`)), time);
  })]).finally(() => clearTimeout(timer));
}

export async function fetchExtensions(): Promise<ExtensionList> {
  const list = await limited(useSessionStore().api().get<ExtensionList | null>('/extensions'), LIMIT);
  if (!Array.isArray(list?.data)) {
    throw new Error('The answer is no list of extensions');
  }
  return list;
}

export function takeOver(list: ExtensionList): void {
  extensions.enabled = list.enabled;
  extensions.sdk = list.sdk;
  extensions.known = list.state;
  extensions.entries = list.data;
}

/** Entries with a script the backend can start. The address is always one of this server. */
export function startable(entries: readonly ExtensionEntry[]): ExtensionEntry[] {
  return entries.filter((entry) => entry.status === 'ok' && typeof entry.entry === 'string'
    && /^\/(?:[A-Za-z0-9._~%-]+\/)+$/.test(entry.baseUrl ?? '') && /^[0-9A-Za-z]+$/.test(entry.hash ?? ''));
}

/**
 * After an action on plugins. True if scripts were added, removed or changed: only loading the page anew helps then.
 * Otherwise the backend takes over the new state, so nobody is told about a change they made themselves.
 */
export async function scriptsChanged(): Promise<boolean> {
  if (extensions.mode === 'idle') {
    return false;
  }
  const list = await fetchExtensions().catch(() => null);
  if (list === null) {
    return false;
  }
  const scripts = (entries: readonly ExtensionEntry[]): string => startable(entries).map((entry) => `${entry.plugin} ${entry.hash}`).sort().join('\n');
  if (extensions.mode === 'ready' && scripts(list.data) !== scripts(extensions.entries)) {
    return true;
  }
  takeOver(list);

  return false;
}
