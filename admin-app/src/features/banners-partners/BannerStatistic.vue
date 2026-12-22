<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Views and clicks of a banner per day (docs/backend/banners-partners.md).
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { BannerStatistic } from '../../api/types/banners-partners';
import DataChart from '../../components/DataChart.vue';
import DateRange from '../../components/DateRange.vue';
import { problemKey } from '../../composables/useSave';
import { presetRange } from '../../dates';
import { formatDate, formatNumber } from '../../format';
import type { DateRangeValue } from '../../lists';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ bannerId: number }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const range = ref<DateRangeValue>(presetRange('30d'));
const data = ref<BannerStatistic | null>(null);
const error = ref<string | null>(null);
const number = (value: number): string => formatNumber(value, 0, locale.value);

watch([() => props.bannerId, range], async () => {
  const asked = JSON.stringify([props.bannerId, range.value]);
  const query = new URLSearchParams(Object.entries(range.value).filter((entry): entry is [string, string] => entry[1] !== null));
  try {
    const answer = await session.api().get<BannerStatistic>(`/banners/${props.bannerId}/statistic?${query}`);
    if (asked === JSON.stringify([props.bannerId, range.value])) {
      data.value = answer;
      error.value = null;
    }
  } catch (problem) {
    if (!(problem instanceof ApiError)) {
      throw problem;
    }
    if (asked === JSON.stringify([props.bannerId, range.value])) {
      error.value = t(problem.status === 400 ? 'banners.statistic.range' : problemKey(problem.problem));
    }
  }
}, { immediate: true, deep: true });
</script>

<template>
  <v-card tag="section" class="mb-4">
    <v-card-title tag="h2">{{ t('banners.statistic.title') }}</v-card-title>
    <v-card-text>
      <DateRange v-model="range" :presets="['7d', '30d', 'month', 'lastMonth', 'year']" :clearable="false" compact class="mb-3" />
      <v-alert v-if="error" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
      <template v-if="data">
        <p class="mb-3" role="status">{{ t('banners.statistic.total', { views: number(data.views), clicks: number(data.clicks) }) }}</p>
        <DataChart
          :title="t('banners.statistic.title')"
          type="lines"
          whole
          :categories="data.days.map(({ day }) => ({ key: day, label: formatDate(day, locale) }))"
          :category-title="t('banners.statistic.day')"
          :series="[
            { key: 'views', name: t('banners.column.views'), values: data.days.map((day) => day.views) },
            { key: 'clicks', name: t('banners.column.clicks'), values: data.days.map((day) => day.clicks) },
          ]"
          :format="number"
        />
        <p class="text-body-2 text-medium-emphasis mt-3 mb-0">{{ t('banners.statistic.note') }}</p>
      </template>
    </v-card-text>
  </v-card>
</template>
