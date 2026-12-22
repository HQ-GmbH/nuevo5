<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One run of the batch processing in the background: progress, pausing, continuing and cancelling, the result per
// order, mails that were not sent and the PDF of all documents. Only shows the run; the server works on it, so the
// dialog or page can be closed at any time.
import { mdiPause, mdiPlay, mdiStop } from '@mdi/js';
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { OrderBatchRun, OrderBatchRunItem } from '../../api/types/orders';
import { POLL_MS, sleep, watchRun } from '../../backgroundRuns';
import BackgroundRunsHint from '../../components/BackgroundRunsHint.vue';
import { apiUrl, type AdminConfig } from '../../config';
import { useSessionStore } from '../../stores/session';
import { mailOpen as canOpenMail, PROBLEM_STATES, problemCount, runItemOutcome, runPercent, runState } from './orderBatchRuns';
import OrderMailDialog from './OrderMailDialog.vue';

const props = defineProps<{ runId: number }>();
const emit = defineEmits<{ changed: [run: OrderBatchRun] }>();
const { t } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const PAGE = 50;

const run = ref<OrderBatchRun | null>(null);
const items = ref<OrderBatchRunItem[]>([]);
const total = ref(0);
const page = ref(1);
const onlyProblems = ref(false);
const failure = ref<string | null>(null);
const notice = ref<string | null>(null);
const busy = ref(false);
const confirmCancel = ref(false);
/** Raised when another run is shown or the panel is left: an older watcher ends itself. */
let watcher = 0;

const state = computed(() => (run.value === null ? null : runState(run.value)));
const pages = computed(() => Math.ceil(total.value / PAGE));
const problems = computed(() => (run.value === null ? 0 : problemCount(run.value)));
const mergedUrls = computed(() => {
  const current = run.value;
  return current === null ? [] : Array.from({ length: current.mergeParts }, (_, index) => apiUrl(config, `/orders/batch/runs/${current.id}/merged?part=${index + 1}`));
});
const facts = computed(() => {
  const operations = run.value?.operations;
  if (!operations) {
    return [];
  }
  const list: string[] = [];
  if (operations.orderStatus) {
    list.push(t('orderBatchRuns.setOrderStatus', { name: operations.orderStatus.name }));
  }
  if (operations.paymentStatus) {
    list.push(t('orderBatchRuns.setPaymentStatus', { name: operations.paymentStatus.name }));
  }
  if (operations.document) {
    list.push(t('orderBatchRuns.createDocument', { name: operations.document.name }));
  }
  if (operations.mail) {
    list.push(t(operations.sendMail ? 'orderBatchRuns.sendMails' : 'orderBatchRuns.prepareMails'));
  }
  return list;
});

function errorText(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.problem.status === 403) {
      return t('order.forbidden');
    }
    if (error.problem.status === 404) {
      return t('orderBatchRuns.gone');
    }
    if (error.problem.code === 'closed') {
      return t('orderBatchRuns.closed');
    }
  }
  return t('error.generic');
}

async function loadItems(): Promise<void> {
  const filter = onlyProblems.value ? `&state=${PROBLEM_STATES.join(',')}` : '';
  const result = await session.api().get<{ data: OrderBatchRunItem[]; meta: { total: number } }>(`/orders/batch/runs/${props.runId}/items?page=${page.value}&limit=${PAGE}${filter}`);
  items.value = result.data;
  total.value = result.meta.total;
}

async function show(next: OrderBatchRun): Promise<void> {
  const changed = run.value === null || run.value.id !== next.id || run.value.processed !== next.processed || run.value.status !== next.status;
  run.value = next;
  emit('changed', next);
  if (changed) {
    await loadItems();
  }
}

async function follow(first: OrderBatchRun): Promise<void> {
  const mine = ++watcher;
  const stopped = (): boolean => mine !== watcher;
  await show(first);
  await watchRun<OrderBatchRun>(
    first,
    (current) => session.api().get<OrderBatchRun>(`/orders/batch/runs/${current.id}`),
    (current) => {
      if (!stopped()) {
        void show(current).catch(() => undefined);
      }
    },
    (current) => current.status !== 'open',
    stopped,
  );
}

