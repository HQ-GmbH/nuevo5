// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Saving of a record or a part of it: "changed" against concurrent saving (409: reload or save anyway), field errors
// (422), missing right (403) and the message for the user. Shown by SaveMessages.vue. Texts: i18n/shared.ts.
import { ref, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type FieldError, type Problem } from '../api/client';
import { useSessionStore } from '../stores/session';

export interface SaveMessage {
  type: 'success' | 'error' | 'warning';
  text: string;
}

export interface SaveOptions<TAnswer> {
  /** put (default) changes a record; post creates one and sends no "changed" */
  method?: 'put' | 'post';
  path: () => string;
  /** Last known state of the record, as the API sent it */
  changed: () => string | null;
  /** Takes over the answer, e.g. the new "changed" */
  done: (answer: TAnswer) => void;
  /** Key of an own text for a problem, e.g. by its code; with values for its placeholders as [key, values]; null: the general one */
  problemKey?: (problem: Problem) => ProblemText | null;
}

/** Key of a text, or the key with the values for its placeholders */
export type ProblemText = string | [key: string, values: Record<string, string>];

/** Key of the text for a problem that is neither a conflict nor a field error. */
export function problemKey(problem: Problem): string {
  if (problem.code === 'password_cancelled') {
    return 'save.passwordCancelled';
  }
  switch (problem.status) {
    case 0:
      return 'save.offline';
    case 403:
      return 'save.forbidden';
    case 404:
      return 'save.notFound';
    case 409:
      return 'save.refused';
    case 413:
      return 'save.tooLarge';
    case 422:
      return 'save.invalid';
    default:
      return 'save.failed';
  }
}

export function useSave<TBody extends object, TAnswer extends { changed: string | null }>(options: SaveOptions<TAnswer>): {
  saving: Ref<boolean>;
  conflict: Ref<boolean>;
  errors: Ref<FieldError[]>;
  message: Ref<SaveMessage | null>;
  save: (body: TBody, force?: boolean) => Promise<boolean>;
  fieldErrors: (field: string) => string[];
  clear: () => void;
} {
  const { t, te } = useI18n();
  const session = useSessionStore();
  const saving = ref(false);
  const conflict = ref(false);
  const errors = ref<FieldError[]>([]);
  const message = ref<SaveMessage | null>(null);

  function clear(): void {
    conflict.value = false;
    errors.value = [];
    message.value = null;
  }

  async function save(body: TBody, force = false): Promise<boolean> {
    // a second click while the first request runs would be answered with a conflict
    if (saving.value) {
      return false;
    }
    saving.value = true;
    clear();
    try {
      const api = session.api();
      const answer = options.method === 'post'
        ? await api.post<TAnswer>(options.path(), body)
        : await api.put<TAnswer>(options.path(), { ...body, changed: options.changed(), ...(force ? { force: true } : {}) });
      options.done(answer);
      message.value = { type: 'success', text: t('save.saved') };

      return true;
    } catch (error) {
      if (!(error instanceof ApiError)) {
        // a mistake in done() or in the page, not an answer of the API: do not hide it
        message.value = { type: 'error', text: t('save.failed') };
        throw error;
      }
      const { problem } = error;
      if (problem.status === 409 && problem.code === 'changed') {
        conflict.value = true;
      } else {
        errors.value = problem.status === 422 ? problem.errors ?? [] : [];
        const text = options.problemKey?.(problem) ?? problemKey(problem);
        message.value = { type: 'error', text: typeof text === 'string' ? t(text) : t(...text) };
      }

      return false;
    } finally {
      saving.value = false;
    }
  }

  /** Texts for the errors of a field, e.g. "name" or "positions.2.articleId". */
  function fieldErrors(field: string): string[] {
    return errors.value.filter((error) => error.field === field)
      .map(({ code }) => t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid'));
  }

  return { saving, conflict, errors, message, save, fieldErrors, clear };
}
