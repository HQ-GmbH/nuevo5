<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Articles with missing manufacturer details (GPSR, Art. 19 Regulation (EU) 2023/988; roadmap R4). Only reports.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { type GpsrArticle, type GpsrStatus, missingKeys } from './gpsr';
import { useSessionStore } from '../../stores/session';

const { t } = useI18n();
const session = useSessionStore();

const status = ref<GpsrStatus | null>(null);
const statusError = ref<string | null>(null);

const columns = computed(() => [
  { key: 'number', title: t('gpsr.number') },
  { key: 'name', title: t('gpsr.article') },
  { key: 'manufacturer', title: t('gpsr.manufacturer') },
  { key: 'missing', title: t('gpsr.missing') },
]);
const booleanFilters = computed(() => [
  { key: 'noManufacturer', title: t('gpsr.missingManufacturer') },
  { key: 'noAddress', title: t('gpsr.missingAddress') },
  { key: 'noEmail', title: t('gpsr.missingEmail') },
  { key: 'noResponsiblePerson', title: t('gpsr.missingResponsiblePerson') },
]);

function article(row: Record<string, unknown>): GpsrArticle {
  return row as unknown as GpsrArticle;
}

onMounted(async () => {
  try {
    status.value = await session.api().get<GpsrStatus>('/legal/gpsr/status');
  } catch (error) {
    statusError.value = error instanceof ApiError && error.problem.status === 403 ? t('gpsr.forbidden') : t('error.generic');
  }
});
</script>

<template>
  <PageHeader :title="t('gpsr.title')" :subtitle="t('gpsr.intro')" />
  <v-alert v-if="statusError" type="error" variant="tonal" class="mb-4" role="alert">{{ statusError }}</v-alert>
  <template v-else-if="status">
    <v-alert v-if="!status.active" type="info" variant="tonal" class="mb-4">{{ t('gpsr.inactive') }}</v-alert>
    <v-alert v-if="status.articles === 0" type="success" variant="tonal" class="mb-4">{{ t('gpsr.allComplete') }}</v-alert>
    <v-alert v-else type="warning" variant="tonal" class="mb-4">{{ t('gpsr.summary', { articles: status.articles, manufacturers: status.manufacturers }) }}</v-alert>
  </template>
  <ResourceList resource="/legal/gpsr/articles" item-key="id" :columns="columns" exportable :boolean-filters="booleanFilters">
    <template #item.missing="{ item }">
      <v-chip v-for="key in missingKeys(article(item).missing)" :key="key" size="small" color="warning" variant="tonal" class="mr-1">{{ t(key) }}</v-chip>
    </template>
    <template #item.manufacturer="{ item }">
      <router-link
        v-if="article(item).manufacturerId !== null && article(item).manufacturer !== null && session.can('supplier', 'read')"
        :to="{ name: 'manufacturer', params: { id: String(article(item).manufacturerId) } }"
      >{{ article(item).manufacturer }}</router-link>
      <template v-else>{{ article(item).manufacturer ?? t('gpsr.noManufacturer') }}</template>
    </template>
  </ResourceList>
</template>
