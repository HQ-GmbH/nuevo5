// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Preview that follows the input after a short pause. An answer that is no longer up to date is dropped.
import { onBeforeUnmount, type Ref, ref, watch } from 'vue';
import { ApiError } from '../../api/client';
import { useSessionStore } from '../../stores/session';
import { previewStateOf, type PreviewState } from './searchSettings';

const DELAY_MS = 700;

/** $body: request, null as long as something is missing. */
export function useSearchPreview<T extends object>(path: string, body: () => Record<string, unknown> | null): { result: Ref<T | null>; state: Ref<PreviewState>; loading: Ref<boolean>; load: () => Promise<void> } {
  const session = useSessionStore();
  const result = ref<T | null>(null) as Ref<T | null>;
  const state = ref<PreviewState>('idle');
  const loading = ref(false);
  let request = 0;
  let timer: ReturnType<typeof setTimeout> | undefined;

  async function load(): Promise<void> {
    const current = ++request;
    const data = body();
    if (data === null) {
      result.value = null;
      state.value = 'incomplete';
      loading.value = false;
      return;
    }
    loading.value = true;
    try {
      const answer = await session.api().post<T>(path, data);
      if (current === request) {
        result.value = answer;
        state.value = 'idle';
      }
    } catch (error) {
      if (current === request) {
        result.value = null;
        state.value = error instanceof ApiError ? previewStateOf(error.problem) : 'failed';
      }
    } finally {
      if (current === request) {
        loading.value = false;
      }
    }
  }

  watch(() => JSON.stringify(body()), () => {
    clearTimeout(timer);
    timer = setTimeout(() => void load(), DELAY_MS);
  }, { immediate: true });
  onBeforeUnmount(() => {
    clearTimeout(timer);
    request++;
  });

  return { result, state, loading, load };
}
