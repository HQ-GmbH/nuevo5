<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Rebuild of the search index; the same run as on the page of the search settings (docs/backend/search-settings.md).
import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import RunProgress from '../../components/RunProgress.vue';
import { useConfirm } from '../../composables/confirm';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { refusalKey, startRights } from './maintenance';

defineProps<{ lastUpdate: string | null; runId: number | null }>();
const emit = defineEmits<{ changed: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const titleId = useId();
const working = ref(false);
const message = ref<string | null>(null);
const progress = ref<InstanceType<typeof RunProgress> | null>(null);
const allowed = computed(() => session.canAny(startRights('search')));

async function start(): Promise<void> {
  if (!(await ask({ title: t('maintenance.startTitle', { name: t('maintenance.kind.search.title') }), text: t('maintenance.kind.search.confirm'), confirmLabel: t('maintenance.start') }))) {
    return;
  }
  working.value = true;
  message.value = null;
  try {
    await session.api().post<{ runId: number }>('/search-index/rebuild', {});
    emit('changed');
    // Also a run that is shown as stopped is watched again
    await progress.value?.reload();
  } catch (error) {
    message.value = t(error instanceof ApiError ? refusalKey(error.problem) : 'save.failed');
  } finally {
    working.value = false;
  }
}
</script>

<template>
  <v-card tag="section" :aria-labelledby="titleId">
    <v-card-title :id="titleId" tag="h3" class="text-wrap">{{ t('maintenance.kind.search.title') }}</v-card-title>
    <v-card-text>
      <p class="mb-1">{{ t('maintenance.kind.search.text') }}</p>
      <p class="text-medium-emphasis mb-3">{{ t('maintenance.kind.search.when') }}</p>
      <p v-if="lastUpdate" class="mb-3">{{ t('maintenance.lastUpdate', { date: formatDateTime(lastUpdate, locale) }) }}</p>
      <v-alert v-if="message" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ message }}</v-alert>
      <RunProgress v-if="runId !== null" ref="progress" run-type="search_index" :run-id="runId" :title="t('maintenance.progress')" :stopped-hint="t('maintenance.searchStopped')" class="mb-3" @finished="emit('changed')" />
      <v-btn v-if="allowed" color="primary" variant="tonal" :loading="working" @click="start">{{ t('maintenance.kind.search.start') }}</v-btn>
      <p v-else class="mb-0 text-medium-emphasis">{{ t('maintenance.readOnly') }}</p>
    </v-card-text>
  </v-card>
</template>
