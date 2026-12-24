<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Button and dialog to export a list as CSV or XLSX (docs/backend/list-exports.md). Large exports go on in the
// background when the dialog is closed; it shows them again until they are deleted after a day. ResourceList shows it with
// "exportable" and loads its texts (sharedComponent.ts); elsewhere the module lists i18n/listExport.ts and backgroundRuns.ts.
import { mdiDelete, mdiDownload } from '@mdi/js';
import { computed, inject, onBeforeUnmount, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import { watchRun } from '../backgroundRuns';
import { apiUrl, type AdminConfig } from '../config';
import { exportInput, exportPercent, leftOutColumns, type ListExport, type ListExportFormat, type ListExportInput, type ListExportSource, withoutUnknownColumns, withRun } from '../listExport';
import { useSessionStore } from '../stores/session';
import BackgroundRunsHint from './BackgroundRunsHint.vue';

const props = defineProps<{
  /** Path of the list, as in ResourceList, e.g. "/customers" */
  resource: string;
  /** Columns shown, as in ResourceList; "exportColumns" where the rows have other fields than the column name */
  columns: readonly ListExportSource[];
  /** Current filters, search and sort of the list as query parameters */
  query: () => URLSearchParams | string;
}>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const id = useId();
const open = ref(false);
const format = ref<ListExportFormat>('xlsx');
const runs = ref<ListExport[]>([]);
const currentId = ref<number | null>(null);
const working = ref(false);
const error = ref<string | null>(null);
/** Titles of shown columns that are not in the file */
const leftOut = ref<string[]>([]);
const deleted = new Set<number>();

const current = computed(() => runs.value.find((run) => run.id === currentId.value) ?? null);
const earlier = computed(() => runs.value.filter((run) => run.id !== currentId.value));

// Each opening of the dialog has its own number, so that a poll of an earlier one ends
let opening = 0;

function time(run: ListExport): string {
  return new Intl.DateTimeFormat(locale.value, { dateStyle: 'short', timeStyle: 'short' }).format(new Date(run.createdAt));
}
const number = (value: number): string => new Intl.NumberFormat(locale.value).format(value);
const url = (run: ListExport): string => apiUrl(config, `/list-exports/${run.id}/download`);

function problemText(failure: unknown): string {
  const code = failure instanceof ApiError ? (failure.status === 403 ? 'forbidden' : failure.problem.code) : undefined;
  return code !== undefined && te(`listExport.errors.${code}`) ? t(`listExport.errors.${code}`) : t('listExport.errors.failed');
}

function put(run: ListExport): void {
  runs.value = withRun(runs.value, run, deleted);
}

async function follow(run: ListExport): Promise<void> {
  const own = opening;
  currentId.value = run.id;
  const stopped = (): boolean => own !== opening || currentId.value !== run.id;
  try {
    await watchRun(run, (item) => session.api().get<ListExport>(`/list-exports/${item.id}`), put, (item) => item.status === 'done', stopped);
  } catch (failure) {
    // Deleted or closed while the answer was on its way: nothing to report
    if (!stopped()) {
      throw failure;
    }
  }
}

async function show(): Promise<void> {
  open.value = true;
  error.value = null;
  leftOut.value = [];
  currentId.value = null;
  const own = ++opening;
  try {
    const list = await session.api().get<{ items: ListExport[] }>(`/list-exports?${new URLSearchParams({ list: props.resource })}`);
    if (own !== opening) {
      return;
    }
    runs.value = list.items;
    const running = list.items.find((run) => run.status === 'open');
    if (running) {
      await follow(running);
    }
  } catch (failure) {
    if (own === opening) {
      error.value = problemText(failure);
    }
  }
}

function close(): void {
  open.value = false;
  opening += 1;
}
onBeforeUnmount(close);

async function create(input: ListExportInput): Promise<ListExport> {
  try {
    return await session.api().post<ListExport>('/list-exports', input);
  } catch (failure) {
    // The page may show columns it calculates itself; the export has the others
    const reduced = failure instanceof ApiError && failure.status === 422 ? withoutUnknownColumns(input, failure.problem.errors ?? []) : null;
    if (reduced === null) {
      throw failure;
    }
    const result = await session.api().post<ListExport>('/list-exports', reduced);
    leftOut.value = leftOutColumns(input, reduced);
    return result;
  }
}

async function run(work: () => Promise<ListExport>): Promise<void> {
  const own = opening;
  working.value = true;
  error.value = null;
  let result: ListExport | null = null;
  try {
    result = await work();
    put(result);
  } catch (failure) {
    error.value = problemText(failure);
  } finally {
    working.value = false;
  }
  if (result !== null && own === opening) {
    await follow(result).catch((failure: unknown) => {
      error.value = problemText(failure);
    });
  }
}
const start = (): Promise<void> => run(() => {
  leftOut.value = [];
  return create(exportInput(props.resource, props.query(), props.columns, format.value, locale.value));
});
const retry = (item: ListExport): Promise<void> => run(() => session.api().post<ListExport>(`/list-exports/${item.id}/step`, { background: true }));

async function remove(item: ListExport): Promise<void> {
  error.value = null;
  try {
    await session.api().delete(`/list-exports/${item.id}`);
  } catch (failure) {
    if (!(failure instanceof ApiError && failure.status === 404)) {
      error.value = problemText(failure);
      return;
    }
  }
  deleted.add(item.id);
  if (currentId.value === item.id) {
    currentId.value = null;
    leftOut.value = [];
  }
  runs.value = runs.value.filter((entry) => entry.id !== item.id);
}
</script>

<template>
  <v-btn variant="text" :prepend-icon="mdiDownload" aria-haspopup="dialog" @click="show">{{ t('listExport.open') }}</v-btn>
  <v-dialog :model-value="open" max-width="560" :aria-labelledby="`${id}-title`" @update:model-value="close">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2">{{ t('listExport.title') }}</v-card-title>
      <v-card-text>
        <p class="text-body-2 mb-3">{{ t('listExport.intro') }}</p>
        <v-radio-group v-model="format" :label="t('listExport.format')" inline density="compact" hide-details>
          <v-radio :label="t('listExport.xlsx')" value="xlsx" />
          <v-radio :label="t('listExport.csv')" value="csv" />
        </v-radio-group>
        <v-alert v-if="error" type="warning" variant="tonal" density="compact" class="mt-3" role="alert">{{ error }}</v-alert>

        <v-alert v-if="leftOut.length > 0" type="info" variant="tonal" density="compact" class="mt-3" role="status">{{ t('listExport.leftOut', { columns: leftOut.join(', ') }) }}</v-alert>

        <div v-if="current" class="mt-4">
          <template v-if="current.status === 'open'">
            <v-progress-linear :model-value="exportPercent(current)" color="primary" height="8" rounded :aria-label="t('listExport.title')" />
            <p class="text-body-2 mt-1">{{ t('listExport.progress', { done: number(current.done), total: number(current.total) }) }}</p>
            <p v-if="current.background" class="text-body-2">{{ t('backgroundRuns.running') }}</p>
            <BackgroundRunsHint :run="current" />
          </template>
          <p v-else class="text-body-2">{{ t('listExport.ready', { count: number(current.total) }) }}</p>
          <p v-if="current.personalData" class="text-body-2">{{ t('listExport.personalData') }}</p>
          <div class="d-flex flex-wrap ga-2 mt-2">
            <v-btn v-if="current.fileReady" :href="url(current)" color="primary" variant="flat" :prepend-icon="mdiDownload">{{ t('listExport.download') }}</v-btn>
            <v-btn v-if="current.status === 'open' && !current.background" variant="tonal" :loading="working" @click="retry(current)">{{ t('listExport.retry') }}</v-btn>
            <v-btn variant="text" @click="remove(current)">{{ t('listExport.delete') }}</v-btn>
          </div>
        </div>
        <!-- Spoken when the file is ready; the running numbers are not -->
        <div class="list-export__status" role="status">{{ current?.fileReady ? t('listExport.ready', { count: number(current.total) }) : '' }}</div>

        <template v-if="earlier.length > 0">
          <h3 class="mt-4">{{ t('listExport.earlier') }}</h3>
          <ul class="list-export__runs">
            <li v-for="item in earlier" :key="item.id">
              <span>{{ t('listExport.entry', { format: item.format.toUpperCase(), time: time(item), count: number(item.total) }) }}</span>
              <v-btn
                v-if="item.fileReady"
                :href="url(item)"
                :icon="mdiDownload"
                variant="text"
                size="small"
                :aria-label="t('listExport.downloadNamed', { format: item.format.toUpperCase(), time: time(item) })"
              />
              <span v-else class="text-medium-emphasis">{{ exportPercent(item) }} %</span>
              <v-btn :icon="mdiDelete" variant="text" size="small" :aria-label="t('listExport.deleteNamed', { time: time(item) })" @click="remove(item)" />
            </li>
          </ul>
        </template>
        <p class="text-caption text-medium-emphasis mt-3">{{ t('listExport.expires') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="close">{{ t('listExport.close') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="working" @click="start">{{ t('listExport.start') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.list-export__runs {
  list-style: none;
  padding: 0;
}
.list-export__runs li {
  display: flex;
  align-items: center;
  gap: 8px;
}
.list-export__runs li > span:first-child {
  flex: 1;
}
.list-export__status {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
}
</style>
