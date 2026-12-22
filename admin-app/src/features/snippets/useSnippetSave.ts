// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Saves texts from the list and from the dialog: mistakes at the field, question if somebody else changed a text.
import { ref, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { SnippetSaved, SnippetValue } from '../../api/types/snippets';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { valueErrors } from './snippets';

export function useSnippetSave(): {
  saving: Ref<boolean>;
  conflict: Ref<boolean>;
  message: Ref<string | null>;
  save: (values: Array<{ index: number; value: SnippetValue }>, force?: boolean) => Promise<SnippetSaved | null>;
  fieldErrors: (index: number) => string[];
  clear: () => void;
} {
  const { t, te } = useI18n();
  const session = useSessionStore();
  const saving = ref(false);
  const conflict = ref(false);
  const message = ref<string | null>(null);
  const errors = ref(new Map<number, string[]>());

  function clear(): void {
    conflict.value = false;
    message.value = null;
    errors.value = new Map();
  }

  function errorTexts(error: { code: string; line: number | null; message: string | null }): string[] {
    const key = `snippets.problem.${error.code}`;
    return [
      error.code === 'template' && error.line !== null ? t('snippets.problem.templateLine', { line: error.line }) : t(te(key) ? key : 'save.invalid'),
      ...(error.message !== null ? [t('snippets.problem.technical', { message: error.message })] : []),
    ];
  }

  async function save(values: Array<{ index: number; value: SnippetValue }>, force = false): Promise<SnippetSaved | null> {
    if (saving.value) {
      return null;
    }
    saving.value = true;
    clear();
    try {
      return await session.api().put<SnippetSaved>('/snippets/values', { items: values.map((item) => item.value), force });
    } catch (error) {
      if (!(error instanceof ApiError)) {
        throw error;
      }
      if (error.problem.status === 409 && error.problem.code === 'changed') {
        conflict.value = true;
        message.value = t('snippets.conflict');
      } else {
        message.value = t(problemKey(error.problem));
        errors.value = new Map([...valueErrors(error.problem)].map(([place, item]) => [values[place]?.index ?? place, errorTexts(item)]));
      }
      return null;
    } finally {
      saving.value = false;
    }
  }

  return { saving, conflict, message, save, fieldErrors: (index) => errors.value.get(index) ?? [], clear };
}
