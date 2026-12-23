// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Preview of the pages with a form (settings, free areas): their unsaved input, checked by the server as when saving.
import type { Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type FieldError, type Problem } from '../../api/client';
import type { EmotionPreview } from '../../api/types/emotions';
import { problemKey, type SaveMessage } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';

/** Key of the text for a refused preview: nothing should have been saved, so "not saved" would be wrong. */
export function previewProblemKey(problem: Problem): string {
  const key = problemKey(problem);

  return key === 'save.failed' || key === 'save.invalid' ? 'emotionPreview.refused' : key;
}

/** To be called in setup(). $body: what would be saved; null: refused by the page, which says why. */
export function usePagePreview(id: () => string, body: () => object | null, { errors, message }: { errors: Ref<FieldError[]>; message: Ref<SaveMessage | null> }): () => Promise<EmotionPreview | null> {
  const { t } = useI18n();
  const session = useSessionStore();

  return async () => {
    const draft = body();
    if (draft === null) {
      return null;
    }
    errors.value = [];
    message.value = null;
    try {
      return await session.api().post<EmotionPreview>(`/emotions/${id()}/preview`, draft);
    } catch (error) {
      if (!(error instanceof ApiError)) {
        throw error;
      }
      const { problem } = error;
      errors.value = problem.status === 422 ? problem.errors ?? [] : [];
      message.value = { type: 'error', text: t(previewProblemKey(problem)) };

      return null;
    }
  };
}
