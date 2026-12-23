<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Clean-up of unused media and emptying of the trash. Both are runs in the background with three steps: search the whole
// database, show what would be affected, and move or delete only what the user confirmed.
import { mdiBroom, mdiPlay, mdiUndo } from '@mdi/js';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import type { ListPage } from '../../api/types/common';
import type { MediaRun, MediaRunItem, MediaRunState } from '../../api/types/media';
import MediaPreview from '../../components/MediaPreview.vue';
import PageHeader from '../../components/PageHeader.vue';
import RunProgress from '../../components/RunProgress.vue';
import { useConfirm } from '../../composables/confirm';
import { formatDateTime, formatFileSize, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { pluginCheckText } from '../../usages';
import { errorCode, openRunId, runPhase, selectable, sourceKey } from './media';

const { t, te, locale } = useI18n();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const ask = useConfirm();

const LIMIT = 50;
const STATES: MediaRunState[] = ['unused', 'used', 'unsure', 'recent'];

const runs = ref<MediaRun[]>([]);
const run = ref<MediaRun | null>(null);
const items = ref<MediaRunItem[]>([]);
const total = ref(0);
const page = ref(1);
const state = ref<MediaRunState | 'all'>('unused');
const search = ref('');
const loading = ref(false);
const loaded = ref(false);
const busy = ref(false);
const error = ref<string | null>(null);
const progress = ref<InstanceType<typeof RunProgress> | null>(null);

const canDelete = computed(() => session.can('mediamanager', 'delete'));
const phase = computed(() => (run.value === null ? null : runPhase(run.value)));
const pages = computed(() => Math.max(1, Math.ceil(total.value / LIMIT)));
const number = (value: number): string => formatNumber(value, undefined, locale.value);
const kind = computed(() => (run.value?.type === 'trash' ? 'trash' : 'cleanup'));
const chosenHere = computed(() => items.value.filter((item) => item.selected).length);
const selectableHere = computed(() => (run.value === null ? [] : items.value.filter((item) => selectable(run.value!.type, item.state))));
/** Results with at least one medium, for the summary */
const results = computed(() => (run.value === null ? [] : (['done', 'undone', 'used', 'changed', 'failed'] as const).filter((name) => run.value!.counts.results[name] > 0)));

function errorText(failure: unknown): string {
  const check = pluginCheckText(failure);
  if (check !== null) {
    return check;
  }
  const code = errorCode(failure);

  return t(te(`mediaManager.error.${code}`) ? `mediaManager.error.${code}` : 'mediaManager.error.failed');
}

async function guarded(action: () => Promise<void>): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await action();
  } catch (failure) {
    error.value = errorText(failure);
  } finally {
    busy.value = false;
  }
}

