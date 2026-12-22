<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What is worth knowing about a category beside its form: place, search result, shopping worlds, further functions.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Category } from '../../api/types/categories';
import { formatDateTime, formatNumber } from '../../format';
import { type CategoryForm, searchPreview } from './categories';
import { useClassicCategories } from './classicCategories';

const props = defineProps<{
  /** null: a new category */
  category: Category | null;
  form: CategoryForm;
  /** Other modules add tabs: the hint to the classic module is not needed any more */
  extended: boolean;
}>();
const { t, locale } = useI18n();
const { classicTo, emotionsTo } = useClassicCategories();

const preview = computed(() => searchPreview(props.form, props.category?.links[0]?.url ?? null));
const number = (value: number): string => formatNumber(value, undefined, locale.value);
</script>

<template>
  <v-alert v-if="category && category.mainCategoryOf.length > 0" type="info" color="primary" variant="tonal" class="mb-4">
    {{ t('categories.mainOf', { shops: category.mainCategoryOf.map((shop) => shop.name).join(', ') }) }}
  </v-alert>

  <v-card v-if="category" variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.facts') }}</v-card-title>
    <v-card-text>
      <dl class="category-facts">
        <dt>{{ t('categories.subcategories') }}</dt>
        <dd>{{ number(category.childCount) }}<template v-if="category.descendantCount > category.childCount"> {{ t('categories.allBelow', { count: number(category.descendantCount) }) }}</template></dd>
        <dt>{{ t('categories.articles') }}</dt>
        <dd>{{ number(category.articleCount) }}</dd>
        <dt>{{ t('categories.changed') }}</dt>
        <dd>{{ formatDateTime(category.changed, locale) }}</dd>
        <dt>{{ t('categories.added') }}</dt>
        <dd>{{ formatDateTime(category.added, locale) }}</dd>
      </dl>
    </v-card-text>
  </v-card>

  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.preview.title') }}</v-card-title>
    <v-card-text>
      <div class="search-result">
        <p class="search-result__url text-body-2">{{ preview.url || t('categories.preview.noUrl') }}</p>
        <p class="search-result__title">{{ preview.title || t('categories.preview.noTitle') }}</p>
        <p class="text-body-2">{{ preview.description || t('categories.preview.noDescription') }}</p>
      </div>
      <p class="text-body-2 text-medium-emphasis mt-2">{{ t('categories.preview.hint') }}</p>
    </v-card-text>
  </v-card>

  <v-card v-if="category" variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.emotions.title') }}</v-card-title>
    <v-card-text>
      <p v-if="category.emotions.length === 0">{{ t('categories.emotions.none') }}</p>
      <template v-else>
        <p>{{ t('categories.emotions.text') }}</p>
        <ul class="ps-5 mt-2">
          <li v-for="emotion in category.emotions" :key="emotion.id">{{ emotion.name }}<span v-if="!emotion.active" class="text-medium-emphasis"> ({{ t('categories.inactive') }})</span></li>
        </ul>
      </template>
      <router-link v-if="emotionsTo" :to="emotionsTo" class="d-inline-block mt-2">{{ t('categories.emotions.open') }}</router-link>
    </v-card-text>
  </v-card>

  <v-card v-if="category && !extended" variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.further.title') }}</v-card-title>
    <v-card-text>
      <p>{{ t('categories.further.text') }}</p>
      <router-link v-if="classicTo" :to="classicTo" class="d-inline-block mt-2">{{ t('categories.further.open') }}</router-link>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.category-facts {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 4px 16px;
}
.category-facts dd {
  margin: 0;
}
.search-result {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
  padding: 12px;
  overflow-wrap: anywhere;
}
.search-result p {
  margin: 0;
}
.search-result__title {
  color: rgb(var(--v-theme-primary));
  font-size: 1.15rem;
}
</style>
