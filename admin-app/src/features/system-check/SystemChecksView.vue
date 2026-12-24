<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Traffic light of the shop: server, security, shop data, cron jobs and plugins (docs/backend/system-check.md). The
// shop data are only checked on request and at night, the others when the page opens.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CheckEntry, CheckGroup, CheckOverview, CheckRun } from '../../api/types/system-check';
import PageHeader from '../../components/PageHeader.vue';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useTabs } from '../system-info/tabs';
import CheckCard from './CheckCard.vue';
import { batches, GROUPS, merge, outdated, sortEntries, statusColor, statusIcon, statusOf, worst } from './checks';
import CronAlertCard from './CronAlertCard.vue';
import FindingsDialog from './FindingsDialog.vue';
import { useCheckTexts } from './texts';

const { t } = useI18n();
const session = useSessionStore();
const { tab, select } = useTabs(() => GROUPS);

const overview = ref<CheckOverview | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const progress = ref<{ done: number; total: number; keys: string[] } | null>(null);
const busyNames = ref<string[]>([]);
const showFine = ref(false);
const chosen = ref<string | null>(null);
const dialog = ref(false);
let left = false;
onBeforeUnmount(() => { left = true; });

const entries = computed(() => overview.value?.checks ?? []);
const { title } = useCheckTexts(() => entries.value);
const inTab = computed(() => sortEntries(entries.value.filter((entry) => entry.group === tab.value)));
const attention = computed(() => inTab.value.filter((entry) => statusOf(entry) !== 'ok'));
const fine = computed(() => inTab.value.filter((entry) => statusOf(entry) === 'ok'));
const chosenEntry = computed(() => entries.value.find((entry) => entry.key === chosen.value) ?? null);
const counts = computed(() => {
  const value = overview.value;

  return value === null ? [] : [
    ...(['error', 'warning', 'unknown', 'hint', 'ok'] as const).filter((status) => value.counts[status] > 0).map((status) => t(`systemChecks.count.${status}`, { count: formatNumber(value.counts[status], 0) }, value.counts[status])),
    ...(value.unchecked > 0 ? [t('systemChecks.count.unchecked', { count: formatNumber(value.unchecked, 0) }, value.unchecked)] : []),
  ];
});
const alertType = computed(() => ({ ok: 'success', warning: 'warning', error: 'error', unchecked: 'info' } as const)[overview.value?.status ?? 'unchecked']);

function groupStatus(group: CheckGroup): ReturnType<typeof worst> {
  return worst(entries.value.filter((entry) => entry.group === group));
}

async function load(): Promise<void> {
  loading.value = true;
  try {
    overview.value = await session.api().get<CheckOverview>('/system-checks');
    error.value = null;
  } catch (e) {
    error.value = t(e instanceof ApiError && e.status === 403 ? 'systemChecks.forbidden' : 'systemChecks.loadFailed');
  } finally {
    loading.value = false;
  }
}

function take(run: CheckRun): void {
  if (overview.value !== null) {
    overview.value = { ...overview.value, checks: merge(overview.value.checks, run.data) };
  }
}

/** Requests one after the other; a failed one does not stop the rest. */
async function run(requests: string[][]): Promise<void> {
  if (progress.value !== null || requests.length === 0) {
    return;
  }
  error.value = null;
  busyNames.value = [];
  let failed = false;
  for (const [index, keys] of requests.entries()) {
    if (left) {
      return;
    }
    progress.value = { done: index, total: requests.length, keys };
    try {
      const answer = await session.api().post<CheckRun>('/system-checks/check', { keys });
      take(answer);
      busyNames.value.push(...answer.busy.map(title));
    } catch {
      failed = true;
    }
  }
  progress.value = null;
  if (left) {
    return;
  }
  // The light of the server also counts what this user may not see
  await load();
  if (failed) {
    error.value = t('systemChecks.checkFailed');
  }
}

async function changed(answer: CheckRun): Promise<void> {
  take(answer);
  await load();
}

function openFindings(entry: CheckEntry): void {
  chosen.value = entry.key;
  dialog.value = true;
}

onMounted(async () => {
  await load();
  await run(batches(entries.value, outdated(entries.value, Date.now())));
});
</script>

