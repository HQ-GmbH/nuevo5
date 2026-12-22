// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Open records: the pages of single records a user has opened, as tabs below the header. Per tab of the browser and user
// in the sessionStorage, as titles may contain names of customers; removed when signing out.
import { defineStore } from 'pinia';
import { ref } from 'vue';

export interface OpenTab {
  /** Address below the path of the backend, without query */
  path: string;
  title: string;
}

export const MAX_TABS = 12;
const PREFIX = 'nuevo5.tabs.';

/** Entries that this code could have written itself; anything else is dropped. */
export function parseTabs(text: string | null): OpenTab[] {
  let value: unknown = null;
  try {
    value = JSON.parse(text ?? '[]');
  } catch {
    return [];
  }

  return (Array.isArray(value) ? value : [])
    .filter((item): item is OpenTab => typeof item === 'object' && item !== null && typeof item.path === 'string' && /^\/(?!\/)/.test(item.path) && typeof item.title === 'string')
    .slice(0, MAX_TABS)
    .map(({ path, title }) => ({ path, title: title.slice(0, 200) }));
}

/** Lists and frames whose path has a parameter although they show no single record */
const NO_RECORDS = ['legacy', 'not-found', 'content-entries'];

/** Pages of one record: with a parameter in the path, or for a new one. */
export function isRecordPage(route: { name?: unknown; path: string; params: Readonly<Record<string, unknown>> }): boolean {
  const name = typeof route.name === 'string' ? route.name : '';

  return !NO_RECORDS.includes(name) && (name.endsWith('-new') || Object.values(route.params).some((value) => typeof value === 'string' && value !== ''));
}

export const useOpenTabsStore = defineStore('openTabs', () => {
  const tabs = ref<OpenTab[]>([]);
  let key: string | null = null;

  function write(): void {
    try {
      if (key !== null && tabs.value.length > 0) {
        sessionStorage.setItem(key, JSON.stringify(tabs.value));
      } else if (key !== null) {
        sessionStorage.removeItem(key);
      }
    } catch {
      // storage is full or forbidden: the tabs last until the page is reloaded
    }
  }

  /** Removes the tabs of all users except $keep from the browser tab. */
  function forget(keep: string | null): void {
    try {
      Array.from({ length: sessionStorage.length }, (_, index) => sessionStorage.key(index) ?? '')
        .filter((name) => name.startsWith(PREFIX) && name !== keep)
        .forEach((name) => sessionStorage.removeItem(name));
    } catch {
      // storage is forbidden: nothing to remove
    }
  }

  /** Takes over the tabs of the signed-in user. */
  function start(userId: number): void {
    const own = `${PREFIX}${userId}`;
    if (key === own) {
      return;
    }
    key = own;
    forget(own);
    try {
      // the input of a new record did not survive the reload; the page on screen adds itself again
      tabs.value = parseTabs(sessionStorage.getItem(own)).filter((tab) => !tab.path.endsWith('/new'));
    } catch {
      tabs.value = [];
    }
  }

  /** Signed out: nothing stays behind. */
  function end(): void {
    key = null;
    tabs.value = [];
    forget(null);
  }

  /** The page is open now. With too many the oldest one goes. */
  function open(path: string, title: string): void {
    const tab = tabs.value.find((item) => item.path === path);
    if (tab === undefined) {
      tabs.value = [...tabs.value, { path, title }].slice(-MAX_TABS);
      write();
    } else if (tab.title !== title) {
      tab.title = title;
      write();
    }
  }

  /** A new record has been saved and has its own address now. */
  function replace(from: string, to: string): void {
    tabs.value = tabs.value.flatMap((tab) => (tab.path !== from ? [tab] : tabs.value.some((other) => other.path === to) ? [] : [{ ...tab, path: to }]));
    write();
  }

  /** Returns the address to show if the closed tab was the current one: its neighbour, else null. */
  function close(path: string): string | null {
    const index = tabs.value.findIndex((tab) => tab.path === path);
    if (index < 0) {
      return null;
    }
    tabs.value = tabs.value.filter((tab) => tab.path !== path);
    write();

    return tabs.value[Math.min(index, tabs.value.length - 1)]?.path ?? null;
  }

  return { tabs, start, end, open, replace, close };
});
