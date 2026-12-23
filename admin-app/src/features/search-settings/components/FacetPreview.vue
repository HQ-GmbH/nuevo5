<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What visitors of a shop see for the filter, saved or not, across all articles of the shop.
import { mdiCheckboxBlankOutline, mdiRadioboxBlank, mdiStar } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Facet, FacetFormOptions, FacetPreview, FacetView, NewFacetType } from '../../../api/types/search-settings';
import { formatNumber } from '../../../format';
import { changedSettings, type FacetEdit, isEmptyView } from '../searchSettings';
import { useSearchPreview } from '../useSearchPreview';
import PreviewArticles from './PreviewArticles.vue';
import PreviewContext from './PreviewContext.vue';
import PreviewMessage from './PreviewMessage.vue';

const props = defineProps<{ facet: Facet | null; type: NewFacetType; edit: FacetEdit; original: FacetEdit; options: FacetFormOptions }>();
const { t, locale } = useI18n();
const shopId = ref<number | null>(null);
const currencyId = ref<number | null>(null);
const customerGroupKey = ref<string | null>(null);

const complete = computed(() => {
  const { settings } = props.edit;
  const type = props.facet?.type ?? props.type;

  return type === 'attribute'
    ? !!settings.field && !!settings.mode
    : type !== 'combined' || settings.streamId != null || (settings.conditions?.length ?? 0) + (settings.unsupportedConditions?.length ?? 0) > 0;
});
const { result, state, loading, load } = useSearchPreview<FacetPreview>('/search-facets/preview', () => {
  if (shopId.value === null || !complete.value) {
    return null;
  }
  // Texts that are still wrong must not stop the preview
  const { parameter: _, template: __, ...settings } = changedSettings(props.original.settings, props.edit.settings, props.facet === null);
  if (props.facet === null) {
    delete settings.unsupportedConditions;
  }

  return { ...(props.facet ? { id: props.facet.id } : { type: props.type }), settings, shopId: shopId.value, currencyId: currencyId.value, customerGroupKey: customerGroupKey.value };
});
const views = computed(() => (result.value?.facets ?? []).filter((view) => !isEmptyView(view)));

function number(value: number | null, view: FacetView): string {
  return value === null ? '' : `${formatNumber(value, view.digits, locale.value)} ${view.suffix}`.trim();
}
</script>

<template>
  <p class="text-body-medium mt-0 mb-3">{{ t('searchSettings.facetPreviewIntro') }}</p>
  <PreviewContext v-model:shop-id="shopId" v-model:currency-id="currencyId" v-model:customer-group-key="customerGroupKey" :options="options" />
  <PreviewMessage :state="state" :loading="loading" @retry="load">
    <template v-if="result">
      <v-alert v-if="!result.available" type="info" variant="tonal" density="compact">{{ t('searchSettings.previewUnavailable') }}</v-alert>
      <v-alert v-else-if="views.length === 0" type="info" variant="tonal" density="compact">{{ t('searchSettings.previewHidden') }}</v-alert>
      <div v-for="(view, index) in views" :key="index" class="facet mb-3">
        <template v-if="view.kind === 'checkbox'">
          <v-icon :icon="mdiCheckboxBlankOutline" size="20" aria-hidden="true" /> {{ view.label || t('searchSettings.noLabel') }}
        </template>
        <template v-else>
          <p class="font-weight-medium mt-0 mb-1">{{ view.label || t('searchSettings.noLabel') }}</p>
          <p v-if="view.kind === 'range'" class="my-0">
            {{ view.min !== null || view.max !== null ? t('searchSettings.range', { min: number(view.min, view), max: number(view.max, view) }) : t('searchSettings.range', { min: view.values[0] ?? '', max: view.values[1] ?? '' }) }}
          </p>
          <p v-else-if="view.kind === 'other'" class="my-0">{{ t('searchSettings.previewOther') }}</p>
          <!-- Long lists scroll, so the keyboard has to reach them -->
          <div v-else class="values" tabindex="0" role="region" :aria-label="view.label || t('searchSettings.noLabel')">
            <ul>
              <li v-for="(value, position) in view.values" :key="position">
                <v-icon :icon="view.kind === 'rating' ? mdiStar : view.kind === 'radio' ? mdiRadioboxBlank : mdiCheckboxBlankOutline" size="18" aria-hidden="true" />
                {{ view.kind === 'rating' ? t('searchSettings.stars', { count: value }) : value }}
              </li>
            </ul>
          </div>
          <p v-if="view.valueCount > view.values.length" class="text-body-medium text-medium-emphasis mt-1 mb-0">{{ t('searchSettings.moreValues', { count: formatNumber(view.valueCount - view.values.length, 0, locale) }) }}</p>
        </template>
      </div>
      <PreviewArticles v-if="result.articles" :articles="result.articles" />
    </template>
  </PreviewMessage>
</template>

<style scoped>
.facet {
  padding: 8px 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.values {
  max-height: 260px;
  overflow: auto;
}
.values ul {
  padding: 0;
  list-style: none;
}
</style>
