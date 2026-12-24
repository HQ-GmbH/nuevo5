<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
import type { SdkProblem } from '@nuevo5/admin-sdk';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useSdk } from './sdk';
import { MEASURES, type SizeRow, type SizeTable } from './types';

const sdk = useSdk();
const { PageHeader, ErrorMessage } = sdk.ui;
// Without a number it is a new table (page "table-new")
const id = Number(useRoute().params.id ?? 0);
const url = `${sdk.apiBase}/tables`;
// Also the name of the page under the open records of the backend
const title = ref(sdk.t(id > 0 ? 'editTitle' : 'add'));
const name = ref('');
const rows = ref<SizeRow[]>([]);
const saved = ref('');
const ready = ref(id === 0);
const busy = ref(false);
const loadError = ref<unknown>(null);
const saveError = ref<unknown>(null);
const messages = ref<{ name: string[]; rows: string }>({ name: [], rows: '' });

const state = computed(() => JSON.stringify([name.value, rows.value]));
const dirty = computed(() => ready.value && state.value !== saved.value);
sdk.guardUnsaved(dirty);

/** A deleted table does not stay under the open records of the backend */
function closeTab(): void {
  sdk.closeRecord(sdk.pageLink('table', { id: String(id) }));
}

async function load(): Promise<void> {
  loadError.value = null;
  try {
    if (id > 0) {
      const table = await sdk.api.get<SizeTable>(`${url}/${id}`);
      title.value = table.name;
      name.value = table.name;
      rows.value = table.rows;
    }
    saved.value = state.value;
    ready.value = true;
  } catch (problem) {
    loadError.value = problem;
    if ((problem as Partial<SdkProblem>).status === 404) {
      closeTab();
    }
  }
}

/** The server checks everything; its codes become texts at the fields */
function explain(fields: SdkProblem['fields']): void {
  const wrong = fields.find(({ field }) => field === 'name');
  messages.value = {
    name: wrong ? [sdk.t(wrong.code === 'taken' ? 'errors.taken' : 'errors.name')] : [],
    rows: fields.some(({ field }) => field.startsWith('rows')) ? sdk.t('errors.rows') : '',
  };
}

async function run(work: () => Promise<unknown>): Promise<void> {
  busy.value = true;
  saveError.value = null;
  explain([]);
  try {
    await work();
    saved.value = state.value;
    await sdk.router.push(sdk.pageLink('tables'));
  } catch (problem) {
    const { fields = [] } = problem as Partial<SdkProblem>;
    explain(fields);
    saveError.value = fields.length > 0 ? null : problem;
  } finally {
    busy.value = false;
  }
}

function save(): Promise<void> {
  const body = { name: name.value, rows: rows.value };
  return run(() => (id > 0 ? sdk.api.put(`${url}/${id}`, body) : sdk.api.post(url, body)));
}

async function remove(): Promise<void> {
  if (await sdk.confirm({ title: 'deleteTitle', text: 'deleteText', confirmLabel: 'delete', danger: true })) {
    await run(async () => {
      await sdk.api.delete(`${url}/${id}`);
      closeTab();
    });
  }
}

function addRow(): void {
  const last = rows.value.at(-1);
  rows.value.push({ size: '', chest: [last?.chest[1] ?? 80, (last?.chest[1] ?? 80) + 4], waist: [last?.waist[1] ?? 64, (last?.waist[1] ?? 64) + 4], hip: [last?.hip[1] ?? 88, (last?.hip[1] ?? 88) + 4] });
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader :title="title">
      <template v-if="id > 0" #actions>
        <v-btn color="error" variant="text" :disabled="!ready || busy" @click="remove">{{ sdk.t('delete') }}</v-btn>
      </template>
    </PageHeader>
    <ErrorMessage v-if="loadError" :error="loadError" @retry="load" />
    <v-form v-if="ready" @submit.prevent="save">
      <v-text-field v-model="name" :label="sdk.t('name')" maxlength="100" :error-messages="messages.name" class="mb-2" />
      <div v-for="(row, index) in rows" :key="index" class="acme-size-advisor-row" role="group" :aria-label="`${sdk.t('size')} ${row.size}`">
        <v-text-field v-model="row.size" :label="sdk.t('size')" maxlength="20" hide-details />
        <template v-for="measure in MEASURES" :key="measure">
          <v-text-field v-model.number="row[measure][0]" type="number" min="1" max="300" :label="sdk.t('from', { measure: sdk.t(`measures.${measure}`) })" hide-details />
          <v-text-field v-model.number="row[measure][1]" type="number" min="1" max="300" :label="sdk.t('to', { measure: sdk.t(`measures.${measure}`) })" hide-details />
        </template>
        <v-btn variant="text" :aria-label="sdk.t('removeRow', { size: row.size })" @click="rows.splice(index, 1)">×</v-btn>
      </div>
      <v-alert v-if="messages.rows" type="error" class="mb-4">{{ messages.rows }}</v-alert>
      <ErrorMessage v-if="saveError" :error="saveError" />
      <div class="d-flex ga-2">
        <v-btn variant="outlined" @click="addRow">{{ sdk.t('addRow') }}</v-btn>
        <v-btn color="primary" type="submit" :loading="busy">{{ sdk.t('save') }}</v-btn>
      </div>
    </v-form>
  </div>
</template>
