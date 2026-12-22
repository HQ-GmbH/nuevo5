// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Clearing caches of the shop from any page (POST /v1/caches/clear): the question, the request and the message are in
// components/ClearCaches.vue, which the layout loads with the first question (docs/backend/caches.md).
import { ref, shallowRef } from 'vue';
import type { CacheClearResult, CacheName } from './api/types/caches';
import { ApiError } from './api/client';

/** In the order they are cleared */
export const ALL_CACHES: readonly CacheName[] = ['config', 'search', 'router', 'template', 'theme', 'http', 'proxy'];

/** What the button in the header clears; the server uses the same selection if none is sent */
export const SHOP_CACHES: readonly CacheName[] = ['config', 'search', 'template', 'http', 'proxy'];

/** Any of these rights is enough (CacheCleaner::RIGHTS) */
export const CLEAR_RIGHTS = [
  ['performance', 'clear'], ['pluginmanager', 'install'], ['pluginmanager', 'update'], ['theme', 'changeTheme'],
  ['theme', 'configureTheme'], ['theme', 'configureSystem'], ['config', 'update'],
] as const;

export interface ClearQuestion {
  caches: readonly CacheName[];
  answer: (cleared: boolean) => void;
}

export const clearQuestion = shallowRef<ClearQuestion | null>(null);
/** Stays true, so that the message is still shown after the dialog has been closed */
export const clearRequested = ref(false);
let pending: Promise<boolean> | null = null;

/**
 * Asks, clears and shows the result. True once something has been cleared; false if the user cancelled or it failed. A
 * second call while the question is open gets the same answer.
 */
export function askToClearCaches(caches: readonly CacheName[] = SHOP_CACHES): Promise<boolean> {
  clearRequested.value = true;
  pending ??= new Promise((resolve) => {
    clearQuestion.value = {
      caches,
      answer: (cleared) => {
        clearQuestion.value = null;
        pending = null;
        resolve(cleared);
      },
    };
  });

  return pending;
}

/** Ctrl+Alt+X as in the classic backend. AltGr is reported as Ctrl+Alt by Windows, but types a character. */
export function isClearShortcut(event: Pick<KeyboardEvent, 'altKey' | 'code' | 'ctrlKey' | 'getModifierState' | 'key' | 'metaKey' | 'repeat' | 'shiftKey'>): boolean {
  // macOS sends another character with Alt, therefore also the position of the key
  const isX = event.key.toLowerCase() === 'x' || (!/^[a-z]$/i.test(event.key) && event.code === 'KeyX');

  return isX && event.ctrlKey && event.altKey && !event.metaKey && !event.shiftKey && !event.repeat && !event.getModifierState('AltGraph');
}

export interface ClearMessage {
  type: 'success' | 'warning' | 'error';
  /** Key of the text */
  text: string;
  failed: CacheName[];
}

export function clearResultMessage(result: CacheClearResult): ClearMessage {
  if (result.failed.length === 0) {
    return { type: 'success', text: 'clearCaches.done', failed: [] };
  }

  return result.cleared.length === 0 ? { type: 'error', text: 'clearCaches.failed', failed: [] } : { type: 'warning', text: 'clearCaches.partly', failed: result.failed };
}

export function clearErrorMessage(error: unknown): ClearMessage {
  const status = error instanceof ApiError ? error.status : null;
  const text = { 0: 'clearCaches.offline', 403: 'clearCaches.forbidden', 409: 'clearCaches.busy' }[status ?? -1] ?? 'clearCaches.failed';

  return { type: 'error', text, failed: [] };
}
