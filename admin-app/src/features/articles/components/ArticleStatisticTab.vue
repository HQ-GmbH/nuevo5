<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Sales of an article per month (C3c11), as the tab "Statistik" of the Ext JS article module: range, gross or net,
// columns with table view (components/DataChart.vue).
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import type { ArticleStatistic } from '../articleEsd';
import { formatAmount, monthCategories } from '../../customers/customers';
import { useSessionStore } from '../../../stores/session';
import DataChart from '../../../components/DataChart.vue';

const props = defineProps<{ articleId: number }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const statistic = ref<ArticleStatistic | null>(null);
const from = ref('');
const to = ref('');
const measure = ref<'gross' | 'net'>('gross');
const loading = ref(false);
const error = ref<string | null>(null);

const currency = computed(() => statistic.value?.currency.symbol || statistic.value?.currency.name || '');
const amountTitle = computed(() => t(measure.value === 'gross' ? 'articleStatistic.amountGross' : 'articleStatistic.amountNet', { currency: currency.value }));
const total = computed(() => {
  const sum = statistic.value?.total;
  if (!sum) {
    return '';
  }
  return t('articleStatistic.total', {
    gross: `${formatAmount(sum.gross, locale.value)} ${currency.value}`.trim(),
    net: `${formatAmount(sum.net, locale.value)} ${currency.value}`.trim(),
    quantity: sum.quantity,
    orders: sum.orders,
  });
});

async function load(): Promise<void> {
  const query = new URLSearchParams();
  if (from.value) query.set('from', from.value);
  if (to.value) query.set('to', to.value);
  loading.value = true;
  try {
    statistic.value = await session.api().get<ArticleStatistic>(`/articles/${props.articleId}/statistic?${query}`);
    from.value = statistic.value.from;
    to.value = statistic.value.to;
    error.value = null;
  } catch (failure) {
    error.value = failure instanceof ApiError && failure.problem.status === 400 ? t('articleStatistic.invalidRange') : t('articleStatistic.loadFailed');
  } finally {
    loading.value = false;
  }
}

onMounted(load);
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('articleStatistic.title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">{{ t('articleStatistic.intro') }}</p>
      <div class="d-flex flex-wrap ga-3 align-center mb-2">
        <v-text-field v-model="from" type="date" :label="t('articleStatistic.from')" density="compact" hide-details class="date" />
        <v-text-field v-model="to" type="date" :label="t('articleStatistic.to')" density="compact" hide-details class="date" />
        <v-btn variant="tonal" :loading="loading" @click="load">{{ t('articleStatistic.apply') }}</v-btn>
        <v-btn-toggle v-model="measure" mandatory density="compact" variant="outlined" :aria-label="t('articleStatistic.measure')">
          <v-btn value="gross">{{ t('articleStatistic.gross') }}</v-btn>
          <v-btn value="net">{{ t('articleStatistic.net') }}</v-btn>
        </v-btn-toggle>
      </div>
      <v-alert v-if="error" type="warning" variant="tonal" density="compact" class="mb-2" role="status">{{ error }}</v-alert>
      <template v-if="statistic">
        <h3>{{ amountTitle }}</h3>
        <DataChart
          :title="t(measure === 'gross' ? 'articleStatistic.chartGross' : 'articleStatistic.chartNet')"
          :categories="monthCategories(statistic.months, locale)"
          :category-title="t('orders.month')"
          :series="[{ key: measure, name: amountTitle, values: statistic.months.map((month) => month[measure]) }]"
          :details="[{ key: 'quantity', name: t('articleStatistic.quantity'), values: statistic.months.map((month) => String(month.quantity)) }]"
          :format="(value: number) => formatAmount(value, locale)"
        />
        <p class="text-body-2 mt-2" aria-live="polite">{{ total }}</p>
      </template>
      <v-progress-linear v-else-if="loading" indeterminate :aria-label="t('articleStatistic.title')" />
      <p class="text-caption text-medium-emphasis mt-2">{{ t('articleStatistic.note') }}</p>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.date {
  max-width: 180px;
}
</style>
