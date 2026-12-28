// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages that need the room of the whole window, e.g. for designing: the frame (ShellLayout.vue) leaves out its menu and the
// open records as long as such a page asks for it. The page has to offer a way back (docs/backend/shell.md).
import { onScopeDispose, readonly, ref, watch } from 'vue';

const asked = ref<symbol | null>(null);

/** Name of the page that has the whole window, null: menu and open records are shown */
export const wholeWindow = readonly(asked);

/** For the setup() of a page; ends with the page. */
export function useWholeWindow(wanted: () => boolean): void {
  const page = Symbol('page');
  // the next page may have asked before this one is gone
  const release = (): void => {
    if (asked.value === page) {
      asked.value = null;
    }
  };
  watch(wanted, (value) => {
    if (value) {
      asked.value = page;
    } else {
      release();
    }
  }, { immediate: true, flush: 'sync' });
  onScopeDispose(release);
}
