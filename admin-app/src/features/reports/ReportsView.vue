<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// "Statistiken / Diagramme": the catalogue of the reports, or the report named in the address (?report=month).
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, useRoute, useRouter } from 'vue-router';
import type { ReportGroup } from '../../api/types/reports';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import ReportPanel from './ReportPanel.vue';
import { forOtherReport, readState, writeState } from './reports';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();

const groups = ref<ReportGroup[]>([]);
const loading = ref(true);
const failed = ref(false);

const classicModule = computed(() => findMenuItemByController(session.menu, 'Analytics'));
const classicTo = computed(() => (classicModule.value ? { name: 'legacy', params: { id: String(classicModule.value.id) } } : null));
const current = computed(() => (typeof route.query.report === 'string' && route.query.report !== '' ? route.query.report : null));
const reports = computed(() => groups.value.flatMap((group) => group.reports));
const labels = computed(() => Object.fromEntries(reports.value.map((report) => [report.name, report.label])));

async function load(): Promise<void> {
  loading.value = true;
  failed.value = false;
  try {
    groups.value = (await session.api().get<{ groups: ReportGroup[] }>('/reports')).groups;
  } catch {
    failed.value = true;
  } finally {
    loading.value = false;
  }
}
onMounted(load);

/** Period and shops are kept, so reports can be compared. */
function target(name: string): RouteLocationRaw {
  return { name: 'reports', query: { report: name, ...(current.value !== null ? writeState(forOtherReport(readState(route.query))) : {}) } };
}
</script>

<template>
  <ReportPanel v-if="current !== null" :key="current" :name="current" :labels="labels" :classic-to="classicTo">
    <template #before>
      <div class="switch mb-4">
        <v-btn variant="text" :to="{ name: 'reports' }">{{ t('reports.all') }}</v-btn>
        <v-select
          v-if="reports.length > 1"
          :model-value="current in labels ? current : null"
          :items="reports"
          item-value="name"
          item-title="label"
          :label="t('reports.choose')"
          density="compact"
          variant="outlined"
          hide-details
          class="switch__select"
          @update:model-value="(name) => name && router.push(target(name))"
        />
      </div>
    </template>
  </ReportPanel>
  <template v-else>
    <PageHeader :title="t('reports.title')" :subtitle="t('reports.intro')" :classic-to="classicTo" />
    <v-progress-linear v-if="loading" indeterminate :aria-label="t('reports.title')" />
    <v-alert v-else-if="failed" type="error" variant="tonal" density="compact" role="alert">
      {{ t('reports.error.other') }}
      <template #append><v-btn variant="text" size="small" @click="load">{{ t('reports.retry') }}</v-btn></template>
    </v-alert>
    <p v-else-if="groups.length === 0">{{ t('reports.none') }}</p>
    <div v-else class="groups">
      <v-card v-for="group in groups" :key="group.name">
        <v-card-title tag="h2">{{ group.label }}</v-card-title>
        <v-card-text>
          <ul class="reports">
            <li v-for="report in group.reports" :key="report.name">
              <router-link :to="target(report.name)">{{ report.label }}</router-link>
              <span class="text-body-2 text-medium-emphasis">{{ report.hint }}</span>
            </li>
          </ul>
        </v-card-text>
      </v-card>
    </div>
  </template>
</template>

<style scoped>
.groups {
  display: grid;
  align-items: start;
  grid-template-columns: repeat(auto-fill, minmax(min(320px, 100%), 1fr));
  gap: 16px;
}
.reports {
  list-style: none;
  padding: 0;
  display: grid;
  gap: 12px;
}
.reports li {
  display: grid;
}
.switch {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.switch__select {
  flex: 1 1 240px;
  max-width: 420px;
}
</style>
