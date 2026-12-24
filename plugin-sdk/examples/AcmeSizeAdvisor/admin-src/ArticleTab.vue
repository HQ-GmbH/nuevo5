<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
import type { RecordProps } from '@nuevo5/admin-sdk';
import { computed, onMounted, ref, watch } from 'vue';
import { useSdk } from './sdk';
import { assignmentCleared } from './tabState';
import type { ArticleTable } from './types';

const props = defineProps<RecordProps>();
const emit = defineEmits<{ saved: []; dirty: [value: boolean] }>();
const sdk = useSdk();
const { ErrorMessage } = sdk.ui;
const data = ref<ArticleTable | null>(null);
const tableId = ref<number | null>(null);
const busy = ref(false);
const done = ref(false);
const error = ref<unknown>(null);
const locked = computed(() => props.readonly || !sdk.can('acme_size_advisor', 'update'));

// not onActivated: coming back to the tab would overwrite what was chosen
async function load(): Promise<void> {
  error.value = null;
  try {
    data.value = await sdk.api.get<ArticleTable>(`${sdk.apiBase}/articles/${props.recordId}`);
    tableId.value = data.value.tableId;
  } catch (problem) {
    error.value = problem;
  }
}

function changed(): void {
  done.value = false;
  emit('dirty', tableId.value !== data.value?.tableId);
}

async function save(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await sdk.api.post(`${sdk.apiBase}/assign`, { ids: [props.recordId], tableId: tableId.value });
    if (data.value) {
      data.value.tableId = tableId.value;
    }
    done.value = true;
    emit('dirty', false);
    emit('saved');
  } catch (problem) {
    error.value = problem;
  } finally {
    busy.value = false;
  }
}

onMounted(load);
watch(assignmentCleared, async () => {
  await load();
  changed();
});
</script>

<template>
  <div>
    <ErrorMessage v-if="error" :error="error" @retry="load" />
    <v-form v-if="data" @submit.prevent="save">
      <v-select v-model="tableId" :items="[{ value: null, label: sdk.t('noTable') }, ...data.tables]" item-title="label" item-value="value" :label="sdk.t('table')" :disabled="locked" @update:model-value="changed" />
      <v-btn v-if="!locked" color="primary" type="submit" :loading="busy">{{ sdk.t('save') }}</v-btn>
      <span role="status" class="ms-4">{{ done ? sdk.t('saved') : '' }}</span>
    </v-form>
  </div>
</template>