async function load(): Promise<void> {
  failure.value = null;
  notice.value = null;
  run.value = null;
  items.value = [];
  page.value = 1;
  onlyProblems.value = false;
  try {
    await follow(await session.api().get<OrderBatchRun>(`/orders/batch/runs/${props.runId}`));
  } catch (error) {
    failure.value = errorText(error);
  }
}
watch(() => props.runId, load, { immediate: true });
watch([page, onlyProblems], ([, filter], [, before]) => {
  if (filter !== before && page.value !== 1) {
    page.value = 1;
    return;
  }
  if (run.value !== null) {
    void loadItems().catch((error: unknown) => (failure.value = errorText(error)));
  }
});
onBeforeUnmount(() => ++watcher);

async function act(action: 'pause' | 'resume' | 'cancel'): Promise<void> {
  confirmCancel.value = false;
  busy.value = true;
  failure.value = null;
  let next: OrderBatchRun | null = null;
  try {
    next = await session.api().post<OrderBatchRun>(`/orders/batch/runs/${props.runId}/${action}`);
  } catch (error) {
    failure.value = errorText(error);
  } finally {
    busy.value = false;
  }
  if (next !== null) {
    // Not awaited above: following lasts as long as the run
    await follow(next).catch((error: unknown) => (failure.value = errorText(error)));
  }
  if (next !== null && action !== 'resume') {
    // The order being worked on is still completed
    const mine = watcher;
    await sleep(2 * POLL_MS);
    if (mine === watcher) {
      await session.api().get<OrderBatchRun>(`/orders/batch/runs/${props.runId}`).then(show).catch(() => undefined);
    }
  }
}

const mailItem = ref<OrderBatchRunItem | null>(null);
const mailDialog = ref(false);
function showMail(item: OrderBatchRunItem): void {
  mailItem.value = item;
  mailDialog.value = true;
}

/** After sending by hand, or when a person found out that an unclear mail had arrived. */
async function markSent(item: OrderBatchRunItem): Promise<void> {
  failure.value = null;
  try {
    await session.api().put(`/orders/batch/runs/${props.runId}/orders/${item.orderId}/mail-state`, { mailState: 'sent' });
    notice.value = t('orderBatchRuns.markedSent', { number: item.number ?? '' });
    const [current] = await Promise.all([session.api().get<OrderBatchRun>(`/orders/batch/runs/${props.runId}`), loadItems()]);
    run.value = current;
    emit('changed', current);
  } catch (error) {
    failure.value = errorText(error);
  }
}

function outcome(item: OrderBatchRunItem): string {
  const result = runItemOutcome(item, run.value?.status === 'cancelled');
  return t(result.key, result.params);
}
</script>

