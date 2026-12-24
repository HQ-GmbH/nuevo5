// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// What the pages of a set and of a property have in common: loading, creating, saving with the check for changes of
// others, free text fields, and the question before leaving with unsaved input.
import { computed, onMounted, type Ref, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { AttributeField, FieldValue } from '../../api/types/common';
import { type SaveMessage, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { attributeFields, changedValues } from '../../forms';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';

interface StoredRecord {
  id: number;
  changed: string;
  attributes: Record<string, FieldValue>;
}

export interface RecordFormOptions<TRecord extends StoredRecord> {
  /** Parameter of the page; undefined: a new record */
  id: () => string | undefined;
  /** List endpoint, e.g. "/property-sets" */
  path: string;
  /** Route of an existing record */
  route: string;
  /** Takes the record over into the form; null: a new one */
  apply: (record: TRecord | null) => void;
  /** Input without the free text fields; also decides whether there is something to save */
  body: () => object;
}

export function useRecordForm<TRecord extends StoredRecord>(options: RecordFormOptions<TRecord>) {
  const { t } = useI18n();
  const router = useRouter();
  const session = useSessionStore();
  const noteMissing = useMissingRecord();

  const record = shallowRef<TRecord | null>(null) as Ref<TRecord | null>;
  const loadError = ref<string | null>(null);
  const ready = ref(false);
  const attributes = ref<Record<string, FieldValue>>({});
  const fields = shallowRef<AttributeField[]>([]);
  /** Input as it was loaded or saved */
  const saved = ref('');

  const attributeChanges = computed(() => changedValues(attributeFields(fields.value, record.value?.attributes ?? {}), attributes.value));
  const creating = computed(() => options.id() === undefined);
  const dirty = computed(() => ready.value && (JSON.stringify(options.body()) !== saved.value || (Object.keys(attributeChanges.value).length > 0 && !creating.value)));

  function take(next: TRecord | null): void {
    record.value = next;
    attributes.value = next !== null ? { ...next.attributes } : defaults(fields.value);
    options.apply(next);
    saved.value = JSON.stringify(options.body());
    ready.value = true;
  }

  function defaults(from: readonly AttributeField[]): Record<string, FieldValue> {
    return Object.fromEntries(from.filter((field) => field.default !== null).map((field) => [field.name, field.default]));
  }

  /** Event "loaded" of AttributeForm: a new record starts with the defaults of the fields. */
  function attributesLoaded(loaded: AttributeField[]): void {
    fields.value = loaded;
    if (record.value === null) {
      attributes.value = { ...defaults(loaded), ...attributes.value };
    }
  }

  async function load(): Promise<void> {
    const id = options.id();
    loadError.value = null;
    update.clear();
    create.clear();
    if (id === undefined) {
      take(null);
      return;
    }
    try {
      const answer = await session.api().get<TRecord>(`${options.path}/${id}`);
      if (id === options.id()) {
        take(answer);
      }
    } catch (error) {
      noteMissing(error);
      ready.value = false;
      loadError.value = t(error instanceof ApiError && error.status === 404 ? 'save.notFound' : 'properties.loadFailed');
    }
  }

  const update = useSave<object, TRecord>({ path: () => `${options.path}/${options.id() ?? ''}`, changed: () => record.value?.changed ?? null, done: take });
  const create = useSave<object, TRecord>({ method: 'post', path: () => options.path, changed: () => null, done: take });
  const active = computed(() => (creating.value ? create : update));

  async function save(force = false): Promise<boolean> {
    const isNew = creating.value;
    const body = { ...options.body(), attributes: attributeChanges.value };
    if (!(await active.value.save(body, force))) {
      return false;
    }
    if (isNew && record.value !== null) {
      await router.replace({ name: options.route, params: { id: String(record.value.id) } });
      update.message.value = { type: 'success', text: t('save.saved') };
    }

    return true;
  }

  const attributeErrors = computed(() => Object.fromEntries(active.value.errors.value
    .filter((error) => error.field.startsWith('attributes.'))
    .map((error) => [error.field.slice('attributes.'.length), error.code])));

  onMounted(load);
  watch(options.id, (id) => {
    // after creating, the page already has the record
    if (id === undefined || Number(id) !== record.value?.id) {
      void load();
    }
  });
  useUnsavedChanges(() => dirty.value);

  return {
    record, loadError, ready, creating, dirty, attributes, attributesLoaded, attributeErrors, load, save,
    saving: computed(() => active.value.saving.value),
    message: computed<SaveMessage | null>(() => active.value.message.value),
    conflict: computed(() => active.value.conflict.value),
    fieldErrors: (field: string): string[] => active.value.fieldErrors(field),
    /** The record is gone: leaving the page asks no question */
    discard: (): void => {
      ready.value = false;
    },
  };
}
