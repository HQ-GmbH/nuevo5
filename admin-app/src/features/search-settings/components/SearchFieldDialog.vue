<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Creating and changing a search field. Only columns that exist can be chosen.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { VNumberInput } from 'vuetify/components';
import type { SearchFieldDetail, SearchTable } from '../../../api/types/search-settings';
import SaveMessages from '../../../components/SaveMessages.vue';
import { useSave } from '../../../composables/useSave';
import { useSessionStore } from '../../../stores/session';
import { ownErrorKey } from '../searchSettings';

/** 0: a new field, null: closed */
const props = defineProps<{ fieldId: number | null }>();
const emit = defineEmits<{ close: []; saved: [field: SearchFieldDetail] }>();
const { t, te } = useI18n();
const session = useSessionStore();
const titleId = useId();

const NEW = { name: '', relevance: 20 as number | null, tableId: null as number | null, field: null as string | null, doNotSplit: false };
const tables = ref<SearchTable[]>([]);
const field = ref<SearchFieldDetail | null>(null);
const edit = ref({ ...NEW });
const loading = ref(false);
const failed = ref(false);

const path = (): string => (props.fieldId ? `/search-fields/${props.fieldId}` : '/search-fields');
const options = { path, changed: () => field.value?.changed ?? null, done: (answer: SearchFieldDetail) => emit('saved', answer) };
const creator = useSave<Record<string, unknown>, SearchFieldDetail>({ ...options, method: 'post' });
const updater = useSave<Record<string, unknown>, SearchFieldDetail>(options);
const saver = computed(() => (props.fieldId ? updater : creator));

const tableItems = computed(() => tables.value.map((table) => {
  const key = `searchSettings.tables.${table.table}`;

  return { value: table.id, title: te(key) ? `${t(key)} (${table.table})` : table.table };
}));
const table = computed(() => tables.value.find((entry) => entry.id === edit.value.tableId));
const columnItems = computed(() => {
  // Columns with text first: only there the search finds words
  const columns = [...(table.value?.columns ?? [])].sort((a, b) => Number(b.text) - Number(a.text));
  const items = columns.map((column) => ({ value: column.name, title: column.label ? `${column.label} (${column.name})` : column.name }));
  const current = edit.value.field;

  return current !== null && edit.value.tableId === field.value?.tableId && !items.some((item) => item.value === current) ? [...items, { value: current, title: current }] : items;
});
const noText = computed(() => table.value?.columns.find((column) => column.name === edit.value.field)?.text === false);

function errors(name: string): string[] {
  const code = saver.value.errors.value.find((error) => error.field === name)?.code ?? '';
  if (name === 'field' && code === 'taken') {
    return [t('searchSettings.fieldTaken')];
  }
  const own = ownErrorKey(code);

  return own ? [t(own)] : saver.value.fieldErrors(name);
}

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  creator.clear();
  updater.clear();
  field.value = null;
  edit.value = { ...NEW };
  if (props.fieldId === null) {
    return;
  }
  loading.value = true;
  failed.value = false;
  try {
    const [choices, data] = await Promise.all([
      session.api().get<{ tables: SearchTable[] }>('/search-fields/form-options'),
      props.fieldId > 0 ? session.api().get<SearchFieldDetail>(`/search-fields/${props.fieldId}`) : null,
    ]);
    if (current !== request) {
      return;
    }
    tables.value = choices.tables;
    if (data) {
      field.value = data;
      edit.value = { name: data.name, relevance: data.relevance, tableId: data.tableId, field: data.field, doNotSplit: data.doNotSplit };
    }
  } catch {
    failed.value = current === request;
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}
watch(() => props.fieldId, load, { immediate: true });

function chooseTable(id: number | null): void {
  edit.value.tableId = id;
  edit.value.field = null;
}
</script>

<template>
  <v-dialog :model-value="fieldId !== null" max-width="640" scrollable persistent :aria-labelledby="titleId" @update:model-value="(open: boolean) => { if (!open) emit('close'); }" @keydown.esc="emit('close')">
    <v-card>
      <v-card-title :id="titleId" tag="h2">{{ t(fieldId ? 'searchSettings.editField' : 'searchSettings.addField') }}</v-card-title>
      <v-card-text>
        <v-progress-linear v-if="loading" indeterminate class="mb-2" />
        <v-alert v-if="failed" type="warning" variant="tonal" role="alert">
          {{ t('searchSettings.loadFailed') }}
          <v-btn size="small" variant="text" @click="load">{{ t('searchSettings.retry') }}</v-btn>
        </v-alert>
        <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="load" @force="saver.save(edit, true)" />
        <v-form v-if="!loading && !failed" id="search-field" @submit.prevent="saver.save(edit)">
          <v-text-field v-model="edit.name" :label="t('searchSettings.fieldName')" :hint="t('searchSettings.fieldNameHint')" persistent-hint maxlength="255" :error-messages="errors('name')" class="mb-3" />
          <v-select :model-value="edit.tableId" :items="tableItems" :label="t('searchSettings.table')" :hint="t('searchSettings.tableHint')" persistent-hint :error-messages="errors('tableId')" class="mb-3" @update:model-value="chooseTable" />
          <v-autocomplete v-model="edit.field" :items="columnItems" :label="t('searchSettings.column')" :hint="t(noText ? 'searchSettings.columnNoText' : 'searchSettings.columnHint')" persistent-hint :disabled="edit.tableId === null" :error-messages="errors('field')" class="mb-3" />
          <v-number-input v-model="edit.relevance" :label="t('searchSettings.relevance')" :hint="t('searchSettings.relevanceHint')" persistent-hint :min="0" :max="100000" :error-messages="errors('relevance')" class="mb-3" />
          <v-switch v-model="edit.doNotSplit" :label="t('searchSettings.whole')" :hint="t('searchSettings.wholeHint')" persistent-hint color="primary" :error-messages="errors('doNotSplit')" />
        </v-form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('close')">{{ t('searchSettings.cancel') }}</v-btn>
        <v-btn type="submit" form="search-field" color="primary" variant="flat" :loading="saver.saving.value" :disabled="loading || failed">{{ t('searchSettings.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