<template>
  <PageHeader :title="t('systemChecks.title')" :subtitle="t('systemChecks.subtitle')">
    <template #actions>
      <v-btn color="primary" variant="flat" :loading="progress !== null" :disabled="overview === null" @click="run(batches(entries, GROUPS))">{{ t('systemChecks.checkAll') }}</v-btn>
    </template>
  </PageHeader>
  <div class="page">
    <v-progress-linear v-if="loading && overview === null" indeterminate class="mb-4" :aria-label="t('systemChecks.loading')" />
    <v-alert v-if="error" type="error" variant="tonal" role="alert" class="mb-4">
      {{ error }}
      <v-btn size="small" variant="text" @click="load">{{ t('systemChecks.retry') }}</v-btn>
    </v-alert>
    <div aria-live="polite">
      <template v-if="progress">
        <p class="mb-1">{{ t('systemChecks.running', { name: progress.keys.length === 1 ? title(progress.keys[0] ?? '') : t('systemChecks.runningMany', { count: formatNumber(progress.keys.length, 0) }) }) }}</p>
      </template>
    </div>
    <v-progress-linear v-if="progress" :model-value="(progress.done / progress.total) * 100" :indeterminate="progress.total === 1" class="mb-4" :aria-label="t('systemChecks.progress')" />
    <v-alert v-if="busyNames.length > 0" type="info" variant="tonal" density="compact" class="mb-4">{{ t('systemChecks.busy', { names: busyNames.join(', ') }) }}</v-alert>

    <template v-if="overview">
      <v-alert :type="alertType" variant="tonal" class="mb-4" role="status" :title="t(`systemChecks.light.${overview.status}`)">
        <p class="mb-1">{{ counts.join(', ') }}</p>
        <p v-if="overview.checkedAt" class="mb-0 text-body-2">{{ t('systemChecks.lastCheck', { time: formatDateTime(overview.checkedAt) }) }}</p>
      </v-alert>
      <v-alert v-if="overview.stale" type="warning" variant="tonal" class="mb-4">{{ t('systemChecks.stale') }}</v-alert>

      <v-tabs :model-value="tab" class="mb-4" show-arrows :aria-label="t('systemChecks.title')" @update:model-value="select">
        <v-tab v-for="group in GROUPS" :key="group" :value="group">
          <v-icon v-if="entries.some((entry) => entry.group === group)" :icon="statusIcon(groupStatus(group))" :color="statusColor(groupStatus(group))" class="me-2" aria-hidden="true" />
          {{ t(`systemChecks.group.${group}`) }}
          <span class="d-sr-only">({{ t(`systemChecks.status.${groupStatus(group)}`) }})</span>
        </v-tab>
      </v-tabs>
      <h2 class="mb-1">{{ t(`systemChecks.group.${tab ?? 'server'}`) }}</h2>
      <p class="mb-4">{{ t(`systemChecks.groupText.${tab ?? 'server'}`) }}</p>
      <nav v-if="tab === 'data'" class="d-flex flex-wrap align-center ga-2 mb-4" :aria-label="t('systemChecks.lists.title')">
        <span>{{ t('systemChecks.lists.title') }}:</span>
        <v-btn v-if="session.can('article', 'read')" size="small" variant="tonal" :to="{ name: 'missing-images' }">{{ t('systemChecks.lists.images') }}</v-btn>
        <v-btn size="small" variant="tonal" :to="{ name: 'not-found-pages' }">{{ t('systemChecks.lists.notFound') }}</v-btn>
      </nav>
      <v-btn v-if="tab === 'data'" variant="tonal" class="mb-4" :disabled="progress !== null" @click="run(batches(entries, ['data']))">{{ t('systemChecks.checkData') }}</v-btn>
      <v-alert v-if="tab === 'data' && entries.some((entry) => entry.key === 'category-index' && entry.status === 'warning')" type="info" variant="tonal" class="mb-4">{{ t('systemChecks.categoriesFirst') }}</v-alert>

      <CheckCard v-for="entry in attention" :key="entry.key" :entry="entry" :busy="progress?.keys.length === 1 && progress.keys[0] === entry.key" :disabled="progress !== null" @check="run([[entry.key]])" @open="openFindings(entry)" />
      <template v-if="fine.length > 0">
        <v-btn variant="text" class="mb-3" :aria-expanded="showFine ? 'true' : 'false'" @click="showFine = !showFine">{{ showFine ? t('systemChecks.hideFine') : t('systemChecks.showFine', { count: formatNumber(fine.length, 0) }, fine.length) }}</v-btn>
        <template v-if="showFine">
          <CheckCard v-for="entry in fine" :key="entry.key" :entry="entry" :busy="progress?.keys.length === 1 && progress.keys[0] === entry.key" :disabled="progress !== null" @check="run([[entry.key]])" @open="openFindings(entry)" />
        </template>
      </template>
      <CronAlertCard v-if="tab === 'cron' && session.can('config', 'read')" />
    </template>
  </div>
  <FindingsDialog v-model:open="dialog" :entry="chosenEntry" @changed="changed" />
</template>

<style scoped>
.page {
  max-width: 1080px;
}
</style>
