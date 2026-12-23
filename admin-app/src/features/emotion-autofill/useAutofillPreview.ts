// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Asks for the preview after a short pause; only the last answer counts.
import { onScopeDispose, ref, type Ref, shallowRef, watch } from 'vue';
import { ApiError, type FieldError } from '../../api/client';
import type { AutofillPreview, AutofillPreviewInput } from '../../api/types/emotions';
import { useSessionStore } from '../../stores/session';

const DELAY_MS = 700;

/** idle: see "preview"; refused: see "errors"; shop: it is not active; forbidden: no right to see product streams */
export type PreviewState = 'idle' | 'refused' | 'shop' | 'forbidden' | 'failed';

export interface AutofillPreviewLoader {
  /** Stays while the next answer is on its way */
  preview: Ref<AutofillPreview | null>;
  state: Ref<PreviewState>;
  errors: Ref<FieldError[]>;
  loading: Ref<boolean>;
  reload: () => Promise<void>;
}

/** To be called in setup(). $request: null if there is nothing to ask. */
export function useAutofillPreview(request: () => AutofillPreviewInput | null): AutofillPreviewLoader {
  const session = useSessionStore();
  const preview = shallowRef<AutofillPreview | null>(null);
  const state = ref<PreviewState>('idle');
  const errors = ref<FieldError[]>([]);
  const loading = ref(false);
  let current = 0;
  let timer: ReturnType<typeof setTimeout> | undefined;

  function show(answer: AutofillPreview | null, next: PreviewState = 'idle', refused: FieldError[] = []): void {
    preview.value = answer;
    state.value = next;
    errors.value = refused;
    loading.value = false;
  }

  async function reload(): Promise<void> {
    clearTimeout(timer);
    const mine = ++current;
    const body = request();
    if (body === null) {
      show(null);
      return;
    }
    loading.value = true;
    try {
      const answer = await session.api().post<AutofillPreview>('/emotions/autofill/preview', body);
      if (mine === current) {
        show(answer);
      }
    } catch (error) {
      if (mine !== current) {
        return;
      }
      const { status = 0, errors: refused = [] } = error instanceof ApiError ? error.problem : {};
      show(null, status === 403 ? 'forbidden' : status !== 422 ? 'failed' : refused.some(({ field }) => field === 'shopId') ? 'shop' : 'refused', status === 422 ? refused : []);
      if (!(error instanceof ApiError)) {
        throw error;
      }
    }
  }

  // the text, because the request is built anew with every change on the page
  watch(() => JSON.stringify(request()), (next) => {
    clearTimeout(timer);
    current++;
    if (next === 'null') {
      show(null);
      return;
    }
    loading.value = true;
    timer = setTimeout(() => void reload(), DELAY_MS);
  }, { immediate: true });
  onScopeDispose(() => {
    clearTimeout(timer);
    current++;
  });

  return { preview, state, errors, loading, reload };
}
