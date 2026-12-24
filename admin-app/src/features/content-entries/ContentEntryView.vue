<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One entry of a content type, also a new one (without id). The fields come from the description of the type.
import { mdiDeleteOutline, mdiOpenInNew, mdiPlus } from '@mdi/js';
import { computed, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { ContentEntry, ContentEntryForm } from '../../api/types/content-entries';
import ConfigForm from '../../components/ConfigForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useDelete } from '../../composables/useDelete';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { changedValues, initialValues } from '../../forms';
import { findMenuItem } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { entryErrors, entryFields, entryGroups, tableProblem } from './contentEntries';
import EntryProblem from './EntryProblem.vue';
import { entryRight } from './rights';
import { useEntryTexts } from './useEntryTexts';

const props = defineProps<{ name: string; id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const texts = useEntryTexts();
const NO_RESET = new Set<string>();

const form = shallowRef<ContentEntryForm | null>(null);
const entry = shallowRef<ContentEntry | null>(null);
const values = ref<Record<string, FieldValue>>({});
const problem = shallowRef<ApiError | null>(null);
const loading = ref(false);
/** Deleted or just created: nothing can be lost any more */
const finished = ref(false);

const isNew = computed(() => props.id === undefined);
const path = computed(() => `/content-entries/${encodeURIComponent(props.name)}`);
const mayCreate = computed(() => session.can(entryRight(props.name), 'create'));
const readonly = computed(() => !session.can(entryRight(props.name), isNew.value ? 'create' : 'edit'));
const listRoute = computed(() => ({ name: 'content-entries', params: { name: props.name } }));
const classicTo = computed(() => {
  const id = form.value?.menuId ?? null;
  return id !== null && findMenuItem(session.menu, id) !== null ? { name: 'legacy', params: { id: String(id) } } : null;
});

const fields = computed(() => (form.value ? entryFields(form.value, entry.value, readonly.value, texts.value) : []));
const groups = computed(() => (form.value ? entryGroups(form.value, texts.value) : []));
const changes = computed(() => changedValues(fields.value, values.value));
const dirty = computed(() => Object.keys(changes.value).length > 0);
const ready = computed(() => form.value !== null && (isNew.value || entry.value !== null));
const title = computed(() => {
  if (form.value === null || (!isNew.value && entry.value === null)) {
    return form.value?.label ?? props.name;
  }
  return entry.value ? t('contentEntries.editTitle', { type: form.value.label, name: entry.value.label }) : t('contentEntries.newTitle', { type: form.value.label });
});
/** Required fields of plugins without a value: only the classic backend can save such an entry */
const classicMissing = computed(() => (form.value?.classicFields ?? []).filter((field) => field.required && !entry.value?.classicFilled.includes(field.name)).map((field) => t('contentEntries.classic.name', { name: field.label })));
const translation = computed(() => (form.value ? { type: form.value.recordType, recordId: entry.value?.id ?? 0 } : undefined));

useUnsavedChanges(() => dirty.value && !finished.value && !readonly.value);

function show(answer: ContentEntry | null): void {
  entry.value = answer;
  finished.value = false;
  values.value = initialValues(fields.value);
}

const { saving, conflict, errors, message, save, clear } = useSave<{ values: Record<string, FieldValue> }, ContentEntry>({
  path: () => `${path.value}/${props.id}`,
  changed: () => entry.value?.changed ?? null,
  done: show,
  problemKey: tableProblem,
});
const creator = useSave<{ values: Record<string, FieldValue> }, ContentEntry>({
  method: 'post',
  path: () => path.value,
  changed: () => null,
  done: (answer) => {
    show(answer);
    finished.value = true;
    void router.replace({ name: 'content-entry', params: { name: props.name, id: String(answer.id) } });
  },
  problemKey: tableProblem,
});
const busySaving = computed(() => saving.value || creator.saving.value);
const fieldErrors = computed(() => entryErrors(isNew.value ? creator.errors.value : errors.value));

async function submit(force = false): Promise<void> {
  // also reached with the enter key
  if (readonly.value || (!isNew.value && !dirty.value)) {
    return;
  }
  if (isNew.value) {
    await creator.save({ values: changes.value });
    return;
  }
  creator.clear();
  await save({ values: changes.value }, force);
}

async function load(): Promise<void> {
  const { name, id } = props;
  const current = (): boolean => name === props.name && id === props.id;
  problem.value = null;
  clear();
  creator.clear();
  loading.value = true;
  try {
    const [description, answer] = await Promise.all([
      session.api().get<ContentEntryForm>(`${path.value}/form`),
      id === undefined ? null : session.api().get<ContentEntry>(`${path.value}/${id}`),
    ]);
    if (current()) {
      form.value = description;
      show(answer);
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (current()) {
      form.value = null;
      entry.value = null;
      problem.value = error;
    }
  } finally {
    if (current()) {
      loading.value = false;
    }
  }
}
watch(() => [props.name, props.id] as const, ([name, id], before) => {
  // after creating, the page has the entry already
  if (before !== undefined && before[0] === name && id !== undefined && entry.value?.id === Number(id)) {
    finished.value = false;
    return;
  }
  form.value = null;
  entry.value = null;
  void load();
}, { immediate: true });

const { remove, busy, error: deleteError } = useDelete({
  type: () => form.value?.recordType ?? '',
  path: (id) => `${path.value}/${id}`,
  text: () => t('contentEntries.delete.text'),
  done: () => {
    finished.value = true;
    void router.push(listRoute.value);
  },
});
</script>

<template>
  <PageHeader :title="title" preview>
    <template #actions>
      <v-btn variant="text" :to="listRoute">{{ t('contentEntries.back') }}</v-btn>
      <template v-if="ready && form">
        <TranslationButton v-if="form.translatable && !isNew" :type="form.recordType" :record-id="entry?.id ?? null" />
        <v-btn v-if="!isNew && mayCreate" variant="text" :prepend-icon="mdiPlus" :to="{ name: 'content-entry-new', params: { name } }">{{ t('contentEntries.another') }}</v-btn>
        <v-btn v-if="entry && session.can(entryRight(name), 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove(entry.id, entry.label)">{{ t('contentEntries.delete.action') }}</v-btn>
        <v-btn v-if="!readonly" type="submit" form="content-entry" color="primary" variant="flat" :loading="busySaving" :disabled="loading || (!isNew && !dirty)">{{ t(isNew ? 'contentEntries.createNow' : 'contentEntries.save') }}</v-btn>
      </template>
    </template>
  </PageHeader>

  <EntryProblem v-if="problem" :error="problem" @retry="load" />
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message ?? creator.message.value" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('contentEntries.loading')" />

  <template v-if="ready && form">
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t(isNew ? 'contentEntries.mayNotCreate' : 'contentEntries.readOnly') }}</v-alert>
    <v-alert v-if="!readonly && classicMissing.length > 0" type="warning" variant="tonal" class="mb-4">
      <p>{{ t('contentEntries.classic.missing', { fields: classicMissing.join(', ') }, classicMissing.length) }}</p>
      <v-btn v-if="classicTo" class="mt-2" size="small" variant="tonal" :to="classicTo">{{ t('contentEntries.classic.open') }}</v-btn>
    </v-alert>

    <v-form v-if="!isNew || !readonly" id="content-entry" @submit.prevent="submit()">
      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('contentEntries.section') }}</v-card-title>
        <v-card-text>
          <p v-if="!readonly && fields.some((field) => field.required)" class="text-body-2 text-medium-emphasis mb-3">{{ t('contentEntries.required') }}</p>
          <ConfigForm v-model="values" :fields="fields" :groups="groups" :errors="fieldErrors" :reset="NO_RESET" :resettable="false" :translation="translation" />
        </v-card-text>
      </v-card>
    </v-form>

    <v-card v-if="form.classicFields.length > 0" tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('contentEntries.classic.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-2">{{ t('contentEntries.classic.text') }}</p>
        <ul class="plain-list mb-3">
          <li v-for="field in form.classicFields" :key="field.name">
            {{ field.label }}<template v-if="field.required"> ({{ t('contentEntries.classic.isRequired') }})</template>: {{ t(entry?.classicFilled.includes(field.name) ? 'contentEntries.classic.filled' : 'contentEntries.classic.emptyValue') }}<template v-if="!field.known">. {{ t('contentEntries.classic.unknown') }}</template>
          </li>
        </ul>
        <v-btn v-if="classicTo" size="small" variant="tonal" :to="classicTo">{{ t('contentEntries.classic.open') }}</v-btn>
        <p v-else>{{ t('contentEntries.classic.noMenu') }}</p>
      </v-card-text>
    </v-card>

    <v-card v-if="entry" tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('contentEntries.shop.title') }}</v-card-title>
      <v-card-text>
        <p v-if="!form.showInFrontend">{{ t('contentEntries.shop.off') }}</p>
        <p v-else-if="entry.addresses.length === 0">{{ t('contentEntries.shop.none') }}</p>
        <template v-else>
          <p class="mb-2">{{ t('contentEntries.shop.text') }}</p>
          <ul class="plain-list">
            <li v-for="address in entry.addresses" :key="address.shopId">
              <a :href="address.url" target="_blank" rel="noopener noreferrer">{{ t('contentEntries.shop.open', { shop: address.shop }) }}<v-icon :icon="mdiOpenInNew" size="14" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('contentEntries.shop.newWindow') }}</span></a>
              <template v-if="!address.seo"> ({{ t('contentEntries.shop.technical') }})</template>
            </li>
          </ul>
        </template>
      </v-card-text>
    </v-card>
  </template>
</template>

<style scoped>
.plain-list {
  padding-inline-start: 1.25rem;
}
</style>
