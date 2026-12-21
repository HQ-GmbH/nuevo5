<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Search terms of the visitors as a generic list (C2b) with shop filter. The terms are visitor input: text only.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ResourceList from '../../components/ResourceList.vue';
import { formatScore, SEARCH_API, type SearchOptions, type SearchStatistic } from './enterpriseSearch';
import { formatDateTime } from '../integration-tokens/integrationTokens';

const props = defineProps<{ options: SearchOptions }>();
const { t, locale } = useI18n();

const shopId = ref<number | null>(null);
const columns = computed(() => [
  { key: 'searchTerm', title: t('hqSearch.statistics.searchTerm') },
  { key: 'shopId', title: t('hqSearch.statistics.shop') },
  { key: 'searchesCount', title: t('hqSearch.statistics.searchesCount'), align: 'end' as const },
  { key: 'resultsCount', title: t('hqSearch.statistics.resultsCount'), align: 'end' as const },
  { key: 'avgScore', title: t('hqSearch.statistics.avgScore'), align: 'end' as const },
  { key: 'maxScore', title: t('hqSearch.statistics.maxScore'), align: 'end' as const },
  { key: 'suggestions', title: t('hqSearch.statistics.suggestions'), align: 'end' as const },
  { key: 'firstSearchDate', title: t('hqSearch.statistics.firstSearchDate') },
  { key: 'lastSearchDate', title: t('hqSearch.statistics.lastSearchDate') },
]);
const booleanFilters = computed(() => [{ key: 'noResults', title: t('hqSearch.statistics.noResults') }]);
const shopItems = computed(() => [{ title: t('hqSearch.allShops'), value: null as number | null }, ...props.options.shops.map((shop) => ({ title: shop.name, value: shop.id as number | null }))]);
type OperatorFilters = Record<string, Record<string, string | number | null>>;
const operatorFilters = computed((): OperatorFilters => {
  const result: OperatorFilters = {};
  if (shopId.value !== null) {
    result.shopId = { eq: shopId.value };
  }
  return result;
});

function row(item: Record<string, unknown>): SearchStatistic {
  return item as unknown as SearchStatistic;
}
</script>

<template>
  <div>
    <p class="mb-2">{{ t('hqSearch.statistics.intro') }}</p>
    <div class="d-flex flex-wrap align-center ga-4 mb-2">
      <v-select v-model="shopId" :items="shopItems" :label="t('hqSearch.shop')" hide-details class="shop" />
    </div>
    <ResourceList :resource="`${SEARCH_API}/statistics`" item-key="id" :columns="columns" :boolean-filters="booleanFilters" :operator-filters="operatorFilters">
      <template #item.shopId="{ item }">{{ row(item).shopName ?? row(item).shopId }}</template>
      <template #item.avgScore="{ item }">{{ formatScore(row(item).avgScore, locale) }}</template>
      <template #item.maxScore="{ item }">{{ formatScore(row(item).maxScore, locale) }}</template>
      <template #item.firstSearchDate="{ item }">{{ row(item).firstSearchDate ? formatDateTime(row(item).firstSearchDate, locale) : '' }}</template>
      <template #item.lastSearchDate="{ item }">{{ row(item).lastSearchDate ? formatDateTime(row(item).lastSearchDate, locale) : '' }}</template>
    </ResourceList>
  </div>
</template>

<style scoped>
.shop {
  min-width: 220px;
  max-width: 360px;
}
</style>
