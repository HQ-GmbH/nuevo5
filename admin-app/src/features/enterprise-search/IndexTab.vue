<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// State of the search server and the long-running actions in steps (one request per step, progress shown here):
// rebuild the index (one step per shop and index type, then remove old indices) and synchronise the backlog.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  problemKey,
  runSteps,
  SEARCH_API,
  syncBacklog,
  type BacklogBatch,
  type IndexStep,
  type SearchOptions,
  type SearchStatus,
} from './enterpriseSearch';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ options: SearchOptions }>();
const { t } = useI18n();
const session = useSessionStore();

const status = ref<SearchStatus | null>(null);
const statusError = ref<string | null>(null);
const running = ref(false);
const stopRequested = ref(false);
const progress = ref<{ label: string; done: number; total: number } | null>(null);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);
const confirmSteps = ref<IndexStep[] | null>(null);

const canIndex = computed(() => props.options.privileges.index);
const usable = computed(() => status.value !== null && status.value.elasticsearch.problem === null);

function flag(value: boolean | null): string {
  return value === null ? t('hqSearch.index.unknown') : value ? t('hqSearch.yes') : t('hqSearch.no');
}

async function loadStatus(): Promise<void> {
  statusError.value = null;
  try {
    status.value = await session.api().get<SearchStatus>(`${SEARCH_API}/status`);
  } catch (e) {
    statusError.value = t(`hqSearch.error.${problemKey(e)}`);
  }
}

async function askRebuild(): Promise<void> {
  message.value = null;
  try {
    confirmSteps.value = (await session.api().get<{ steps: IndexStep[] }>(`${SEARCH_API}/index/plan`)).steps;
  } catch (e) {
    message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
  }
}

async function rebuild(): Promise<void> {
  const steps = confirmSteps.value ?? [];
  confirmSteps.value = null;
  running.value = true;
  stopRequested.value = false;
  message.value = null;
  try {
    const done = await runSteps(
      steps,
      (step) => session.api().post(`${SEARCH_API}/index/rebuild`, { shopId: step.shopId, index: step.index }),
      (count, total, step) => {
        progress.value = {
          label: step ? t('hqSearch.index.rebuilding', { shop: step.shop, index: step.index, step: count + 1, count: total }) : t('hqSearch.index.cleaning'),
          done: count,
          total: Math.max(1, total),
        };
      },
      () => stopRequested.value,
    );
    if (done === steps.length) {
      await session.api().post(`${SEARCH_API}/index/cleanup`);
      message.value = { type: 'success', text: t('hqSearch.index.rebuilt', { count: done }) };
    } else {
      message.value = { type: 'warning', text: t('hqSearch.index.stopped', { done, count: steps.length }) };
    }
  } catch (e) {
    message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
  } finally {
    running.value = false;
    progress.value = null;
    await loadStatus();
  }
}

async function sync(): Promise<void> {
  running.value = true;
  stopRequested.value = false;
  message.value = null;
  const total = Math.max(1, status.value?.backlog.pending ?? 1);
  progress.value = { label: t('hqSearch.index.syncing', { processed: 0, pending: total }), done: 0, total };
  try {
    const result = await syncBacklog(
      () => session.api().post<BacklogBatch>(`${SEARCH_API}/backlog/sync`),
      (processed, pending) => {
        progress.value = { label: t('hqSearch.index.syncing', { processed, pending }), done: processed, total: Math.max(1, processed + pending) };
      },
      () => stopRequested.value,
    );
    message.value = result.finished
      ? { type: 'success', text: t('hqSearch.index.synced', { processed: result.processed }) }
      : { type: 'warning', text: t('hqSearch.index.syncIncomplete', { processed: result.processed }) };
  } catch (e) {
    message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
  } finally {
    running.value = false;
    progress.value = null;
    await loadStatus();
  }
}

onMounted(loadStatus);
// Leaving the tab stops after the current step; a step that has started finishes on the server anyway
onBeforeUnmount(() => {
  stopRequested.value = true;
});
</script>

