<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Variants without a picture of their own, and pictures whose file is gone (docs/backend/missing-images.md). The files
// are looked for in the background; its card is the one of the maintenance runs.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { MaintenanceEntry, MaintenanceRun } from '../../api/types/maintenance-runs';
import type { ImageWithoutFile, VariantWithoutImage } from '../../api/types/missing-images';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { problemKey } from '../../composables/useSave';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import RunCard from '../maintenance-runs/RunCard.vue';
import { useTabs } from '../system-info/tabs';

const TABS = ['variants', 'originals'] as const;

const { t, locale } = useI18n();
const session = useSessionStore();
const { tab, select } = useTabs(() => TABS);
const entry = ref<MaintenanceEntry | null>(null);
const error = ref<string | null>(null);
const list = ref<{ reload: () => Promise<void> } | null>(null);

async function load(): Promise<void> {
  error.value = null;
  try {
    entry.value = await session.api().get<MaintenanceEntry>('/missing-images/overview');
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = t(problemKey(e.problem));
  }
}
onMounted(load);

/** Null: the run has ended or somebody else changed it */
async function changed(run: MaintenanceRun | null): Promise<void> {
  if (run !== null && entry.value !== null) {
    entry.value = { ...entry.value, run };
    return;
  }
  await load();
  await list.value?.reload();
}

const variantColumns = computed(() => [
  { key: 'article', title: t('missingImages.column.article'), exportColumns: [{ key: 'article', title: t('missingImages.column.article') }, { key: 'variant', title: t('missingImages.column.variant') }] },
  { key: 'number', title: t('missingImages.column.number') },
  { key: 'manufacturer', title: t('missingImages.column.manufacturer') },
  { key: 'articleImage', title: t('missingImages.column.articleImage') },
  { key: 'othersHaveImage', title: t('missingImages.column.othersHaveImage') },
]);
const variantFilters = computed(() => [
  { key: 'othersHaveImage', title: t('missingImages.column.othersHaveImage') },
  { key: 'articleImage', title: t('missingImages.filter.articleImage') },
  { key: 'manufacturerId', title: t('missingImages.column.manufacturer'), entity: 'manufacturer' },
]);
const originalColumns = computed(() => [
  { key: 'article', title: t('missingImages.column.article') },
  { key: 'number', title: t('missingImages.column.number') },
  { key: 'path', title: t('missingImages.column.path') },
  { key: 'reason', title: t('missingImages.column.reason') },
  { key: 'cover', title: t('missingImages.column.cover') },
  { key: 'active', title: t('missingImages.column.active') },
]);
const originalFilters = computed(() => [
  { key: 'active', title: t('missingImages.column.active') },
  { key: 'cover', title: t('missingImages.column.cover') },
]);

function variant(item: Record<string, unknown>): VariantWithoutImage {
  return item as unknown as VariantWithoutImage;
}
function image(item: Record<string, unknown>): ImageWithoutFile {
  return item as unknown as ImageWithoutFile;
}
function articleLink(id: number): { name: string; params: { id: string } } {
  return { name: 'article', params: { id: String(id) } };
}
</script>

<template>
  <PageHeader :title="t('missingImages.title')" :subtitle="t('missingImages.intro')" />
  <v-alert v-if="error" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ error }}
    <v-btn size="small" variant="text" @click="load">{{ t('missingImages.retry') }}</v-btn>
  </v-alert>
  <v-tabs :model-value="tab" class="mb-4" show-arrows :aria-label="t('missingImages.title')" @update:model-value="select">
    <v-tab v-for="name in TABS" :key="name" :value="name">{{ t(`missingImages.tab.${name}`) }}</v-tab>
  </v-tabs>

  <template v-if="tab === 'variants'">
    <p class="mb-4">{{ t('missingImages.variantsText') }}</p>
    <ResourceList
      resource="/missing-images/variants"
      item-key="id"
      url-state=""
      :columns="variantColumns"
      :filters="variantFilters"
      :search-label="t('missingImages.search')"
      :empty-text="t('missingImages.emptyVariants')"
      column-chooser
      exportable
    >
      <template #item.article="{ item }">
        <router-link :to="articleLink(variant(item).articleId)">{{ variant(item).article }}</router-link>
        <span v-if="variant(item).variant" class="d-block text-body-2 text-medium-emphasis">{{ variant(item).variant }}</span>
      </template>
      <template #item.articleImage="{ item }">{{ t(variant(item).articleImage ? 'missingImages.shown.article' : 'missingImages.shown.none') }}</template>
      <template #item.othersHaveImage="{ item }">{{ t(variant(item).othersHaveImage ? 'missingImages.yes' : 'missingImages.no') }}</template>
    </ResourceList>
  </template>

  <template v-else>
    <p class="mb-4">{{ t('missingImages.originalsText') }}</p>
    <template v-if="entry">
      <RunCard v-if="session.can('performance', 'read')" kind="image-files" :entry="entry" class="mb-4" @changed="changed" />
      <v-alert v-else type="info" variant="tonal" class="mb-4">{{ entry.lastUpdate === null ? t('missingImages.neverSearched') : t('missingImages.searched', { date: formatDateTime(entry.lastUpdate, locale) }) }}</v-alert>
    </template>
    <ResourceList
      ref="list"
      resource="/missing-images/originals"
      item-key="id"
      url-state=""
      :columns="originalColumns"
      :filters="originalFilters"
      :search-label="t('missingImages.searchOriginals')"
      :empty-text="t(entry !== null && entry.lastUpdate === null ? 'missingImages.neverSearched' : 'missingImages.emptyOriginals')"
      column-chooser
      exportable
    >
      <template #item.article="{ item }"><router-link :to="articleLink(image(item).articleId)">{{ image(item).article }}</router-link></template>
      <template #item.path="{ item }"><span class="path">{{ image(item).path ?? t('missingImages.noPath') }}</span></template>
      <template #item.reason="{ item }">{{ t(`missingImages.reason.${image(item).reason}`) }}</template>
      <template #item.cover="{ item }">{{ t(image(item).cover ? 'missingImages.yes' : 'missingImages.no') }}</template>
      <template #item.active="{ item }">{{ t(image(item).active ? 'missingImages.yes' : 'missingImages.no') }}</template>
    </ResourceList>
  </template>
</template>

<style scoped>
.path {
  overflow-wrap: anywhere;
}
</style>