<template>
  <v-alert v-if="failure" type="warning" variant="tonal" density="compact" class="mb-2" role="alert">{{ failure }}</v-alert>
  <v-alert v-if="notice" type="success" variant="tonal" density="compact" class="mb-2" role="status" closable @click:close="notice = null">{{ notice }}</v-alert>
  <v-progress-linear v-if="run === null && failure === null" indeterminate :aria-label="t('orderBatchRuns.loading')" />
  <template v-if="run !== null && state !== null">
    <p class="mb-2">{{ facts.join(' · ') }}</p>
    <v-progress-linear :model-value="runPercent(run)" height="8" rounded class="mb-2" :aria-label="t('orderBatch.progress', { done: run.processed, total: run.total })" />
    <p class="mb-1" role="status">
      <strong>{{ t(`orderBatchRuns.state.${state}`) }}</strong> · {{ t('orderBatch.progress', { done: run.processed, total: run.total }) }}
      <template v-if="problems > 0"> · {{ t('orderBatchRuns.problems', { count: problems }) }}</template>
    </p>
    <p v-if="state === 'running'" class="text-body-2 text-medium-emphasis">{{ t('backgroundRuns.running') }}</p>
    <p v-else-if="state === 'paused'" class="text-body-2 text-medium-emphasis">{{ t('backgroundRuns.paused') }}</p>
    <BackgroundRunsHint :run="run" />

    <div v-if="run.status === 'open'" class="d-flex flex-wrap ga-2 my-3">
      <v-btn v-if="run.background" :prepend-icon="mdiPause" variant="tonal" :disabled="busy" @click="act('pause')">{{ t('orderBatchRuns.pause') }}</v-btn>
      <v-btn v-else :prepend-icon="mdiPlay" variant="tonal" color="primary" :disabled="busy" @click="act('resume')">{{ t('orderBatchRuns.resume') }}</v-btn>
      <v-btn :prepend-icon="mdiStop" variant="text" color="error" :disabled="busy" @click="confirmCancel = true">{{ t('orderBatchRuns.cancel') }}</v-btn>
    </div>

    <v-alert v-if="run.states.unclear > 0" type="warning" variant="tonal" class="my-3" :title="t('orderBatchRuns.unclearTitle')">{{ t('orderBatchRuns.unclearText') }}</v-alert>

    <p v-if="mergedUrls.length > 0 && run.status !== 'open'" class="my-3">
      <template v-for="(url, index) in mergedUrls" :key="url">
        <a :href="url" target="_blank" rel="noopener" class="me-4">{{ mergedUrls.length === 1 ? t('orderBatch.openMerged') : t('orderBatchRuns.openMergedPart', { part: index + 1, total: mergedUrls.length }) }}</a>
      </template>
    </p>

    <v-switch v-model="onlyProblems" :label="t('orderBatchRuns.onlyProblems')" color="primary" density="compact" hide-details />
    <p v-if="items.length === 0" class="text-body-2 my-2">{{ t(onlyProblems ? 'orderBatchRuns.noProblems' : 'orderBatchRuns.noItems') }}</p>
    <v-table v-else density="compact">
      <thead>
        <tr>
          <th scope="col">{{ t('orders.number') }}</th>
          <th scope="col">{{ t('orderBatch.result') }}</th>
          <th scope="col">{{ t('orderBatch.mailColumn') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in items" :key="item.orderId">
          <td><router-link :to="{ name: 'order', params: { id: String(item.orderId) } }">{{ item.number ?? t('orderBatchRuns.unknownOrder') }}</router-link></td>
          <td :class="{ 'text-error': item.state === 'failed' || item.state === 'unclear' }">{{ outcome(item) }}</td>
          <td>
            <span v-if="item.mailState !== 'none'" class="me-2">{{ t(`orderBatchRuns.mailState.${item.mailState}`) }}</span>
            <template v-if="canOpenMail(item)">
              <v-btn size="small" variant="tonal" :aria-label="t('orderBatchRuns.showMailOf', { number: item.number ?? '' })" @click="showMail(item)">{{ t('orderBatch.showMail') }}</v-btn>
              <v-btn v-if="item.mailState === 'unclear'" size="small" variant="text" :aria-label="t('orderBatchRuns.markSentOf', { number: item.number ?? '' })" @click="markSent(item)">{{ t('orderBatchRuns.markSent') }}</v-btn>
            </template>
          </td>
        </tr>
      </tbody>
    </v-table>
    <v-pagination v-if="pages > 1" v-model="page" :length="pages" :total-visible="7" density="compact" class="mt-2" />
  </template>

  <v-dialog v-model="confirmCancel" max-width="520">
    <v-card>
      <v-card-title tag="h2">{{ t('orderBatchRuns.cancelTitle') }}</v-card-title>
      <v-card-text>{{ t('orderBatchRuns.cancelText') }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="confirmCancel = false">{{ t('orderBatchRuns.keepRunning') }}</v-btn>
        <v-btn color="error" @click="act('cancel')">{{ t('orderBatchRuns.cancel') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <OrderMailDialog
    v-if="mailItem"
    :key="mailItem.orderId"
    v-model="mailDialog"
    :order-id="mailItem.orderId"
    :template="mailItem.mailTemplate"
    :attach="mailItem.attachments"
    @sent="markSent(mailItem)"
  />
</template>
