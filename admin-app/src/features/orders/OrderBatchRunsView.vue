<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Runs of the batch processing in the background: the latest runs and the result of the chosen one.
import { mdiDelete } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { OrderBatchRun } from '../../api/types/orders';
import PageHeader from '../../components/PageHeader.vue';
import { useSessionStore } from '../../stores/session';
import { problemCount, runState } from './orderBatchRuns';
import OrderBatchRunPanel from './OrderBatchRunPanel.vue';

const props = defineProps<{ id?: string }>();
const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();

const runs = ref<OrderBatchRun[] | null>(null);
const failure = ref<string | null>(null);
const removing = ref<OrderBatchRun | null>(null);
const deleting = ref(false);
const chosenId = computed(() => (props.id ? Number(props.id) : null));

function errorText(error: unknown): string {
  if (error instanceof ApiError && error.problem.status === 403) {
    return t('order.forbidden');
  }
  if (error instanceof ApiError && error.problem.status === 409) {
    return t('orderBatchRuns.stillOpen');
  }
  return t('error.generic');
}

async function load(): Promise<void> {
  try {
    runs.value = (await session.api().get<{ data: OrderBatchRun[] }>('/orders/batch/runs?limit=50')).data;
    failure.value = null;
  } catch (error) {
    failure.value = errorText(error);
  }
}
onMounted(load);
watch(chosenId, load);

/** The panel loads the chosen run again and again; the list shows the same numbers. */
function update(run: OrderBatchRun): void {
  runs.value = runs.value?.map((item) => (item.id === run.id ? run : item)) ?? null;
}

async function remove(): Promise<void> {
  const run = removing.value;
  if (run === null) {
    return;
  }
  deleting.value = true;
  try {
    await session.api().delete(`/orders/batch/runs/${run.id}`);
    if (chosenId.value === run.id) {
      await router.replace({ name: 'order-batch-runs' });
    }
    await load();
  } catch (error) {
    failure.value = errorText(error);
  } finally {
    deleting.value = false;
    removing.value = null;
  }
}

function formatTime(value: string): string {
  return new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
}
</script>

<template>
  <PageHeader :title="t('orderBatchRuns.heading')" :subtitle="t('orderBatchRuns.intro')" preview>
    <template #actions>
      <v-btn variant="outlined" :to="{ name: 'orders' }">{{ t('orderBatchRuns.toOrders') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="failure" type="warning" variant="tonal" density="compact" class="mb-2" role="alert">{{ failure }}</v-alert>
  <v-progress-linear v-if="runs === null && failure === null" indeterminate :aria-label="t('orderBatchRuns.loading')" />

  <v-card v-if="chosenId !== null" variant="outlined" class="mb-4">
    <v-card-title tag="h2">{{ t('orderBatchRuns.resultHeading') }}</v-card-title>
    <v-card-text><OrderBatchRunPanel :run-id="chosenId" @changed="update" /></v-card-text>
  </v-card>

  <v-card v-if="runs !== null && runs.length === 0" variant="outlined">
    <v-card-text>
      <p class="mb-2">{{ t('orderBatchRuns.empty') }}</p>
      <v-btn color="primary" variant="tonal" :to="{ name: 'orders' }">{{ t('orderBatchRuns.toOrders') }}</v-btn>
    </v-card-text>
  </v-card>
  <v-card v-else-if="runs !== null" variant="outlined">
    <v-card-title tag="h2">{{ t('orderBatchRuns.latest') }}</v-card-title>
    <v-table density="comfortable">
      <thead>
        <tr>
          <th scope="col">{{ t('orderBatchRuns.started') }}</th>
          <th scope="col">{{ t('orderBatchRuns.user') }}</th>
          <th scope="col">{{ t('orderBatchRuns.stateColumn') }}</th>
          <th scope="col">{{ t('orderBatchRuns.orders') }}</th>
          <th scope="col">{{ t('orderBatchRuns.hints') }}</th>
          <th scope="col"><span class="d-sr-only">{{ t('orderBatchRuns.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="run in runs" :key="run.id">
          <td>
            <router-link :to="{ name: 'order-batch-runs', params: { id: String(run.id) } }" :aria-current="run.id === chosenId ? 'true' : undefined">{{ formatTime(run.createdAt) }}</router-link>
          </td>
          <td>{{ run.userName }}</td>
          <td>{{ t(`orderBatchRuns.state.${runState(run)}`) }}</td>
          <td>{{ t('orderBatchRuns.ordersOf', { done: run.processed, total: run.total }) }}</td>
          <td>{{ problemCount(run) }}</td>
          <td class="text-right">
            <v-btn v-if="run.status !== 'open'" :icon="mdiDelete" variant="text" size="small" :aria-label="t('orderBatchRuns.deleteOf', { time: formatTime(run.createdAt) })" @click="removing = run" />
          </td>
        </tr>
      </tbody>
    </v-table>
  </v-card>

  <v-dialog :model-value="removing !== null" max-width="520" @update:model-value="(open: boolean) => { if (!open) removing = null; }">
    <v-card>
      <v-card-title tag="h2">{{ t('orderBatchRuns.deleteTitle') }}</v-card-title>
      <v-card-text>{{ t('orderBatchRuns.deleteText') }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn :disabled="deleting" @click="removing = null">{{ t('customers.cancel') }}</v-btn>
        <v-btn color="error" :loading="deleting" @click="remove">{{ t('customers.delete') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
