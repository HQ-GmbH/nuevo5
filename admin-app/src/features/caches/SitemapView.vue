<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Sitemap: state per shop, when it is renewed, own addresses and exclusions (docs/backend/caches.md).
import { mdiArrowLeft, mdiOpenInNew } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SitemapShop } from '../../api/types/caches';
import PageHeader from '../../components/PageHeader.vue';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDateTime, formatNumber } from '../../format';
import { findMenuItemByModule } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import PerformanceForm from './PerformanceForm.vue';
import SitemapExclusions from './SitemapExclusions.vue';
import SitemapUrls from './SitemapUrls.vue';

const { t } = useI18n();
const session = useSessionStore();
const shops = ref<SitemapShop[] | null>(null);
const failed = ref(false);
const settingsDirty = ref(false);
const urlsDirty = ref(false);
const exclusionsDirty = ref(false);
useUnsavedChanges(() => settingsDirty.value || urlsDirty.value || exclusionsDirty.value);

const classicTo = computed(() => {
  const entry = findMenuItemByModule(session.menu, 'Performance', 'Index');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});

async function load(): Promise<void> {
  failed.value = false;
  try {
    shops.value = (await session.api().get<{ data: SitemapShop[] }>('/sitemap/shops')).data;
  } catch {
    failed.value = true;
  }
}
onMounted(load);
</script>

<template>
  <router-link :to="{ name: 'settings' }" class="back text-body-2">
    <v-icon :icon="mdiArrowLeft" size="16" aria-hidden="true" />{{ t('settings.back') }}
  </router-link>
  <PageHeader :title="t('caches.sitemap.title')" :subtitle="t('caches.sitemap.subtitle')" :classic-to="classicTo" preview />

  <v-card tag="section" class="section mb-6">
    <v-card-title tag="h2" class="text-wrap">{{ t('caches.sitemap.stateTitle') }}</v-card-title>
    <v-card-text>
      <v-alert v-if="failed" type="warning" variant="tonal" density="compact" role="alert">
        {{ t('caches.loadFailed') }}
        <v-btn size="small" variant="text" @click="load">{{ t('settings.retry') }}</v-btn>
      </v-alert>
      <v-table v-if="shops" density="compact">
        <caption class="d-sr-only">{{ t('caches.sitemap.stateTitle') }}</caption>
        <thead>
          <tr>
            <th scope="col">{{ t('caches.sitemap.shop') }}</th>
            <th scope="col">{{ t('caches.sitemap.generated') }}</th>
            <th scope="col" class="text-end">{{ t('caches.overview.files') }}</th>
            <th scope="col">{{ t('caches.sitemap.address') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="shop in shops" :key="shop.shopId">
            <th scope="row">{{ shop.name }}</th>
            <td>{{ shop.generatedAt === null ? t('caches.sitemap.notGenerated') : formatDateTime(shop.generatedAt) }}</td>
            <td class="text-end">{{ formatNumber(shop.files, 0) }}</td>
            <td class="address">
              <a v-if="shop.url && shop.files > 0" :href="shop.url" target="_blank" rel="noopener noreferrer">{{ shop.url }}<v-icon :icon="mdiOpenInNew" size="14" class="ms-1" :aria-label="t('caches.sitemap.newWindow')" /></a>
              <span v-else>{{ shop.url ?? '–' }}</span>
            </td>
          </tr>
        </tbody>
      </v-table>
      <p class="text-body-2 mt-3">{{ t('caches.sitemap.stateText') }}</p>
      <v-btn v-if="classicTo" :to="classicTo" variant="tonal" size="small" class="mt-2">{{ t('caches.runs.open') }}</v-btn>
    </v-card-text>
  </v-card>

  <PerformanceForm v-model:dirty="settingsDirty" area="sitemap" />
  <SitemapUrls v-model:dirty="urlsDirty" :shops="shops ?? []" class="section mt-6" />
  <SitemapExclusions v-model:dirty="exclusionsDirty" class="section mt-6" />
</template>

<style scoped>
.back {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-bottom: 8px;
  color: rgb(var(--v-theme-primary));
}
.section {
  max-width: 960px;
}
.address a {
  color: rgb(var(--v-theme-primary));
}
.address {
  overflow-wrap: anywhere;
}
</style>
