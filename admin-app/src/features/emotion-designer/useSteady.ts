// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { onScopeDispose, readonly, type Ref, ref, watch } from 'vue';

/** Follows $source, but waits as long as $busy: for a layout that must not change under an open dialog. */
export function useSteady<T>(source: () => T, busy: () => boolean, interval = 300): Readonly<Ref<T>> {
  const value = ref(source()) as Ref<T>;
  let timer: ReturnType<typeof setTimeout> | undefined;
  const follow = (): void => {
    clearTimeout(timer);
    if (source() === value.value) {
      return;
    }
    if (busy()) {
      timer = setTimeout(follow, interval);
    } else {
      value.value = source();
    }
  };
  watch(source, follow);
  onScopeDispose(() => clearTimeout(timer));

  return readonly(value) as Readonly<Ref<T>>;
}