<template>
  <div>
    <v-card class="mb-4">
      <v-card-title class="d-flex align-center flex-wrap ga-2">
        <h2>{{ t('hqSearch.index.status') }}</h2>
        <v-spacer />
        <v-btn variant="text" :disabled="running" @click="loadStatus">{{ t('hqSearch.refresh') }}</v-btn>
      </v-card-title>
      <v-card-text>
        <v-alert v-if="statusError" type="warning" variant="tonal" density="compact">{{ statusError }}</v-alert>
        <v-progress-linear v-else-if="!status" indeterminate />
        <template v-else>
          <v-alert
            :type="status.elasticsearch.problem === null ? 'success' : 'warning'"
            variant="tonal"
            density="compact"
            class="mb-2"
            role="status"
          >
            {{ status.elasticsearch.problem === null ? t('hqSearch.index.ok') : t(`hqSearch.index.problem.${status.elasticsearch.problem}`) }}
          </v-alert>
          <v-table density="compact">
            <tbody>
              <tr><th>{{ t('hqSearch.index.enabled') }}</th><td>{{ flag(status.elasticsearch.enabled) }}</td></tr>
              <tr><th>{{ t('hqSearch.index.reachable') }}</th><td>{{ flag(status.elasticsearch.reachable) }}</td></tr>
              <tr><th>{{ t('hqSearch.index.server') }}</th><td>{{ status.elasticsearch.server ? `${status.elasticsearch.server.name} ${status.elasticsearch.server.version}` : t('hqSearch.index.unknown') }}</td></tr>
              <tr><th>{{ t('hqSearch.index.phonetic') }}</th><td>{{ flag(status.elasticsearch.phoneticPlugin) }}</td></tr>
              <tr>
                <th>{{ t('hqSearch.index.missingIndices') }}</th>
                <td>{{ status.elasticsearch.missingIndices === null ? t('hqSearch.index.unknown') : status.elasticsearch.missingIndices.length === 0 ? t('hqSearch.none') : status.elasticsearch.missingIndices.join(', ') }}</td>
              </tr>
              <tr><th>{{ t('hqSearch.index.backlog') }}</th><td>{{ status.backlog.pending }}</td></tr>
            </tbody>
          </v-table>
        </template>
      </v-card-text>
    </v-card>

    <v-card>
      <v-card-title tag="h2">{{ t('hqSearch.index.actions') }}</v-card-title>
      <v-card-text>
        <v-alert v-if="!canIndex" type="info" variant="tonal" density="compact">{{ t('hqSearch.index.noPrivilege') }}</v-alert>
        <template v-else>
          <div class="d-flex flex-wrap ga-2 mb-2">
            <v-btn color="primary" variant="tonal" :disabled="running || !status || status.elasticsearch.reachable !== true" @click="askRebuild">{{ t('hqSearch.index.rebuild') }}</v-btn>
            <v-btn variant="tonal" :disabled="running || !usable" @click="sync">{{ t('hqSearch.index.sync') }}</v-btn>
            <v-btn v-if="running" variant="text" :disabled="stopRequested" @click="stopRequested = true">{{ t('hqSearch.stop') }}</v-btn>
          </div>
          <div v-if="progress" class="mb-2" role="status">
            <div class="text-body-2 mb-1">{{ progress.label }}</div>
            <v-progress-linear :model-value="(progress.done / progress.total) * 100" color="primary" height="6" rounded />
          </div>
        </template>
        <v-alert v-if="message" :type="message.type" variant="tonal" class="mt-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>
      </v-card-text>
    </v-card>

    <v-dialog :model-value="confirmSteps !== null" max-width="520" @update:model-value="confirmSteps = null">
      <v-card>
        <v-card-title tag="h2">{{ t('hqSearch.index.rebuildTitle') }}</v-card-title>
        <v-card-text>{{ t('hqSearch.index.rebuildText', { count: confirmSteps?.length ?? 0 }) }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="confirmSteps = null">{{ t('hqSearch.cancel') }}</v-btn>
          <v-btn color="primary" @click="rebuild">{{ t('hqSearch.index.rebuild') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>
