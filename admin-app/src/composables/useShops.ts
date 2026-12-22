// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shops of GET /v1/shops, loaded once per session and shared by all components.
import { computed, type ComputedRef, type Ref, ref, shallowRef } from 'vue';
import type { Shop } from '../api/types/common';
import { useSessionStore } from '../stores/session';

const shops = shallowRef<Shop[]>([]);
const failed = ref(false);
let loading: Promise<void> | null = null;
let loadedFor: number | null = null;

export interface ShopFilter {
  /** Only main shops */
  mainOnly?: boolean;
  /** Without the default shop, e.g. for translations */
  excludeDefault?: boolean;
}

export function filterShops(list: readonly Shop[], filter: ShopFilter): Shop[] {
  return list.filter((shop) => (!filter.mainOnly || shop.mainId === null) && (!filter.excludeDefault || !shop.default));
}

export function useShops(): { shops: Ref<Shop[]>; failed: Ref<boolean>; loaded: ComputedRef<boolean>; reload: () => Promise<void> } {
  const session = useSessionStore();

  function reload(): Promise<void> {
    failed.value = false;
    loadedFor = session.session?.user.id ?? null;
    loading = session.api().get<{ data: Shop[] }>('/shops').then((answer) => {
      shops.value = answer.data;
    }, () => {
      failed.value = true;
      loading = null;
    });

    return loading;
  }

  // another user may sign in without reloading the page
  if (loading === null || loadedFor !== (session.session?.user.id ?? null)) {
    void reload();
  }

  return { shops, failed, loaded: computed(() => shops.value.length > 0), reload };
}

/** Shop with a language: "– Hauptshop Englisch (English)". */
export function shopTitle(shop: Shop): string {
  return `${shop.mainId === null ? '' : '– '}${shop.name} (${shop.localeName})`;
}
