<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Customer streams (C3a6, preview): list, customer analysis and indexing of all dynamic streams in steps, sales per
// stream. The classic module stays the default until the dev shops release this one.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { mdiDelete } from '@mdi/js';
import { ApiError } from '../../api/client';
import type { ListPage } from '../../api/types/common';
import type { CustomerStreamAmountChart, CustomerStreamIndexState, CustomerStreamSummary } from '../../api/types/customer-streams';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { formatAmount, formatMonth } from '../customers/customers';
import { formatDateTime } from '../integration-tokens/integrationTokens';
import ShellLayout from '../../layouts/ShellLayout.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t, locale } = useI18n();
const session = useSessionStore();

const columns = computed(() => [
  { key: 'name', title: t('streams.name') },
  { key: 'static', title: t('streams.kind') },
  { key: 'freezeUp', title: t('streams.freezeUp') },
  { key: 'customerCount', title: t('streams.customerCount'), align: 'end' as const },
  { key: 'newsletterCount', title: t('streams.newsletterCount'), align: 'end' as const },
  { key: 'id', title: '', align: 'end' as const },
]);
const classicModule = computed(() => findMenuItemByController(session.menu, 'Customer'));

const list = ref<{ reload: () => Promise<void> } | null>(null);
const state = ref<CustomerStreamIndexState | null>(null);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);
const running = ref(false);
const progress = ref<{ label: string; done: number; total: number } | null>(null);
const toDelete = ref<CustomerStreamSummary | null>(null);
const deleting = ref(false);
const amounts = ref<CustomerStreamAmountChart | null>(null);
const amountsError = ref<string | null>(null);
const showAmounts = ref(false);

function stream(row: Record<string, unknown>): CustomerStreamSummary {
  return row as unknown as CustomerStreamSummary;
}

function problemText(error: unknown): string {
  return error instanceof ApiError && error.problem.status === 403 ? t('streams.forbidden') : t('error.generic');
}

async function loadState(): Promise<void> {
  try {
    state.value = await session.api().get<CustomerStreamIndexState>('/customer-streams/index-state');
  } catch {
    state.value = null;
  }
}

/** All streams, page by page (the indexing needs every dynamic one). */
async function allStreams(): Promise<CustomerStreamSummary[]> {
  const streams: CustomerStreamSummary[] = [];
  for (let page = 1; page < 1000; page++) {
    const result = await session.api().get<ListPage<CustomerStreamSummary>>(`/customer-streams?page=${page}&limit=100&sort=id`);
    streams.push(...result.data);
    if (streams.length >= result.meta.total || result.data.length === 0) {
      break;
    }
  }
  return streams;
}

/**
 * Analyses the customers not analysed today and then indexes every dynamic stream, as the Ext JS backend does on
 * "Kunden analysieren" with automatic indexing.
 */
async function analyse(): Promise<void> {
  running.value = true;
  message.value = null;
  try {
    const before = await session.api().get<CustomerStreamIndexState>('/customer-streams/index-state');
    progress.value = { label: t('streams.analysing'), done: 0, total: Math.max(1, before.notIndexedCount) };
    let lastId = 0;
    for (;;) {
      const step = await session.api().post<{ processed: number; lastId: number; finished: boolean }>('/customer-streams/search-index', { lastId, full: false });
      if (step.finished) {
        break;
      }
      lastId = step.lastId;
      progress.value = { ...progress.value, done: Math.min(progress.value.total, progress.value.done + step.processed) };
    }
    const streams = (await allStreams()).filter((item) => !item.static && !item.frozen);
    for (const [index, item] of streams.entries()) {
      progress.value = { label: t('streams.indexing', { name: item.name, index: index + 1, count: streams.length }), done: 0, total: 1 };
      let offset = 0;
      for (;;) {
        const step = await session.api().post<{ indexed: boolean; total: number; offset: number; finished: boolean }>(`/customer-streams/${item.id}/index`, { offset });
        progress.value = { ...progress.value, done: Math.min(step.offset, step.total), total: Math.max(1, step.total) };
        if (step.finished) {
          break;
        }
        offset = step.offset;
      }
    }
    message.value = { type: 'success', text: t('streams.analysed', { count: streams.length }) };
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    running.value = false;
    progress.value = null;
    await Promise.all([loadState(), list.value?.reload()]);
  }
}

async function remove(): Promise<void> {
  if (!toDelete.value) {
    return;
  }
  deleting.value = true;
  try {
    await session.api().delete(`/customer-streams/${toDelete.value.id}`);
    message.value = { type: 'success', text: t('streams.deleted', { name: toDelete.value.name }) };
    await list.value?.reload();
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    deleting.value = false;
    toDelete.value = null;
  }
}

