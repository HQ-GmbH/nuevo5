<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Batch processing (C3b7): the batch window of the Ext JS order module for the selected orders. Status, document
// and mail per order, one request per order with progress and a stop button; prepared mails are sent at once or
// shown one by one; at the end one PDF of the documents of all orders. Accounting documents are kept as created.
// Larger numbers run in the background (suggested from BACKGROUND_FROM orders on): the server goes on after closing.
import { computed, inject, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { OrderBatchResult, OrderBatchRun, OrderDocumentOptions } from '../../api/types/orders';
import { apiUrl, type AdminConfig } from '../../config';
import { batchBody, batchChunks, batchHasWork, batchOutcome, emptyBatchForm, mailBody, type BatchMailState } from './orders';
import { useSessionStore } from '../../stores/session';
import { BACKGROUND_FROM, batchRunBody, MAX_RUN_ORDERS } from './orderBatchRuns';
import OrderBatchRunPanel from './OrderBatchRunPanel.vue';
import OrderMailDialog from './OrderMailDialog.vue';

const props = defineProps<{
  orderIds: number[];
  orderStates: Array<{ id: number; name: string }>;
  paymentStates: Array<{ id: number; name: string }>;
}>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ finished: [] }>();
const { t } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const types = ref<OrderDocumentOptions['types']>([]);
onMounted(async () => {
  try {
    types.value = (await session.api().get<OrderDocumentOptions>('/orders/document-options')).types;
  } catch {
    // without the choices only status and mail can be used
  }
});

const form = ref(emptyBatchForm());
const chosenType = computed(() => types.value.find((type) => type.id === form.value.documentTypeId) ?? null);
watch(chosenType, (type) => {
  if (type === null || type.accounting) {
    form.value.overwrite = false;
  }
});

type Row = { result: OrderBatchResult; mailState: BatchMailState };
const rows = ref<Row[]>([]);
const running = ref(false);
const stopping = ref(false);
const done = ref(0);
const failure = ref<string | null>(null);
const progress = computed(() => (props.orderIds.length === 0 ? 0 : Math.round((done.value / props.orderIds.length) * 100)));
const finished = computed(() => !running.value && rows.value.length > 0);
const mergedUrl = computed(() => {
  const ids = rows.value.filter((row) => row.result.ok).map((row) => row.result.id);
  if (!form.value.merge || form.value.documentTypeId === null || ids.length === 0) {
    return '';
  }
  return apiUrl(config, `/orders/documents/merged?orderIds=${ids.join(',')}&typeId=${form.value.documentTypeId}`);
});

/** Run in the background, shown instead of the form. */
const background = ref(false);
const starting = ref(false);
const runId = ref<number | null>(null);

watch(open, (value) => {
  if (value && !running.value) {
    background.value = props.orderIds.length >= BACKGROUND_FROM;
    runId.value = null;
    rows.value = [];
    done.value = 0;
    failure.value = null;
  }
});

async function sendMail(row: Row): Promise<void> {
  if (row.result.mail === null) {
    return;
  }
  try {
    await session.api().post(`/orders/${row.result.id}/mail`, mailBody(row.result.mail, row.result.attachments));
    row.mailState = 'sent';
  } catch {
    row.mailState = 'failed';
  }
}

async function start(): Promise<void> {
  if (!background.value) {
    await run();
    return;
  }
  starting.value = true;
  failure.value = null;
  try {
    runId.value = (await session.api().post<OrderBatchRun>('/orders/batch/runs', batchRunBody(form.value, props.orderIds))).id;
    emit('finished');
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 403) {
      failure.value = t('order.forbidden');
    } else if (error instanceof ApiError && error.problem.code === 'orders_in_run') {
      failure.value = t('orderBatchRuns.ordersInRun');
    } else {
      failure.value = t('orderBatchRuns.startFailed');
    }
  } finally {
    starting.value = false;
  }
}

async function run(): Promise<void> {
  running.value = true;
  stopping.value = false;
  failure.value = null;
  rows.value = [];
  done.value = 0;
  try {
    for (const chunk of batchChunks(props.orderIds)) {
      if (stopping.value) {
        break;
      }
      const answer = await session.api().post<{ items: OrderBatchResult[] }>('/orders/batch', batchBody(form.value, chunk));
      for (const result of answer.items) {
        rows.value.push({ result, mailState: result.mail !== null ? 'draft' : (result.mailError ? 'failed' : 'none') });
        // the reactive row, so the table shows the state of the mail
        const row = rows.value[rows.value.length - 1];
        if (row && form.value.autoSend && row.mailState === 'draft') {
          await sendMail(row);
        }
      }
      done.value += chunk.length;
    }
  } catch (error) {
    failure.value = error instanceof ApiError && error.problem.status === 403 ? t('order.forbidden') : t('orderBatch.failed');
  } finally {
    running.value = false;
    emit('finished');
  }
}

// mails that were prepared but not sent: one at a time in the mail window
const mailOpen = ref(false);
const mailRow = ref<Row | null>(null);
function showMail(row: Row): void {
  mailRow.value = row;
  mailOpen.value = true;
}
function mailSent(): void {
  if (mailRow.value) {
    mailRow.value.mailState = 'sent';
  }
}

function outcome(row: Row): string {
  const result = batchOutcome(row.result);
  return t(result.key, result.params);
}
</script>