let request = 0;
async function loadItems(): Promise<void> {
  const current = ++request;
  if (run.value === null || phase.value === 'working') {
    items.value = [];
    total.value = 0;
    return;
  }
  loading.value = true;
  const query = new URLSearchParams({ page: String(page.value), limit: String(LIMIT) });
  if (state.value !== 'all') {
    query.set('state', state.value);
  }
  if (search.value.trim() !== '') {
    query.set('q', search.value.trim());
  }
  try {
    const answer = await session.api().get<ListPage<MediaRunItem>>(`/media/cleanup-runs/${run.value.id}/items?${query}`);
    if (current === request) {
      items.value = answer.data;
      total.value = answer.meta.total;
    }
  } catch (failure) {
    if (current === request) {
      error.value = errorText(failure);
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

async function show(next: MediaRun): Promise<void> {
  const before = run.value;
  run.value = next;
  if (before?.id !== next.id || runPhase(before) !== runPhase(next)) {
    page.value = 1;
    search.value = '';
    state.value = runPhase(next) === 'question' && next.counts.states.unused > 0 ? 'unused' : 'all';
  }
  await loadItems();
}

async function loadRuns(): Promise<void> {
  runs.value = (await session.api().get<{ data: MediaRun[] }>('/media/cleanup-runs?limit=10')).data;
}

async function reload(): Promise<void> {
  if (run.value !== null) {
    await show(await session.api().get<MediaRun>(`/media/cleanup-runs/${run.value.id}`));
  }
  await loadRuns();
}

async function open(id: number): Promise<void> {
  await router.replace({ query: { run: String(id) } });
}

watch(() => route.query.run, (id) => guarded(async () => {
  if (route.name !== 'media-cleanup') {
    return;
  }
  await loadRuns();
  // without a run in the address: the one that works or waits for an answer
  const wanted = typeof id === 'string' && /^\d+$/.test(id) ? Number(id) : runs.value.find((item) => runPhase(item) !== 'result')?.id ?? null;
  if (wanted === null) {
    run.value = null;
  } else if (run.value?.id !== wanted) {
    await show(await session.api().get<MediaRun>(`/media/cleanup-runs/${wanted}`));
  }
  loaded.value = true;
}), { immediate: true });

watch(state, () => {
  page.value = 1;
  void loadItems();
});
let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
  clearTimeout(timer);
  timer = setTimeout(() => {
    page.value = 1;
    void loadItems();
  }, 300);
});

onBeforeUnmount(() => clearTimeout(timer));

const start = (): Promise<void> => guarded(async () => {
  try {
    await open((await session.api().post<MediaRun>('/media/cleanup-runs', { type: 'cleanup' })).id);
  } catch (failure) {
    const running = openRunId(failure);
    if (running === null) {
      throw failure;
    }
    await open(running);
  }
});

const act = (action: 'apply' | 'undo' | 'cancel' | 'resume'): Promise<void> => guarded(async () => {
  await show(await session.api().post<MediaRun>(`/media/cleanup-runs/${run.value!.id}/${action}`));
  await loadRuns();
  await progress.value?.reload();
});

async function apply(): Promise<void> {
  const counts = run.value!.counts;
  const values = { n: counts.selected, count: number(counts.selected), size: formatFileSize(counts.selectedSize, locale.value) };
  const confirmed = await ask({
    title: t(`mediaManager.cleanup.${kind.value}.confirmTitle`, values, counts.selected),
    text: t(`mediaManager.cleanup.${kind.value}.confirmText`, values),
    confirmLabel: t(`mediaManager.cleanup.${kind.value}.confirm`),
    danger: true,
    // deleting for good cannot be undone
    ...(kind.value === 'trash' ? { requireText: t('mediaManager.cleanup.trash.word') } : {}),
  });
  if (confirmed) {
    await act('apply');
  }
}

async function undo(): Promise<void> {
  if (await ask({ title: t('mediaManager.cleanup.undoTitle'), text: t('mediaManager.cleanup.undoText'), confirmLabel: t('mediaManager.cleanup.undo') })) {
    await act('undo');
  }
}

const select = (chosen: readonly MediaRunItem[], selected: boolean): Promise<void> => guarded(async () => {
  run.value = await session.api().put<MediaRun>(`/media/cleanup-runs/${run.value!.id}/selection`, { mediaIds: chosen.map((item) => item.mediaId), selected });
  await loadItems();
});

function itemText(item: MediaRunItem): string {
  if (item.result !== null) {
    return t(`mediaManager.cleanup.${kind.value}.result.${item.result}`);
  }

  return item.state === 'used' ? t('mediaManager.cleanup.usedIn', { place: t(sourceKey(item.source), { table: item.source }) }) : t(`mediaManager.cleanup.reason.${item.state}`);
}
</script>

<template>
  <PageHeader :title="t(`mediaManager.cleanup.${kind}.name`)" :subtitle="t(`mediaManager.cleanup.${kind}.intro`)">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'media' }">{{ t('mediaManager.cleanup.back') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="error" type="error" variant="tonal" density="compact" role="alert" class="mb-3">{{ error }}</v-alert>

  <v-card variant="outlined" class="mb-4">
    <v-card-text>
      <h2 class="mb-1 mt-0">{{ t('mediaManager.cleanup.howTitle') }}</h2>
      <ol class="ps-5 my-2 text-body-2">
        <li>{{ t('mediaManager.cleanup.step1') }}</li>
        <li>{{ t('mediaManager.cleanup.step2') }}</li>
        <li>{{ t(`mediaManager.cleanup.${kind}.step3`) }}</li>
      </ol>
      <p class="text-body-2">{{ t('mediaManager.cleanup.searched') }}{{ kind === 'cleanup' ? ` ${t('mediaManager.cleanup.kept')}` : '' }}</p>
      <p class="text-body-2 mt-2"><strong>{{ t('mediaManager.cleanup.limitTitle') }}</strong> {{ t('mediaManager.cleanup.limit') }}</p>
      <v-btn v-if="canDelete && kind === 'cleanup'" class="mt-3" color="primary" :variant="phase === 'question' ? 'tonal' : 'flat'" :prepend-icon="mdiBroom" :loading="busy" :disabled="!loaded || phase === 'working'" @click="start">{{ t('mediaManager.cleanup.start') }}</v-btn>
      <p v-else-if="!canDelete" class="text-body-2 mt-3">{{ t('mediaManager.cleanup.noRight') }}</p>
    </v-card-text>
  </v-card>

  <section v-if="run" class="mb-6" :aria-label="t('mediaManager.cleanup.finding')">
    <h2 class="mb-1 mt-0">{{ t('mediaManager.cleanup.finding') }}</h2>
    <p class="text-body-2 text-medium-emphasis mb-3">{{ t('mediaManager.cleanup.startedBy', { time: formatDateTime(run.createdAt, locale), name: run.userName }) }}</p>

    <template v-if="phase === 'working'">
      <RunProgress ref="progress" run-type="media" :run-id="run.id" :title="t(`mediaManager.cleanup.status.${run.status}`)" :stoppable="canDelete" @stop="act('cancel')" @finished="guarded(reload)" />
      <v-btn v-if="run.backgroundError !== null && canDelete" class="mt-2" size="small" variant="tonal" :prepend-icon="mdiPlay" :disabled="busy" @click="act('resume')">{{ t('mediaManager.cleanup.resume') }}</v-btn>
      <v-btn class="mt-2" size="small" variant="text" @click="guarded(reload)">{{ t('mediaManager.cleanup.refresh') }}</v-btn>
    </template>

    <template v-else>
      <div v-if="phase === 'question'" class="mb-3">
        <p v-if="run.counts.total === 0">{{ t(`mediaManager.cleanup.${kind}.nothing`) }}</p>
        <template v-else>
          <p>{{ t(`mediaManager.cleanup.${kind}.found`, { n: run.counts.states.unused, count: number(run.counts.states.unused), total: number(run.counts.total) }, run.counts.states.unused) }}</p>
          <p v-if="kind === 'trash' && run.counts.states.used + run.counts.states.unsure > 0" class="mt-1">{{ t('mediaManager.cleanup.trash.usedHint') }}</p>
        </template>
      </div>
      <v-alert v-else :type="run.status === 'done' && run.counts.results.failed === 0 ? 'success' : 'info'" variant="tonal" density="compact" class="mb-3" role="status">
        <p>{{ t(`mediaManager.cleanup.status.${run.status}`) }}</p>
        <ul v-if="results.length > 0" class="ps-5">
          <li v-for="name in results" :key="name">{{ t(`mediaManager.cleanup.${kind}.result.${name}`) }}: {{ number(run.counts.results[name]) }}</li>
        </ul>
        <v-btn v-if="run.undoable && canDelete" class="mt-2" size="small" variant="tonal" :prepend-icon="mdiUndo" :disabled="busy" @click="undo">{{ t('mediaManager.cleanup.undo') }}</v-btn>
      </v-alert>

      <template v-if="run.counts.total > 0">
        <div class="d-flex flex-wrap align-center ga-2 mb-2">
          <v-chip-group v-model="state" mandatory selected-class="text-primary" :aria-label="t('mediaManager.cleanup.filter')">
            <v-chip value="all" variant="outlined">{{ t('mediaManager.cleanup.all') }} ({{ number(run.counts.total) }})</v-chip>
            <v-chip v-for="name in STATES" :key="name" :value="name" variant="outlined">{{ t(`mediaManager.cleanup.state.${name}`) }} ({{ number(run.counts.states[name]) }})</v-chip>
          </v-chip-group>
          <v-text-field v-model="search" type="search" :label="t('mediaManager.cleanup.search')" maxlength="100" density="compact" hide-details clearable class="cleanup-search" @click:clear="search = ''" />
        </div>
        <v-progress-linear v-if="loading" indeterminate :aria-label="t('media.loadingList')" />
        <p v-if="!loading && items.length === 0" class="my-4">{{ t('media.noHits') }}</p>
        <v-table v-if="items.length > 0" density="compact">
          <caption class="d-sr-only">{{ t('media.files') }}</caption>
          <thead>
            <tr>
              <th v-if="phase === 'question'" scope="col">
                <v-checkbox-btn :model-value="selectableHere.length > 0 && chosenHere === selectableHere.length" :indeterminate="chosenHere > 0 && chosenHere < selectableHere.length" :disabled="!canDelete || busy || selectableHere.length === 0" :aria-label="t('mediaManager.wholePage')" density="compact" @update:model-value="select(selectableHere, chosenHere < selectableHere.length)" />
              </th>
              <th scope="col">{{ t('media.file') }}</th>
              <th scope="col">{{ t('media.album') }}</th>
              <th scope="col">{{ t('mediaManager.detail.size') }}</th>
              <th scope="col">{{ t('mediaManager.cleanup.finding') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in items" :key="item.mediaId">
              <td v-if="phase === 'question'"><v-checkbox-btn :model-value="item.selected" :disabled="!canDelete || busy || !selectable(run.type, item.state)" :aria-label="t('media.chooseNamed', { name: item.name })" density="compact" @update:model-value="select([item], !item.selected)" /></td>
              <td><div class="d-flex align-center ga-2"><MediaPreview v-if="item.media" :medium="item.media" :size="48" />{{ item.name }}</div></td>
              <td>{{ item.album ?? '' }}</td>
              <td>{{ formatFileSize(item.fileSize, locale) }}</td>
              <td>{{ itemText(item) }}</td>
            </tr>
          </tbody>
        </v-table>
        <v-pagination v-if="pages > 1" v-model="page" :length="pages" :total-visible="6" density="comfortable" class="mt-3" @update:model-value="loadItems" />
      </template>

      <div v-if="phase === 'question' && canDelete" class="d-flex flex-wrap align-center ga-3 mt-4">
        <v-btn v-if="run.counts.total > 0" color="error" variant="flat" :disabled="run.counts.selected === 0 || busy" @click="apply">{{ t(`mediaManager.cleanup.${kind}.apply`, { count: number(run.counts.selected), size: formatFileSize(run.counts.selectedSize, locale) }, run.counts.selected) }}</v-btn>
        <v-btn variant="text" :disabled="busy" @click="act('cancel')">{{ t('mediaManager.cleanup.discard') }}</v-btn>
      </div>
    </template>
  </section>

  <section v-if="runs.length > 0" :aria-label="t('mediaManager.cleanup.earlier')">
    <h2 class="mb-1 mt-0">{{ t('mediaManager.cleanup.earlier') }}</h2>
    <v-table density="compact">
      <thead>
        <tr>
          <th scope="col">{{ t('mediaManager.cleanup.time') }}</th>
          <th scope="col">{{ t('mediaManager.cleanup.what') }}</th>
          <th scope="col">{{ t('mediaManager.cleanup.user') }}</th>
          <th scope="col">{{ t('mediaManager.cleanup.stateColumn') }}</th>
          <th scope="col">{{ t('mediaManager.cleanup.moved') }}</th>
          <th scope="col"><span class="d-sr-only">{{ t('mediaManager.cleanup.show') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in runs" :key="item.id">
          <td>{{ formatDateTime(item.createdAt, locale) }}</td>
          <td>{{ t(`mediaManager.cleanup.${item.type === 'trash' ? 'trash' : 'cleanup'}.name`) }}</td>
          <td>{{ item.userName }}</td>
          <td>{{ t(`mediaManager.cleanup.status.${item.status}`) }}</td>
          <td>{{ number(item.counts.results.done) }}</td>
          <td class="text-end"><v-btn size="small" variant="text" :disabled="item.id === run?.id" :aria-label="t('mediaManager.cleanup.showNamed', { time: formatDateTime(item.createdAt, locale) })" @click="open(item.id)">{{ t('mediaManager.cleanup.show') }}</v-btn></td>
        </tr>
      </tbody>
    </v-table>
  </section>
</template>

<style scoped>
.cleanup-search {
  flex: 1 1 220px;
  max-width: 360px;
}
</style>
