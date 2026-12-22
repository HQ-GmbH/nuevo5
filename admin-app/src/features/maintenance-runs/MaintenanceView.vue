<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Maintenance runs, grouped by what they are good for (docs/backend/maintenance-runs.md).
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { MaintenanceEntry, MaintenanceKind, MaintenanceOverview, MaintenanceRun } from '../../api/types/maintenance-runs';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByModule } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import CategoriesCard from './CategoriesCard.vue';
import { GROUPS } from './maintenance';
import PagesCard from './PagesCard.vue';
import RunCard from './RunCard.vue';
import SearchCard from './SearchCard.vue';

const { t } = useI18n();
const session = useSessionStore();
const overview = ref<MaintenanceOverview | null>(null);
const loadError = ref<string | null>(null);

const classicTo = computed(() => {
  const entry = findMenuItemByModule(session.menu, 'Performance', 'Index');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});

async function load(): Promise<void> {
  loadError.value = null;
  try {
    overview.value = await session.api().get<MaintenanceOverview>('/maintenance-runs');
  } catch (error) {
    loadError.value = t(error instanceof ApiError && error.status === 403 ? 'maintenance.forbidden' : 'maintenance.loadFailed');
  }
}
onMounted(load);

function entry(kind: MaintenanceKind): MaintenanceEntry {
  return overview.value?.data.find((item) => item.kind === kind) ?? { kind, lastUpdate: null, run: null };
}

/** The answer of an action is the current state of the run; without one everything is read again. */
function changed(kind: MaintenanceKind, run: MaintenanceRun | null): void {
  const current = overview.value?.data.find((item) => item.kind === kind);
  if (run !== null && current) {
    current.run = run;
  } else {
    void load();
  }
}
</script>

<template>
  <PageHeader :title="t('maintenance.title')" :subtitle="t('maintenance.subtitle')" :classic-to="classicTo">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'caches' }">{{ t('maintenance.toCaches') }}</v-btn>
      <v-btn variant="text" :to="{ name: 'performance-settings' }">{{ t('maintenance.toSettings') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert" class="mb-4">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('maintenance.retry') }}</v-btn>
  </v-alert>
  <v-progress-linear v-else-if="overview === null" indeterminate :aria-label="t('maintenance.loading')" />

  <div v-if="overview" class="page">
    <v-alert type="info" color="primary" variant="tonal" class="mb-6">{{ t('maintenance.intro') }}</v-alert>
    <section v-for="group in GROUPS" :key="group.name" class="mb-8" :aria-labelledby="`maintenance-${group.name}`">
      <h2 :id="`maintenance-${group.name}`" class="text-title-large mb-1">{{ t(`maintenance.group.${group.name}`) }}</h2>
      <p class="mb-3 text-medium-emphasis">{{ t(`maintenance.group.${group.name}Text`) }}</p>
      <template v-for="kind in group.kinds" :key="kind">
        <SearchCard v-if="kind === 'search'" :last-update="overview.search.lastUpdate" :run-id="overview.search.runId" class="mb-4" @changed="load" />
        <PagesCard v-else-if="kind === 'http-warmup'" :entry="entry(kind)" class="mb-4" @changed="(run) => changed('http-warmup', run)" />
        <CategoriesCard v-else-if="kind === 'categories'" :entry="entry(kind)" class="mb-4" @changed="(run) => changed('categories', run)" />
        <RunCard v-else :kind="kind" :entry="entry(kind)" class="mb-4" @changed="(run) => changed(kind, run)" />
      </template>
    </section>
  </div>
</template>

<style scoped>
.page {
  max-width: 960px;
}
</style>
