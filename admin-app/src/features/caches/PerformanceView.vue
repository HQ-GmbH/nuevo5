<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Performance settings per shop; the sitemap has a page of its own (docs/backend/caches.md).
import { mdiArrowLeft } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PerformanceSettings } from '../../api/types/caches';
import PageHeader from '../../components/PageHeader.vue';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDateTime } from '../../format';
import { findMenuItemByModule } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import PerformanceForm from './PerformanceForm.vue';

const { t } = useI18n();
const session = useSessionStore();
const dirty = ref(false);
const lastRuns = ref<PerformanceSettings['lastRuns'] | null>(null);
useUnsavedChanges(() => dirty.value);

const classicTo = computed(() => {
  const entry = findMenuItemByModule(session.menu, 'Performance', 'Index');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});
</script>

<template>
  <router-link :to="{ name: 'settings' }" class="back text-body-2">
    <v-icon :icon="mdiArrowLeft" size="16" aria-hidden="true" />{{ t('settings.back') }}
  </router-link>
  <PageHeader :title="t('caches.settingsTitle')" :subtitle="t('caches.settingsSubtitle')" :classic-to="classicTo" preview>
    <template #actions>
      <v-btn variant="text" :to="{ name: 'caches' }">{{ t('caches.toCaches') }}</v-btn>
      <v-btn variant="text" :to="{ name: 'sitemap' }">{{ t('caches.toSitemap') }}</v-btn>
    </template>
  </PageHeader>

  <PerformanceForm v-model:dirty="dirty" area="performance" @loaded="(data) => (lastRuns = data.lastRuns)" />

  <v-card v-if="lastRuns" tag="section" variant="tonal" class="runs mt-6">
    <v-card-title tag="h2" class="text-wrap">{{ t('caches.runs.title') }}</v-card-title>
    <v-card-text>
      <dl>
        <div v-for="name in (['seo', 'search'] as const)" :key="name" class="mb-1">
          <dt class="d-inline font-weight-medium">{{ t(`caches.runs.${name}`) }}: </dt>
          <dd class="d-inline">{{ lastRuns[name] === null ? t('caches.runs.never') : formatDateTime(lastRuns[name]) }}</dd>
        </div>
      </dl>
      <p class="mt-3">{{ t('caches.runs.classic') }}</p>
      <v-btn v-if="classicTo" :to="classicTo" variant="tonal" size="small" class="mt-2">{{ t('caches.runs.open') }}</v-btn>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.back {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-bottom: 8px;
  color: rgb(var(--v-theme-primary));
}
.runs {
  max-width: 800px;
}
</style>
