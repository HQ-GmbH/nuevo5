<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
// Opened by the action of the article list; the articles are in the address.
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useSdk } from './sdk';
import type { TableEntry } from './types';

const sdk = useSdk();
const { PageHeader, ErrorMessage } = sdk.ui;
const ids = String(useRoute().query.ids ?? '').split(',').map(Number).filter((id) => Number.isInteger(id) && id > 0);
const tables = ref<TableEntry[]>([]);
const tableId = ref<number | null>(null);
const result = ref<{ done: number; missing: number[] } | null>(null);
const busy = ref(false);
const error = ref<unknown>(null);
const choices = computed(() => tables.value.map(({ id, name }) => ({ value: id, label: name })));

async function attempt(work: () => Promise<void>): Promise<void> {
  error.value = null;
  busy.value = true;
  try {
    await work();
  } catch (problem) {
    error.value = problem;
  } finally {
    busy.value = false;
  }
}

const load = (): Promise<void> => attempt(async () => { tables.value = (await sdk.api.get<{ data: TableEntry[] }>(`${sdk.apiBase}/tables`)).data; });
const assign = (): Promise<void> => attempt(async () => { result.value = await sdk.api.post(`${sdk.apiBase}/assign`, { ids, tableId: tableId.value }); });

onMounted(load);
</script>

<template>
  <div>
    <PageHeader :title="sdk.t('assign')" :subtitle="sdk.t('assignText', { count: ids.length })" />
    <ErrorMessage v-if="error" :error="error" @retry="load" />
    <v-form @submit.prevent="assign">
      <v-select v-model="tableId" :items="choices" item-title="label" item-value="value" :label="sdk.t('table')" />
      <v-btn color="primary" type="submit" :disabled="tableId === null || ids.length === 0" :loading="busy">{{ sdk.t('assign') }}</v-btn>
    </v-form>
    <p class="mt-4" role="status">
      <template v-if="result">{{ sdk.t('assigned', { count: result.done }) }}</template>
      <template v-if="result && result.missing.length > 0"><br>{{ sdk.t('missing', { count: result.missing.length }) }}</template>
    </p>
  </div>
</template>
