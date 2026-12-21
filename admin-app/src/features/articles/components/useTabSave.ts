// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Saving of a tab of the article page with its own endpoint (C3c7 to C3c9): "changed" of the article against
// concurrent saving (409 → offer reloading or saving anyway), field errors of a 422 answer, messages.
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type FieldError } from '../../../api/client';
import { useSessionStore } from '../../../stores/session';

export function useTabSave<T extends { changed: string | null }>(path: () => string, changed: () => string | null, done: (data: T) => void, emitSaved: (changed: string | null) => void) {
  const { t, te } = useI18n();
  const session = useSessionStore();
  const saving = ref(false);
  const conflict = ref(false);
  const errors = ref<FieldError[]>([]);
  const message = ref<{ type: 'success' | 'error' | 'warning'; text: string } | null>(null);

  function problemText(error: unknown): string {
    return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
  }

  async function save(body: Record<string, unknown>, force = false): Promise<void> {
    saving.value = true;
    conflict.value = false;
    message.value = null;
    try {
      const data = await session.api().put<T>(path(), { ...body, changed: changed(), ...(force ? { force: true } : {}) });
      errors.value = [];
      done(data);
      emitSaved(data.changed);
      message.value = { type: 'success', text: t('articleTabs.common.saved') };
    } catch (error) {
      if (error instanceof ApiError && error.problem.status === 409 && error.problem.code === 'changed') {
        conflict.value = true;
      } else if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
        errors.value = error.problem.errors;
        message.value = { type: 'error', text: t('articleTabs.common.invalid') };
      } else if (error instanceof ApiError && error.problem.status === 403) {
        message.value = { type: 'error', text: t('articleTabs.common.forbidden') };
      } else {
        message.value = { type: 'error', text: problemText(error) };
      }
    } finally {
      saving.value = false;
    }
  }

  /** Text for the error code of a field ("links.0.link"), looked up in the tab's own texts, then the common ones. */
  function fieldError(field: string, prefix: string): string[] {
    const code = errors.value.find((error) => error.field === field)?.code;
    if (!code) {
      return [];
    }
    const own = `articleTabs.${prefix}.error.${code}`;
    const common = `articleTabs.common.error.${code}`;
    return [te(own) ? t(own) : te(common) ? t(common) : t('articleTabs.common.error.invalid')];
  }

  return { saving, conflict, errors, message, save, fieldError, problemText };
}
