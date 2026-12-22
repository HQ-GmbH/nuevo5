<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Import of text snippets: file, preview (new, changed, unchanged, rejected), saving after confirmation. Large files go on
// in the background.
import { mdiArrowLeft, mdiDeleteOutline } from '@mdi/js';
import { computed, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { SnippetImport, SnippetImportRows, SnippetImportText, SnippetOptions } from '../../api/types/snippets';
import { askToClearCaches, CLEAR_RIGHTS } from '../../clearCaches';
import PageHeader from '../../components/PageHeader.vue';
import RunProgress from '../../components/RunProgress.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { sameSet, setKey, setTitle } from './snippets';

const { t, te, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const options = shallowRef<SnippetOptions | null>(null);
const imports = shallowRef<SnippetImport[]>([]);
const run = shallowRef<SnippetImport | null>(null);
const file = ref<File | File[] | null>(null);
const working = ref(false);
const error = ref<string | null>(null);
const progress = ref<{ reload: () => Promise<void> } | null>(null);

const FILTERS = ['all', 'new', 'change', 'unchanged', 'rejected', 'failed'] as const;
type Filter = (typeof FILTERS)[number];
const filter = ref<Filter>('all');
const page = ref(1);
const rows = shallowRef<SnippetImportRows | null>(null);

const mayClear = computed(() => CLEAR_RIGHTS.some(([resource, privilege]) => session.can(resource, privilege)));
const toSave = computed(() => (run.value === null ? 0 : run.value.counts.new + run.value.counts.change));
const isWorking = computed(() => run.value !== null && ['checking', 'open'].includes(run.value.status));
const filters = computed(() => FILTERS.map((value) => ({ value, title: t(`snippets.importer.plan.${value}`), count: value === 'all' ? run.value?.total ?? 0 : run.value?.counts[value] ?? 0 }))
  .filter((item) => item.value === 'all' || item.count > 0));
const pages = computed(() => (rows.value === null ? 0 : Math.ceil(rows.value.total / rows.value.limit)));
const number = (value: number): string => formatNumber(value, 0, locale.value);

function problemText(failure: unknown): string {
  if (!(failure instanceof ApiError)) {
    throw failure;
  }
  const key = `snippets.importer.error.${failure.problem.code}`;
  return t(te(key) ? key : problemKey(failure.problem));
}

async function attempt(action: () => Promise<void>): Promise<void> {
  if (working.value) {
    return;
  }
  working.value = true;
  error.value = null;
  try {
    await action();
  } catch (failure) {
    error.value = problemText(failure);
  } finally {
    working.value = false;
  }
}

async function loadImports(): Promise<void> {
  imports.value = (await session.api().get<{ data: SnippetImport[] }>('/snippets/imports')).data;
}
onMounted(() => attempt(async () => {
  options.value = await session.api().get<SnippetOptions>('/snippets/options');
  await loadImports();
}));

let turn = 0;
async function loadRows(): Promise<void> {
  const current = run.value;
  const own = ++turn;
  if (current === null || current.status === 'checking') {
    rows.value = null;
    return;
  }
  const query = new URLSearchParams({ page: String(page.value), ...(filter.value === 'all' ? {} : { filter: filter.value }) });
  try {
    const answer = await session.api().get<SnippetImportRows>(`/snippets/imports/${current.id}/rows?${query}`);
    if (own === turn) {
      rows.value = answer;
    }
  } catch (failure) {
    if (own === turn) {
      error.value = problemText(failure);
    }
  }
}
watch([filter, page], ([, nextPage], [, lastPage]) => {
  // a new filter starts at the first page, which calls this again
  if (nextPage === lastPage && page.value !== 1) {
    page.value = 1;
    return;
  }
  void loadRows();
});

async function show(next: SnippetImport): Promise<void> {
  const other = run.value?.id !== next.id;
  run.value = next;
  if (other) {
    filter.value = 'all';
    page.value = 1;
  } else if (!filters.value.some((item) => item.value === filter.value)) {
    filter.value = 'all';
  }
  await loadRows();
}

function upload(): void {
  const chosen = Array.isArray(file.value) ? file.value[0] : file.value;
  if (!chosen) {
    return;
  }
  void attempt(async () => {
    const form = new FormData();
    form.append('file', chosen);
    await show(await session.api().post<SnippetImport>('/snippets/imports', form));
    file.value = null;
    await loadImports();
  });
}

function open(item: SnippetImport): void {
  void attempt(async () => show(await session.api().get<SnippetImport>(`/snippets/imports/${item.id}`)));
}

async function refresh(): Promise<void> {
  if (run.value !== null) {
    open(run.value);
    await loadImports();
  }
}

async function save(): Promise<void> {
  const current = run.value;
  if (current === null) {
    return;
  }
  const confirmed = current.status !== 'checked' || await ask({
    title: t('snippets.importer.startTitle'),
    text: t('snippets.importer.startText', { new: number(current.counts.new), change: number(current.counts.change) }),
    confirmLabel: t('snippets.importer.start', toSave.value),
  });
  if (!confirmed) {
    return;
  }
  await attempt(async () => {
    await show(await session.api().post<SnippetImport>(`/snippets/imports/${current.id}/start`, {}));
    await progress.value?.reload();
    await loadImports();
  });
}

function pause(): void {
  const id = run.value?.id;
  void attempt(async () => {
    run.value = await session.api().post<SnippetImport>(`/snippets/imports/${id}/pause`, {});
    await progress.value?.reload();
  });
}

async function remove(item: SnippetImport): Promise<void> {
  if (await ask({ title: t('snippets.importer.deleteTitle'), text: t('snippets.importer.deleteText'), confirmLabel: t('snippets.importer.deleteConfirm'), danger: true })) {
    await attempt(async () => {
      await session.api().delete(`/snippets/imports/${item.id}`);
      if (run.value?.id === item.id) {
        run.value = null;
      }
      await loadImports();
    });
  }
}

async function clearCache(): Promise<void> {
  if (await askToClearCaches(['template', 'http']) && run.value !== null) {
    run.value = { ...run.value, cachesCleared: true };
  }
}

function language(item: SnippetImportText): string {
  const found = options.value?.sets.find((set) => sameSet(set, item));
  return found === undefined ? setKey(item) : setTitle(found);
}

function reasons(item: SnippetImportText): string[] {
  if (item.problem === null) {
    return [];
  }
  const { code, line, message } = item.problem;
  return [
    code === 'template' && line !== null ? t('snippets.problem.templateLine', { line }) : t(`snippets.problem.${code}`),
    ...(message !== null ? [t('snippets.problem.technical', { message })] : []),
  ];
}
</script>

<template>
  <PageHeader :title="t('snippets.importer.title')" :subtitle="t('snippets.importer.intro')">
    <template #actions>
      <v-btn variant="text" :prepend-icon="mdiArrowLeft" :to="{ name: 'snippets' }">{{ t('snippets.importer.back') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4" role="alert">{{ error }}</v-alert>

  <v-card v-if="run === null" class="mb-4">
    <v-card-text>
      <v-form @submit.prevent="upload">
        <v-file-input v-model="file" accept=".xlsx,.csv,.txt" :label="t('snippets.importer.file')" :hint="t('snippets.importer.fileHint')" persistent-hint :disabled="working" class="mb-4" />
        <v-btn type="submit" color="primary" variant="flat" :loading="working" :disabled="file === null || (Array.isArray(file) && file.length === 0)">{{ t('snippets.importer.upload') }}</v-btn>
      </v-form>
    </v-card-text>
  </v-card>

  <v-card v-else class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('snippets.importer.preview') }}: {{ run.file }}</v-card-title>
    <v-card-text>
      <RunProgress
        v-if="isWorking"
        ref="progress"
        run-type="snippet_import"
        :run-id="run.id"
        :title="t(run.status === 'checking' ? 'snippets.importer.progressCheck' : 'snippets.importer.progressSave')"
        :stopped-hint="t('snippets.importer.stopped')"
        stoppable
        class="mb-4"
        @stop="pause"
        @finished="refresh"
      />
      <v-alert v-if="run.ignored.length > 0" type="warning" variant="tonal" density="compact" class="mb-2">{{ t('snippets.importer.ignored', { columns: run.ignored.join(', ') }) }}</v-alert>
      <v-alert v-if="run.status === 'checked' && toSave === 0" type="info" variant="tonal" density="compact" class="mb-2" role="status">{{ t('snippets.importer.nothing') }}</v-alert>
      <template v-if="run.status === 'done'">
        <v-alert type="success" variant="tonal" density="compact" class="mb-2" role="status">{{ t('snippets.importer.done', run.counts.saved) }}</v-alert>
        <v-alert v-if="run.counts.failed > 0" type="warning" variant="tonal" density="compact" class="mb-2">{{ t('snippets.importer.failed', run.counts.failed) }}</v-alert>
        <v-alert v-if="run.cachesCleared === false" type="warning" variant="tonal" density="compact" class="mb-2">
          {{ t('snippets.savedNoCache') }}
          <v-btn v-if="mayClear" size="small" variant="text" @click="clearCache">{{ t('snippets.clearCache') }}</v-btn>
        </v-alert>
      </template>

      <template v-if="run.status !== 'checking'">
        <v-chip-group v-model="filter" mandatory selected-class="text-primary" :aria-label="t('snippets.importer.filter')">
          <v-chip v-for="item in filters" :key="item.value" :value="item.value" variant="outlined">{{ item.title }} ({{ number(item.count) }})</v-chip>
        </v-chip-group>
        <v-table density="compact" class="mt-2">
          <thead>
            <tr>
              <th scope="col">{{ t('snippets.importer.line') }}</th>
              <th scope="col">{{ t('snippets.importer.snippet') }}</th>
              <th scope="col">{{ t('snippets.importer.before') }}</th>
              <th scope="col">{{ t('snippets.importer.after') }}</th>
              <th scope="col">{{ t('snippets.importer.result') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="rows !== null && rows.items.length === 0">
              <td colspan="5">{{ t('snippets.importer.rows') }}</td>
            </tr>
            <tr v-for="(item, index) in rows?.items ?? []" :key="index">
              <td class="cell">{{ item.line }}</td>
              <td class="cell">{{ item.name }}<br><span class="text-medium-emphasis">{{ item.namespace }} · {{ language(item) }}</span></td>
              <td class="cell">{{ item.before }}</td>
              <td class="cell">{{ item.text }}</td>
              <td class="cell">
                <v-chip v-if="item.plan" size="small" variant="tonal" :color="item.problem ? 'error' : item.plan === 'unchanged' ? undefined : 'primary'">{{ t(`snippets.importer.plan.${item.problem && item.plan !== 'rejected' ? 'failed' : item.plan}`) }}</v-chip>
                <p v-for="reason in reasons(item)" :key="reason" class="mt-1">{{ reason }}</p>
              </td>
            </tr>
          </tbody>
        </v-table>
        <v-pagination v-if="pages > 1" v-model="page" :length="pages" :total-visible="7" density="compact" class="mt-2" />
      </template>
    </v-card-text>
    <v-card-actions>
      <v-spacer />
      <v-btn variant="text" :disabled="working" @click="run = null">{{ t('snippets.importer.another') }}</v-btn>
      <v-btn v-if="isWorking && !run.background" color="primary" variant="flat" :loading="working" @click="save">{{ t('snippets.importer.continue') }}</v-btn>
      <v-btn v-else-if="run.status === 'checked' && toSave > 0" color="primary" variant="flat" :loading="working" @click="save">{{ t('snippets.importer.start', toSave) }}</v-btn>
    </v-card-actions>
  </v-card>

  <v-card>
    <v-card-title tag="h2">{{ t('snippets.importer.recent') }}</v-card-title>
    <v-card-text>
      <p v-if="imports.length === 0">{{ t('snippets.importer.none') }}</p>
      <v-table v-else density="compact">
        <thead>
          <tr>
            <th scope="col">{{ t('snippets.importer.date') }}</th>
            <th scope="col">{{ t('snippets.importer.name') }}</th>
            <th scope="col">{{ t('snippets.importer.user') }}</th>
            <th scope="col">{{ t('snippets.importer.status') }}</th>
            <th scope="col">{{ t('snippets.column.actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in imports" :key="item.id">
            <td>{{ formatDateTime(item.createdAt, locale) }}</td>
            <td><button type="button" class="link" :aria-label="t('snippets.importer.open', { file: item.file })" @click="open(item)">{{ item.file }}</button></td>
            <td>{{ item.userName }}</td>
            <td>{{ t(`snippets.importer.statuses.${item.status}`) }}</td>
            <td><v-btn :icon="mdiDeleteOutline" size="small" variant="text" :aria-label="t('snippets.importer.delete', { file: item.file })" @click="remove(item)" /></td>
          </tr>
        </tbody>
      </v-table>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.cell {
  max-width: 320px;
  padding-block: 8px !important;
  overflow-wrap: anywhere;
  white-space: pre-line;
  vertical-align: top;
}
.link {
  border: 0;
  background: none;
  color: rgb(var(--v-theme-primary));
  font: inherit;
  text-align: start;
  text-decoration: underline;
  cursor: pointer;
}
</style>
