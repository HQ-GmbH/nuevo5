// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// The steps all pages of a single record share: loading, unsaved input, saving with the question about consequences,
// deleting. The page only fills its fields and builds the body.
import { computed, type ComputedRef, type Ref, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type Problem } from '../../api/client';
import type { BaseDataProblem, Consequence } from '../../api/types/countries-currencies';
import { useDelete } from '../../composables/useDelete';
import { type SaveMessage, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { errorKey, moduleProblemKey } from './helpers';

/** Question about consequences, shown by ConsequencesDialog.vue. */
export interface ConsequencesQuestion {
  consequences: Consequence[];
  answer: (confirmed: boolean) => void;
}

/** Keeps the consequences of a refused saving and asks for them. */
export function useConsequences(): {
  question: Ref<ConsequencesQuestion | null>;
  take: (problem: Problem) => void;
  confirmed: (attempt: (confirmed: boolean) => Promise<boolean>) => Promise<boolean>;
} {
  const question = shallowRef<ConsequencesQuestion | null>(null);
  let found: Consequence[] | null = null;

  function take(problem: Problem): void {
    if (problem.code === 'confirm_changes') {
      found = (problem as BaseDataProblem).consequences ?? [];
    }
  }

  /** Runs $attempt; if it is refused because of consequences, once more after the user has agreed. */
  async function confirmed(attempt: (confirmed: boolean) => Promise<boolean>): Promise<boolean> {
    found = null;
    if (await attempt(false)) {
      return true;
    }
    const consequences = found as Consequence[] | null;
    if (consequences === null) {
      return false;
    }
    const agreed = await new Promise<boolean>((resolve) => {
      question.value = { consequences, answer: resolve };
    });
    question.value = null;

    return agreed && attempt(true);
  }

  return { question, take, confirmed };
}

export interface RecordOptions<TRecord> {
  id: () => string | undefined;
  /** Path of the resource, e.g. "/countries" */
  path: string;
  /** Names of the routes of the record and of the list */
  route: string;
  list: string;
  /** Type of the usage check */
  type: string;
  /** Fills the fields; null: a new record */
  fill: (record: TRecord | null) => void;
  body: () => object;
  /** Consequences of deleting, in the words of the page */
  deleteText?: (record: TRecord) => string;
}

export interface RecordPage<TRecord> {
  record: Ref<TRecord | null>;
  loadError: Ref<string | null>;
  dirty: ComputedRef<boolean>;
  canSave: ComputedRef<boolean>;
  canDelete: ComputedRef<boolean>;
  saving: Ref<boolean>;
  message: Ref<SaveMessage | null>;
  conflict: Ref<boolean>;
  question: Ref<ConsequencesQuestion | null>;
  errors: (field: string) => string[];
  attributeErrors: ComputedRef<Record<string, string>>;
  save: (force?: boolean) => Promise<boolean>;
  reload: () => Promise<void>;
  deleting: Ref<boolean>;
  deleteError: Ref<string | null>;
  remove: (label: string) => Promise<boolean>;
}

/** To be called in setup(). */
export function useRecord<TRecord extends { id: number; changed: string }>(options: RecordOptions<TRecord>): RecordPage<TRecord> {
  const { t, te } = useI18n();
  const router = useRouter();
  const session = useSessionStore();
  const noteMissing = useMissingRecord();
  const record = shallowRef<TRecord | null>(null) as Ref<TRecord | null>;
  const loadError = ref<string | null>(null);
  const original = ref('');
  const dirty = computed(() => JSON.stringify(options.body()) !== original.value);
  let leaving = false;
  useUnsavedChanges(() => dirty.value && !leaving);

  function show(next: TRecord | null): void {
    record.value = next;
    options.fill(next);
    original.value = JSON.stringify(options.body());
  }

  async function load(): Promise<void> {
    leaving = false;
    loadError.value = null;
    show(null);
    const id = options.id();
    if (!id) {
      return;
    }
    try {
      const answer = await session.api().get<TRecord>(`${options.path}/${id}`);
      if (options.id() === id) {
        show(answer);
      }
    } catch (error) {
      noteMissing(error);
      loadError.value = t(error instanceof ApiError && error.status === 404 ? 'baseData.notFound' : 'baseData.loadFailed');
    }
  }
  watch(options.id, () => void load(), { immediate: true });

  const consequences = useConsequences();
  const saver = useSave<object, TRecord>({
    // read with every saving: after creating, the same component goes on as the page of the new record
    get method() { return options.id() ? 'put' : 'post'; },
    path: () => (options.id() ? `${options.path}/${options.id()}` : options.path),
    changed: () => record.value?.changed ?? null,
    problemKey: (problem) => {
      consequences.take(problem);

      return moduleProblemKey(problem);
    },
    done: (answer) => {
      show(answer);
      if (!options.id()) {
        leaving = true;
        void router.replace({ name: options.route, params: { id: answer.id } });
      }
    },
  });

  const remover = useDelete({
    type: options.type,
    path: (id) => `${options.path}/${id}`,
    problemKey: moduleProblemKey,
    ...(options.deleteText ? { text: () => (record.value === null ? '' : options.deleteText!(record.value)) } : {}),
    done: () => {
      leaving = true;
      void router.push({ name: options.list });
    },
  });

  return {
    record,
    loadError,
    dirty,
    canSave: computed(() => session.can('config', options.id() ? 'update' : 'create')),
    canDelete: computed(() => record.value !== null && session.can('config', 'delete')),
    saving: saver.saving,
    message: saver.message,
    conflict: saver.conflict,
    question: consequences.question,
    errors: (field) => saver.errors.value.filter((error) => error.field === field).map(({ code }) => t(errorKey(code, te))),
    attributeErrors: computed(() => Object.fromEntries(saver.errors.value
      .filter((error) => error.field.startsWith('attributes.'))
      .map((error) => [error.field.slice('attributes.'.length), error.code]))),
    save: (force = false) => consequences.confirmed((confirmed) => saver.save({ ...options.body(), ...(confirmed ? { confirmed: true } : {}) }, force)),
    reload: () => {
      saver.clear();

      return load();
    },
    deleting: remover.busy,
    deleteError: remover.error,
    remove: async (label) => record.value !== null && remover.remove(record.value.id, label),
  };
}
