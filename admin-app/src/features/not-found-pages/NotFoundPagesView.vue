<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Addresses of the shop that do not exist, with redirects, and whether they are collected (docs/backend/not-found-pages.md).
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { NotFoundOverview } from '../../api/types/not-found-pages';
import PageHeader from '../../components/PageHeader.vue';
import { problemKey } from '../../composables/useSave';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useTabs } from '../system-info/tabs';
import NotFoundList from './NotFoundList.vue';
import NotFoundSettings from './NotFoundSettings.vue';

const TABS = ['pages', 'settings'] as const;

const { t, locale } = useI18n();
const session = useSessionStore();
const { tab, select } = useTabs(() => TABS);
const overview = ref<NotFoundOverview | null>(null);
const error = ref<string | null>(null);

async function load(): Promise<void> {
  error.value = null;
  try {
    overview.value = await session.api().get<NotFoundOverview>('/not-found-pages/overview');
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = t(problemKey(e.problem));
  }
}
onMounted(load);
</script>

<template>
  <PageHeader :title="t('notFoundPages.title')" :subtitle="t('notFoundPages.intro')" />
  <v-alert v-if="error" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ error }}
    <v-btn size="small" variant="text" @click="load">{{ t('notFoundPages.retry') }}</v-btn>
  </v-alert>
  <v-alert v-if="overview && !overview.active" type="info" variant="tonal" class="mb-4">
    {{ t('notFoundPages.off') }}
    <v-btn v-if="tab !== 'settings'" size="small" variant="text" @click="select('settings')">{{ t('notFoundPages.toSettings') }}</v-btn>
  </v-alert>
  <v-alert v-else-if="overview && overview.entries >= overview.maxEntries" type="warning" variant="tonal" class="mb-4">{{ t('notFoundPages.full', { max: formatNumber(overview.maxEntries, 0, locale) }) }}</v-alert>

  <v-tabs :model-value="tab" class="mb-4" show-arrows :aria-label="t('notFoundPages.title')" @update:model-value="select">
    <v-tab v-for="name in TABS" :key="name" :value="name">{{ t(`notFoundPages.tab.${name}`) }}</v-tab>
  </v-tabs>
  <NotFoundList v-if="tab === 'pages'" :entries="overview?.entries ?? 0" @changed="load" />
  <NotFoundSettings v-else-if="overview" :data="overview" @saved="overview = $event" @reload="load" />
</template>