async function toggleAmounts(): Promise<void> {
  showAmounts.value = !showAmounts.value;
  if (showAmounts.value && amounts.value === null) {
    try {
      amounts.value = await session.api().get<CustomerStreamAmountChart>('/customer-streams/chart/amount-per-stream');
    } catch (error) {
      amountsError.value = error instanceof ApiError && error.problem.status === 403 ? t('streams.chartForbidden') : t('error.generic');
    }
  }
}

onMounted(loadState);
</script>

<template>
  <ShellLayout>
    <PageHeader
      :title="t('streams.heading')"
      :subtitle="t('streams.intro')"
      preview
      :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
      :classic-label="t('streams.classic')"
    >
      <template #actions>
        <v-btn color="primary" variant="flat" :to="{ name: 'customer-stream-new' }">{{ t('streams.create') }}</v-btn>
      </template>
    </PageHeader>

    <div class="d-flex flex-wrap align-center ga-2 mb-2">
      <v-btn variant="tonal" :loading="running" @click="analyse">{{ t('streams.analyse') }}</v-btn>
      <span v-if="state" class="text-body-2 text-medium-emphasis">
        {{ t('streams.lastAnalysis', { time: state.lastIndexTime ? formatDateTime(state.lastIndexTime, locale) : '–' }) }}
        <template v-if="state.notIndexedCount > 0"> · {{ t('streams.notAnalysed', state.notIndexedCount) }}</template>
      </span>
      <v-spacer />
      <v-btn variant="text" :aria-expanded="showAmounts" aria-controls="stream-amounts" @click="toggleAmounts">{{ t('streams.amountPerStream') }}</v-btn>
    </div>
    <div v-if="progress" class="mb-2" role="status">
      <div class="text-body-2 mb-1">{{ progress.label }}</div>
      <v-progress-linear :model-value="(progress.done / progress.total) * 100" color="primary" height="6" rounded />
    </div>
    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>

    <v-card v-if="showAmounts" id="stream-amounts" :title="t('streams.amountPerStream')" class="mb-4">
      <v-card-text>
        <v-alert v-if="amountsError" type="info" variant="tonal" density="compact">{{ amountsError }}</v-alert>
        <v-progress-linear v-else-if="!amounts" indeterminate />
        <div v-else class="amount-table">
          <v-table density="compact">
            <thead>
              <tr>
                <th>{{ t('orders.month') }}</th>
                <th v-for="item in amounts.streams" :key="item.id" class="text-end">{{ item.name }}</th>
                <th class="text-end">{{ t('streams.unassigned') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="month in amounts.months" :key="month.month">
                <td>{{ formatMonth(month.month, locale, 'long') }}</td>
                <td v-for="item in amounts.streams" :key="item.id" class="text-end">{{ formatAmount(month.streams[String(item.id)] ?? 0, locale) }}</td>
                <td class="text-end">{{ formatAmount(month.unassigned, locale) }}</td>
              </tr>
            </tbody>
          </v-table>
          <p class="text-caption mt-2">{{ t('streams.amountNote') }}</p>
        </div>
      </v-card-text>
    </v-card>

    <ResourceList ref="list" resource="/customer-streams" item-key="id" :columns="columns">
      <template #item.name="{ item }">
        <router-link :to="{ name: 'customer-stream', params: { id: String(stream(item).id) } }">{{ stream(item).name }}</router-link>
        <div v-if="stream(item).description" class="text-caption text-medium-emphasis description">{{ stream(item).description }}</div>
      </template>
      <template #item.static="{ item }">
        <v-chip size="small" variant="tonal" :color="stream(item).frozen ? 'info' : undefined">
          {{ stream(item).frozen ? t('streams.frozen') : stream(item).static ? t('streams.static') : t('streams.dynamic') }}
        </v-chip>
      </template>
      <template #item.freezeUp="{ item }">{{ stream(item).freezeUp ? formatDateTime(stream(item).freezeUp, locale) : '' }}</template>
      <template #item.id="{ item }">
        <v-btn :icon="mdiDelete" variant="text" size="small" :aria-label="t('streams.delete', { name: stream(item).name })" @click="toDelete = stream(item)" />
      </template>
    </ResourceList>

    <v-dialog :model-value="toDelete !== null" max-width="480" @update:model-value="toDelete = null">
      <v-card :title="t('streams.deleteTitle')">
        <v-card-text>{{ t('streams.deleteText', { name: toDelete?.name ?? '' }) }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="deleting" @click="toDelete = null">{{ t('customers.cancel') }}</v-btn>
          <v-btn color="error" :loading="deleting" @click="remove">{{ t('customers.delete') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </ShellLayout>
</template>

<style scoped>
.description {
  max-width: 40ch;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.amount-table {
  overflow-x: auto;
}
</style>
