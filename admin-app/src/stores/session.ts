// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { ApiError, type AdminApiClient } from '../api/client';
import type { MenuItem, SessionData } from '../api/types/common';
import { extensions } from '../extensions/state';

export const useSessionStore = defineStore('session', () => {
  const session = ref<SessionData | null>(null);
  const menu = ref<MenuItem[]>([]);
  const checked = ref(false);
  let client: AdminApiClient | null = null;

  const isAuthenticated = computed(() => session.value !== null);

  function use(api: AdminApiClient): void {
    client = api;
  }

  function api(): AdminApiClient {
    if (client === null) {
      throw new Error('Admin API client not set');
    }
    return client;
  }

  function apply(data: SessionData | null): void {
    session.value = data;
    api().setCsrfToken(data?.csrfToken ?? null);
    if (data === null) {
      menu.value = [];
    }
  }

  /** Restores an existing session (also one from the classic backend). */
  async function restore(): Promise<void> {
    try {
      apply(await api().get<SessionData>('/me'));
    } catch (error) {
      if (!(error instanceof ApiError) || error.status !== 401) {
        throw error;
      }
      apply(null);
    } finally {
      checked.value = true;
    }
  }

  async function login(username: string, password: string): Promise<void> {
    apply(await api().post<SessionData>('/auth/login', { username, password }));
  }

  async function logout(): Promise<void> {
    try {
      await api().post('/auth/logout');
    } finally {
      apply(null);
    }
  }

  async function loadMenu(): Promise<void> {
    const answer = await api().get<{ items: MenuItem[]; extensions?: string }>('/menu');
    menu.value = answer.items;
    extensions.seen = answer.extensions ?? null;
  }

  /** Rights and menu again, e.g. after a change that brought new ones. */
  async function refresh(): Promise<void> {
    session.value = await api().get<SessionData>('/me');
    await loadMenu();
  }

  /**
   * Whether the role has a right, only for showing or hiding actions: the API checks every request itself. True if the
   * server does not send the rights yet.
   */
  function can(resource: string, privilege: string): boolean {
    const privileges = session.value?.privileges;
    return privileges === undefined || (Object.hasOwn(privileges, resource) && privileges[resource]!.includes(privilege));
  }

  /** One of the rights is enough. */
  function canAny(rights: ReadonlyArray<readonly [string, string]>): boolean {
    return rights.some(([resource, privilege]) => can(resource, privilege));
  }

  function expired(): void {
    apply(null);
  }

  return { session, menu, checked, isAuthenticated, use, api, restore, login, logout, loadMenu, refresh, expired, can, canAny };
});
