<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// First articles of a shop in the order of the criteria, saved or not.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PreviewArticles as Articles, Sorting, SortingFormOptions } from '../../../api/types/search-settings';
import { removedUnsupported, type SortingEdit } from '../searchSettings';
import { useSearchPreview } from '../useSearchPreview';
import PreviewArticles from './PreviewArticles.vue';
import PreviewContext from './PreviewContext.vue';
import PreviewMessage from './PreviewMessage.vue';

const props = defineProps<{ sorting: Sorting | null; edit: SortingEdit; original: SortingEdit; options: SortingFormOptions }>();
const { t } = useI18n();
const shopId = ref<number | null>(null);
const currencyId = ref<number | null>(null);
const customerGroupKey = ref<string | null>(null);
const term = ref('');

const byRelevance = computed(() => props.edit.criteria.some((criterion) => criterion.type === 'searchRanking'));
const { result, state, loading, load } = useSearchPreview<Articles>('/search-sortings/preview', () => (shopId.value === null || props.edit.criteria.length === 0
  ? null
  : {
      ...(props.sorting ? { id: props.sorting.id, removeUnsupported: removedUnsupported(props.original.criteria, props.edit.criteria) } : {}),
      criteria: props.edit.criteria,
      shopId: shopId.value,
      currencyId: currencyId.value,
      customerGroupKey: customerGroupKey.value,
      ...(term.value.trim() !== '' ? { term: term.value.trim() } : {}),
    }));
</script>

<template>
  <p class="text-body-medium mt-0 mb-3">{{ t('searchSettings.sortingPreviewIntro') }}</p>
  <PreviewContext v-model:shop-id="shopId" v-model:currency-id="currencyId" v-model:customer-group-key="customerGroupKey" :options="options" />
  <v-text-field v-model="term" :label="t('searchSettings.term')" :hint="t('searchSettings.termHint')" persistent-hint maxlength="100" clearable class="mb-3" @click:clear="term = ''" />
  <v-alert v-if="byRelevance && !term.trim()" type="info" variant="tonal" density="compact" class="mb-2">{{ t('searchSettings.termNeeded') }}</v-alert>
  <PreviewMessage :state="state" :loading="loading" @retry="load">
    <PreviewArticles v-if="result" :articles="result" />
  </PreviewMessage>
</template>
