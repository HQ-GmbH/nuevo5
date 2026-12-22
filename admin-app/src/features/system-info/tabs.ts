// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Tab of a page, kept in the address so that it can be linked and the back button works.
import { computed, type ComputedRef } from 'vue';
import { useRoute, useRouter } from 'vue-router';

/** To be called in setup(). An unknown or missing tab is the first one offered. */
export function useTabs<T extends string>(tabs: () => readonly T[]): { tab: ComputedRef<T | undefined>; select: (value: unknown) => void } {
  const route = useRoute();
  const router = useRouter();

  return {
    tab: computed(() => tabs().find((name) => name === route.query.tab) ?? tabs()[0]),
    select: (value) => {
      if (tabs().some((name) => name === value)) {
        // The state of a list belongs to its tab
        void router.replace({ query: { tab: String(value) } });
      }
    },
  };
}