<template>
  <v-dialog v-model="open" max-width="760" :persistent="running">
    <v-card>
      <v-card-title tag="h2">{{ t('orderBatch.title', { count: orderIds.length }) }}</v-card-title>
      <v-card-text>
        <OrderBatchRunPanel v-if="runId !== null" :run-id="runId" />
        <template v-else-if="!running && rows.length === 0">
          <v-alert v-if="failure" type="warning" variant="tonal" density="compact" class="mb-4" role="alert">{{ failure }}</v-alert>
          <p class="mb-4">{{ t('orderBatch.intro') }}</p>
          <div class="form-grid">
            <v-select v-model="form.orderStatusId" :items="orderStates" item-title="name" item-value="id" :label="t('orders.orderStatus')" clearable hide-details />
            <v-select v-model="form.paymentStatusId" :items="paymentStates" item-title="name" item-value="id" :label="t('orders.paymentStatus')" clearable hide-details />
            <v-select v-model="form.documentTypeId" :items="types" item-title="name" item-value="id" :label="t('orderBatch.document')" clearable hide-details />
            <v-checkbox v-model="form.overwrite" :label="t('orderBatch.overwrite')" :disabled="chosenType === null || chosenType.accounting" hide-details density="compact" />
          </div>
          <p v-if="chosenType?.accounting" class="text-caption text-medium-emphasis mt-1">{{ t('orderBatch.accountingHint') }}</p>
          <v-checkbox v-model="form.mail" :label="t('orderBatch.mail')" hide-details density="compact" class="mt-2" />
          <div v-if="form.mail" class="ms-8">
            <v-checkbox v-model="form.autoSend" :label="t('orderBatch.autoSend')" hide-details density="compact" />
            <v-checkbox v-model="form.attachDocument" :label="t('orderBatch.attachDocument')" :disabled="form.documentTypeId === null" hide-details density="compact" />
          </div>
          <v-checkbox v-if="!background" v-model="form.merge" :label="t('orderBatch.merge')" :disabled="form.documentTypeId === null" hide-details density="compact" />
          <v-switch v-model="background" :label="t('orderBatchRuns.background')" :hint="t(background ? 'orderBatchRuns.backgroundHint' : 'orderBatchRuns.foregroundHint')" persistent-hint color="primary" density="compact" class="mt-2" />
          <v-alert v-if="form.mail && form.autoSend" type="info" variant="tonal" density="compact" class="mt-4">{{ t('orderBatchRuns.sendWarning', { count: orderIds.length }) }}</v-alert>
          <v-alert v-if="background && orderIds.length > MAX_RUN_ORDERS" type="warning" variant="tonal" density="compact" class="mt-4">{{ t('orderBatchRuns.tooMany', { max: MAX_RUN_ORDERS }) }}</v-alert>
        </template>

        <template v-else>
          <v-progress-linear :model-value="progress" height="8" rounded class="mb-2" :aria-label="t('orderBatch.progress', { done, total: orderIds.length })" />
          <p class="mb-2" role="status">{{ t('orderBatch.progress', { done, total: orderIds.length }) }}</p>
          <v-alert v-if="failure" type="warning" variant="tonal" class="mb-2" role="alert">{{ failure }}</v-alert>
          <v-table density="compact">
            <thead>
              <tr>
                <th>{{ t('orders.number') }}</th>
                <th>{{ t('orderBatch.result') }}</th>
                <th>{{ t('orderBatch.mailColumn') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row.result.id">
                <td>{{ row.result.number ?? row.result.id }}</td>
                <td :class="{ 'text-error': !row.result.ok }">{{ outcome(row) }}</td>
                <td>
                  <v-btn v-if="row.mailState === 'draft'" size="small" variant="tonal" @click="showMail(row)">{{ t('orderBatch.showMail') }}</v-btn>
                  <span v-else-if="row.mailState !== 'none'">{{ t(`orderBatch.mailState.${row.mailState}`) }}</span>
                </td>
              </tr>
            </tbody>
          </v-table>
          <p v-if="finished && mergedUrl" class="mt-4">
            <a :href="mergedUrl" target="_blank" rel="noopener">{{ t('orderBatch.openMerged') }}</a>
          </p>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <template v-if="running">
          <v-btn :disabled="stopping" @click="stopping = true">{{ t('orderBatch.stop') }}</v-btn>
        </template>
        <template v-else-if="runId !== null">
          <v-btn :to="{ name: 'order-batch-runs', params: { id: String(runId) } }">{{ t('orderBatchRuns.openPage') }}</v-btn>
          <v-btn color="primary" @click="open = false">{{ t('orderBatch.close') }}</v-btn>
        </template>
        <template v-else-if="rows.length === 0">
          <v-btn :disabled="starting" @click="open = false">{{ t('customers.cancel') }}</v-btn>
          <v-btn color="primary" :loading="starting" :disabled="!batchHasWork(form) || orderIds.length === 0 || (background && orderIds.length > MAX_RUN_ORDERS)" @click="start">{{ t('orderBatch.start') }}</v-btn>
        </template>
        <v-btn v-else color="primary" @click="open = false">{{ t('orderBatch.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <OrderMailDialog
    v-if="mailRow && mailRow.result.mail"
    v-model="mailOpen"
    :order-id="mailRow.result.id"
    :draft="mailRow.result.mail"
    :attach="mailRow.result.attachments"
    @sent="mailSent"
  />
</template>

<style scoped>
.form-grid {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
}
</style>
