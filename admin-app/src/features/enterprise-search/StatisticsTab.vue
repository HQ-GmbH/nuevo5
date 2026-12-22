<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Search terms of the visitors as a generic list (C2b), one row per shop and term. The terms are visitor input: text only.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import ResourceList from '../../components/ResourceList.vue';
import { formatScore, SEARCH_API, type SearchOptions, type SearchStatistic } from './enterpriseSearch';
import { formatDateTime } from '../integration-tokens/integrationTokens';

const props = defineProps<{ options: SearchOptions }>();
const { t, locale } = useI18n();

const columns = computed(() => [
  { key: 'searchTerm', title: t('hqSearch.statistics.searchTerm') },
  { key: 'shopName', title: t('hqSearch.statistics.shop'), exportColumns: [{ key: 'shopId', title: t('hqSearch.statistics.shopId') }, { key: 'shopName', title: t('hqSearch.statistics.shop') }] },
  { key: 'searchesCount', title: t('hqSearch.statistics.searchesCount'), align: 'end' as const },
  { key: 'resultsCount', title: t('hqSearch.statistics.resultsCount'), align: 'end' as const },
  { key: 'avgScore', title: t('hqSearch.statistics.avgScore'), align: 'end' as const },
  { key: 'maxScore', title: t('hqSearch.statistics.maxScore'), align: 'end' as const },
  { key: 'suggestions', title: t('hqSearch.statistics.suggestions'), align: 'end' as const },
  { key: 'firstSearchDate', title: t('hqSearch.statistics.firstSearchDate') },
  { key: 'lastSearchDate', title: t('hqSearch.statistics.lastSearchDate') },
]);
const filters = computed(() => [
  { key: 'noResults', title: t('hqSearch.statistics.noResults'), type: 'boolean' as const },
  { key: 'shopId', title: t('hqSearch.shop'), type: 'select' as const, options: props.options.shops.map((shop) => ({ value: shop.id, label: shop.name })) },
  { key: 'lastSearchDate', title: t('hqSearch.statistics.lastSearchDate'), type: 'date-range' as const },
]);

function row(item: Record<string, unknown>): SearchStatistic {
  return item as unknown as SearchStatistic;
}
function shopText(item: SearchStatistic): string {
  return item.shopName ?? t('hqSearch.statistics.deletedShop', { id: item.shopId });
}
</script>

<template>
  <div>
    <p class="mb-2">{{ t('hqSearch.statistics.intro') }}</p>
    <ResourceList :resource="`${SEARCH_API}/statistics`" item-key="id" :columns="columns" :filters="filters" :empty-text="t('hqSearch.statistics.empty')" exportable>
      <template #item.shopName="{ item }">{{ shopText(row(item)) }}</template>
      <template #item.avgScore="{ item }">{{ formatScore(row(item).avgScore, locale) }}</template>
      <template #item.maxScore="{ item }">{{ formatScore(row(item).maxScore, locale) }}</template>
      <template #item.firstSearchDate="{ item }">{{ row(item).firstSearchDate ? formatDateTime(row(item).firstSearchDate, locale) : '' }}</template>
      <template #item.lastSearchDate="{ item }">{{ row(item).lastSearchDate ? formatDateTime(row(item).lastSearchDate, locale) : '' }}</template>
    </ResourceList>
  </div>
</template>
