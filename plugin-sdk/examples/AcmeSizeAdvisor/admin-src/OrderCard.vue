<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
import type { RecordProps } from '@nuevo5/admin-sdk';
import { onMounted, ref } from 'vue';
import { useSdk } from './sdk';

const props = defineProps<RecordProps>();
const sdk = useSdk();
const { ErrorMessage } = sdk.ui;
const positions = ref<Array<{ id: number; number: string; name: string; table: string | null }> | null>(null);
const error = ref<unknown>(null);

async function load(): Promise<void> {
  error.value = null;
  try {
    const { data } = await sdk.api.get<{ data: NonNullable<typeof positions.value> }>(`${sdk.apiBase}/orders/${props.recordId}`);
    positions.value = data.filter(({ table }) => table !== null);
  } catch (problem) {
    error.value = problem;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <ErrorMessage v-if="error" :error="error" @retry="load" />
    <p v-else-if="positions?.length === 0">{{ sdk.t('adviceEmpty') }}</p>
    <ul v-else-if="positions" class="acme-size-advisor-list">
      <li v-for="position in positions" :key="position.id">{{ position.name }}: <strong>{{ position.table }}</strong></li>
    </ul>
  </div>
</template>
