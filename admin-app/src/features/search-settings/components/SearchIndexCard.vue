<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// State of the search index and its rebuild in the background; or that another search does the work.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SearchIndexStatus } from '../../../api/types/search-settings';
import RunProgress from '../../../components/RunProgress.vue';
import { useConfirm } from '../../../composables/confirm';
import { formatDateTime } from '../../../format';
import { useSessionStore } from '../../../stores/session';

const props = defineProps<{
  /** A search field was saved that the index does not know yet, also during a rebuild */
  rebuildNeeded: boolean;
}>();
const emit = defineEmits<{ started: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const status = ref<SearchIndexStatus | null>(null);
const runId = ref<number | null>(null);
const failed = ref(false);
const starting = ref(false);
/** Another search finds the articles, so relevance and index of this page do not matter */
const replaced = computed(() => status.value?.elasticsearch === true);
const askForRebuild = computed(() => props.rebuildNeeded && !replaced.value);
const canRebuild = computed(() => session.can('performance', 'update'));

async function load(): Promise<void> {
  failed.value = false;
  try {
    status.value = await session.api().get<SearchIndexStatus>('/search-index');
    runId.value ??= status.value.runId;
  } catch {
    failed.value = true;
  }
}

async function rebuild(): Promise<void> {
  if (!(await ask({ title: t('searchSettings.rebuildTitle'), text: t('searchSettings.rebuildText'), confirmLabel: t('searchSettings.rebuild') }))) {
    return;
  }
  await start();
}

async function start(): Promise<void> {
  starting.value = true;
  failed.value = false;
  try {
    const answer = await session.api().post<{ runId: number }>('/search-index/rebuild', {});
    // Also a run that is shown as stopped is watched again
    runId.value = null;
    await Promise.resolve();
    runId.value = answer.runId;
    emit('started');
  } catch {
    failed.value = true;
  } finally {
    starting.value = false;
  }
}

onMounted(load);
</script>

<template>
  <v-card class="mb-6">
    <v-card-title tag="h2" class="ma-0">{{ t('searchSettings.indexTitle') }}</v-card-title>
    <v-card-text>
      <v-alert v-if="replaced" type="info" variant="tonal" class="mb-3">
        {{ t(status?.enterpriseSearch ? 'searchSettings.enterpriseSearch' : 'searchSettings.elasticsearch') }}
        <router-link v-if="status?.enterpriseSearch" :to="{ name: 'hq-enterprise-search' }">{{ t('searchSettings.enterpriseLink') }}</router-link>
      </v-alert>
      <p class="mt-0 intro">{{ t('searchSettings.indexIntro') }}</p>
      <v-alert v-if="failed" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">
        {{ t('searchSettings.indexFailed') }}
        <v-btn size="small" variant="text" @click="load">{{ t('searchSettings.retry') }}</v-btn>
      </v-alert>
      <v-alert v-if="askForRebuild" type="warning" variant="tonal" density="compact" class="mb-3" role="status">{{ t('searchSettings.rebuildNeeded') }}</v-alert>
      <p v-if="status" class="mb-3">{{ status.lastUpdate ? t('searchSettings.lastUpdate', { date: formatDateTime(status.lastUpdate, locale) }) : t('searchSettings.neverBuilt') }}</p>
      <RunProgress v-if="runId !== null" run-type="search_index" :run-id="runId" :title="t('searchSettings.rebuildRunning')" :stopped-hint="t('searchSettings.rebuildStopped')" class="mb-3" @finished="load" />
      <v-btn v-if="canRebuild" variant="tonal" color="primary" :loading="starting" @click="rebuild">{{ t('searchSettings.rebuild') }}</v-btn>
      <p v-else class="mb-0 text-medium-emphasis">{{ t('searchSettings.rebuildForbidden') }}</p>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.intro {
  max-width: 80ch;
}
</style>
