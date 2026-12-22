<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { ReviewsData } from '../../../api/types/dashboard';
import { formatDate, formatNumber } from '../../../format';

defineProps<{ data: ReviewsData }>();
const { t, locale } = useI18n();
</script>

<template>
  <p v-if="data.reviews.length === 0" class="my-0">{{ t('dashboard.reviews.empty') }}</p>
  <template v-else>
    <ul class="reviews my-0">
      <li v-for="review in data.reviews" :key="review.id" class="mb-2">
        <span class="font-weight-medium">{{ review.headline || review.article }}</span>
        <p class="text-body-2 text-medium-emphasis my-0">
          {{ t('dashboard.reviews.line', { article: review.article, points: formatNumber(review.points, undefined, locale), author: review.author || '–', date: formatDate(review.date, locale) }) }}
        </p>
      </li>
    </ul>
    <p v-if="data.total > data.reviews.length" class="text-caption text-medium-emphasis my-0">
      {{ t('dashboard.reviews.more', { shown: data.reviews.length, total: formatNumber(data.total, 0, locale) }) }}
    </p>
  </template>
</template>

<style scoped>
.reviews {
  list-style: none;
  padding: 0;
}
</style>
