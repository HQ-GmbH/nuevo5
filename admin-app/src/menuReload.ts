// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { type Ref, ref, watch } from 'vue';
import type { RouteLocationNormalizedLoaded } from 'vue-router';

/**
 * Loads the menu now and with every change of the page, as rights and plugins may have changed in the classic backend
 * in the meantime. "failed" tells whether the last attempt failed.
 */
export function useMenuReload(
  route: Pick<RouteLocationNormalizedLoaded, 'name' | 'meta'>,
  session: { loadMenu: () => Promise<void> },
): { failed: Ref<boolean> } {
  const failed = ref(false);
  watch(() => route.name, async () => {
    if (route.meta.public === true) {
      return;
    }
    try {
      await session.loadMenu();
      failed.value = false;
    } catch {
      failed.value = true;
    }
  }, { immediate: true });

  return { failed };
}
