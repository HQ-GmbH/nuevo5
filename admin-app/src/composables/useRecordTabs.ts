// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Adds the record on screen to the bar of open records (stores/openTabs.ts).
import { nextTick, type Ref, watch } from 'vue';
import type { RouteLocationNormalizedLoaded } from 'vue-router';
import { missingRecord } from '../missingRecord';
import { isRecordPage, type useOpenTabsStore } from '../stores/openTabs';

/** To be called in setup(), after usePageTitle(). $failed: the layout shows an error instead of the page. */
export function useRecordTabs(route: Pick<RouteLocationNormalizedLoaded, 'name' | 'path' | 'params'>, title: Readonly<Ref<string>>, failed: () => boolean, store: ReturnType<typeof useOpenTabsStore>): void {
  function remember(): void {
    if (title.value !== '' && !failed() && isRecordPage(route)) {
      store.open(route.path, title.value);
    }
  }
  watch(title, remember);
  // deleted in the meantime, or never there
  watch(missingRecord, (path) => {
    if (path !== null) {
      store.close(path);
    }
  }, { flush: 'sync' });
  watch(() => route.path, async (path, previous) => {
    // "new" becomes the saved record: the page replaces the address
    if (previous.endsWith('/new')) {
      if (window.history.state?.replaced === true && path.startsWith(previous.slice(0, -'new'.length))) {
        store.replace(previous, path);
      } else {
        // left without saving: nothing was typed, or the user has discarded it (useUnsavedChanges.ts)
        store.close(previous);
      }
    }
    // the title stays the same between two records of the same name, e.g. two customers "Max Muster"
    await nextTick();
    if (route.path === path) {
      remember();
    }
  });
}
