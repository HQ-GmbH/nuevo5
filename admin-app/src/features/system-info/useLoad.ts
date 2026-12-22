// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Loads one answer for a tab or card, with the text for a failure.
import { ref, type Ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { useSessionStore } from '../../stores/session';

/** To be called in setup(). */
export function useLoad<T>(path: () => string, method: 'get' | 'post' = 'get'): {
  data: Ref<T | null>;
  error: Ref<string | null>;
  busy: Ref<boolean>;
  load: () => Promise<void>;
} {
  const { t } = useI18n();
  const session = useSessionStore();
  const data = shallowRef<T | null>(null) as Ref<T | null>;
  const error = ref<string | null>(null);
  const busy = ref(false);

  async function load(): Promise<void> {
    if (busy.value) {
      return;
    }
    busy.value = true;
    error.value = null;
    try {
      data.value = method === 'get' ? await session.api().get<T>(path()) : await session.api().post<T>(path(), {});
    } catch (e) {
      error.value = t(e instanceof ApiError && e.status === 403 ? 'systemInfo.forbidden' : 'systemInfo.loadFailed');
    } finally {
      busy.value = false;
    }
  }

  return { data, error, busy, load };
}
