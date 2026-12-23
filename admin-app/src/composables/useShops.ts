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

/** "Hauptshop (Deutsch, Deutschland)", but "Deutsch" instead of "Deutsch (Deutsch, Deutschland)". */
function named(shop: Shop, full: boolean): string {
  const [language = '', region = ''] = shop.localeName.replace(/\)$/, '').split(' (');
  const known = shop.name.toLowerCase().includes(language.toLowerCase());
  const more = known ? (full ? region : '') : [language, region].filter((part) => part !== '').join(', ');

  return more === '' ? shop.name : `${shop.name} (${more})`;
}

/**
 * Shop with its language, unless the name says it already; language shops with a dash. Several shops of the same name
 * ($list, by default all loaded ones) are told apart by the country, else by the number.
 */
export function shopTitle(shop: Shop, list: readonly Shop[] = shops.value): string {
  const others = list.filter((item) => item.id !== shop.id);
  const title = [named(shop, false), named(shop, true)].find((text, index) => !others.some((item) => named(item, index > 0) === text));

  return `${shop.mainId === null ? '' : '– '}${title ?? `${named(shop, true)}, #${shop.id}`}`;
}

/**
 * The same title for a shop that another answer of the API names by its number. $heading: without the dash. Loads the
 * shops if necessary; until then (or without them) the name of that answer.
 */
export function shopTitleOf(item: { id: number; name: string }, heading = false): string {
  const shop = useShops().shops.value.find((entry) => entry.id === item.id);
  const title = shop ? shopTitle(shop) : item.name;

  return heading && shop?.mainId != null ? title.slice(2) : title;
}
