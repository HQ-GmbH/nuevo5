<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// HQ Enterprise Search (bundled plugin, preview): settings, synonyms, relevance, preview, statistics and index in
// tabs. Reached through the menu entry of the plugin (modules.ts), which exists only while the plugin is active;
// opened directly without the plugin, the API answers 404 and the page says so.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import IndexTab from '../components/enterpriseSearch/IndexTab.vue';
import PreviewTab from '../components/enterpriseSearch/PreviewTab.vue';
import RelevanceTab from '../components/enterpriseSearch/RelevanceTab.vue';
import SettingsTab from '../components/enterpriseSearch/SettingsTab.vue';
import StatisticsTab from '../components/enterpriseSearch/StatisticsTab.vue';
import SynonymGroupsTab from '../components/enterpriseSearch/SynonymGroupsTab.vue';
import { problemKey, SEARCH_API, type SearchOptions } from '../enterpriseSearch';
import ShellLayout from '../layouts/ShellLayout.vue';
import { findMenuItemByController } from '../legacy';
import { useSessionStore } from '../stores/session';

const TABS = ['settings', 'synonyms', 'relevance', 'preview', 'statistics', 'index'] as const;
type Tab = (typeof TABS)[number];

const { t } = useI18n();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();

const options = ref<SearchOptions | null>(null);
const error = ref<string | null>(null);
const classicModule = computed(() => findMenuItemByController(session.menu, 'HQGmbHEnterpriseSearch'));

function isTab(value: unknown): value is Tab {
  return typeof value === 'string' && (TABS as readonly string[]).includes(value);
}

const tab = computed<Tab>(() => (isTab(route.query.tab) ? route.query.tab : 'settings'));

function selectTab(value: unknown): void {
  if (isTab(value)) {
    void router.replace({ query: { ...route.query, tab: value } });
  }
}

onMounted(async () => {
  try {
    options.value = await session.api().get<SearchOptions>(`${SEARCH_API}/options`);
  } catch (e) {
    error.value = t(`hqSearch.error.${problemKey(e)}`);
  }
});
</script>

<template>
  <ShellLayout>
    <h1 class="text-h4 mb-2">{{ t('hqSearch.title') }} <v-chip size="small" color="primary" variant="tonal">{{ t('hqSearch.badge') }}</v-chip></h1>
    <p class="mb-4">
      {{ t('hqSearch.intro') }}
      <router-link v-if="classicModule" :to="{ name: 'legacy', params: { id: String(classicModule.id) } }">{{ t('hqSearch.classic') }}</router-link>
    </p>

    <v-alert v-if="error" type="warning" variant="tonal" role="alert">{{ error }}</v-alert>
    <v-progress-linear v-else-if="!options" indeterminate />
    <template v-else>
      <v-tabs :model-value="tab" class="mb-4" show-arrows @update:model-value="selectTab">
        <v-tab v-for="name in TABS" :key="name" :value="name">{{ t(`hqSearch.tabs.${name}`) }}</v-tab>
      </v-tabs>
      <SettingsTab v-if="tab === 'settings'" :options="options" />
      <SynonymGroupsTab v-else-if="tab === 'synonyms'" :options="options" />
      <RelevanceTab v-else-if="tab === 'relevance'" :options="options" />
      <PreviewTab v-else-if="tab === 'preview'" :options="options" />
      <StatisticsTab v-else-if="tab === 'statistics'" :options="options" />
      <IndexTab v-else :options="options" />
    </template>
  </ShellLayout>
</template>
