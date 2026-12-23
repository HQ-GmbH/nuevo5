// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Deleting a record: looks up where it is used, names the consequences, deletes, and asks again if the API answers that
// it is in use after all. Texts: i18n/shared.ts.
import { ref, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { type AdminApiClient, ApiError, type Problem } from '../api/client';
import type { Usage, UsagePreview, UsageSuggestion } from '../api/types/common';
import { useSessionStore } from '../stores/session';
import { useConfirm } from './confirm';
import { problemKey } from './useSave';

export interface DeleteFindings {
  usages: Usage[];
  suggestion: UsageSuggestion;
  forceable: boolean;
}

export type DeleteResult = 'deleted' | 'cancelled';

const UNUSED: DeleteFindings = { usages: [], suggestion: null, forceable: true };

/**
 * Steps of deleting, without texts and dialog. $confirm shows the findings; with forceable: false it only informs and its
 * answer does not matter. Errors of the API are thrown as ApiError.
 */
export async function deleteRecord(
  api: Pick<AdminApiClient, 'get' | 'delete'>,
  record: { type: string; id: number; path: string },
  confirm: (findings: DeleteFindings) => Promise<boolean>,
): Promise<DeleteResult> {
  let findings = await preview(api, record.type, record.id);
  for (;;) {
    if (!(await confirm(findings)) || !findings.forceable) {
      return 'cancelled';
    }
    try {
      await api.delete(findings.usages.length > 0 ? `${record.path}?force=1` : record.path);

      return 'deleted';
    } catch (error) {
      // used since the preview, or the type has no preview: ask again with what the API found. An answer without
      // "usages" is one of the module itself (e.g. the configurator) and is passed on.
      if (!(error instanceof ApiError) || error.status !== 409 || error.problem.code !== 'in_use' || !error.problem.usages) {
        throw error;
      }
      findings = { usages: error.problem.usages, suggestion: error.problem.suggestion ?? null, forceable: error.problem.forceable === true };
    }
  }
}

/** Findings before deleting. 404: the type has no check of its own; then the dialog comes without usages. */
async function preview(api: Pick<AdminApiClient, 'get'>, type: string, id: number): Promise<DeleteFindings> {
  try {
    const answer = await api.get<UsagePreview>(`/usages/${type}?${new URLSearchParams({ 'ids[]': String(id) })}`);
    const found = answer.data.find((item) => item.id === id);

    return found ? { usages: found.usages, suggestion: found.suggestion, forceable: found.forceable } : UNUSED;
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) {
      return UNUSED;
    }
    throw error;
  }
}

export interface DeleteOptions {
  /** Type of the usage check, e.g. "manufacturer"; a function if the page learns it later */
  type: string | (() => string);
  /** Path of the DELETE route, e.g. (id) => `/manufacturers/${id}` */
  path: (id: number) => string;
  done: (id: number) => void;
  /** Consequences in the words of the page instead of the general sentence, asked for with each question (language) */
  text?: () => string;
  /** Key of an own text for a problem, e.g. by its code; null: the general one */
  problemKey?: (problem: Problem) => string | null;
}

/** To be called in setup(). remove() returns true if the record was deleted; $label names it in the question. */
export function useDelete(options: DeleteOptions): {
  remove: (id: number, label: string) => Promise<boolean>;
  busy: Ref<boolean>;
  error: Ref<string | null>;
} {
  const { t } = useI18n();
  const session = useSessionStore();
  const ask = useConfirm();
  const busy = ref(false);
  const error = ref<string | null>(null);
  let running = false;

  /** The page shows no progress while the question waits for its answer. */
  async function confirm(question: Parameters<typeof ask>[0]): Promise<boolean> {
    busy.value = false;
    const confirmed = await ask(question);
    busy.value = confirmed;

    return confirmed;
  }

  async function remove(id: number, label: string): Promise<boolean> {
    if (running) {
      return false;
    }
    running = true;
    busy.value = true;
    error.value = null;
    try {
      const result = await deleteRecord(session.api(), { type: typeof options.type === 'function' ? options.type() : options.type, id, path: options.path(id) }, (findings) => confirm({
        title: t(findings.forceable ? 'confirm.deleteTitle' : 'confirm.blockedTitle', { label }),
        text: findings.forceable ? options.text?.() ?? t('confirm.deleteText') : t('confirm.blockedText'),
        confirmLabel: t('confirm.delete'),
        danger: true,
        usages: findings.usages,
        suggestion: findings.suggestion,
        blocked: !findings.forceable,
      }));
      if (result === 'deleted') {
        options.done(id);
      }

      return result === 'deleted';
    } catch (e) {
      if (!(e instanceof ApiError)) {
        throw e;
      }
      error.value = t(options.problemKey?.(e.problem) ?? problemKey(e.problem));

      return false;
    } finally {
      running = false;
      busy.value = false;
    }
  }

  return { remove, busy, error };
}
