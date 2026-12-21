<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Sales of an article per month (C3c11), as the tab "Statistik" of the Ext JS article module: range, gross or net,
// columns with the sales chart of C3a4 and its table view.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import { statisticChart, type ArticleStatistic } from '../articleEsd';
import { formatAmount, type SalesChartTexts } from '../../customers/customers';
import { useSessionStore } from '../../../stores/session';
import SalesChart from '../../../components/SalesChart.vue';

const props = defineProps<{ articleId: number }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const statistic = ref<ArticleStatistic | null>(null);
const from = ref('');
const to = ref('');
const measure = ref<'gross' | 'net'>('gross');
const asTable = ref(false);
const loading = ref(false);
const error = ref<string | null>(null);

const chart = computed(() => (statistic.value ? statisticChart(statistic.value, measure.value) : null));
const currency = computed(() => statistic.value?.currency.symbol || statistic.value?.currency.name || '');
const texts = computed<SalesChartTexts>(() => ({
  amount: t(measure.value === 'gross' ? 'articleStatistic.amountGross' : 'articleStatistic.amountNet', { currency: currency.value }),
  count: t('articleStatistic.quantity'),
  countText: (count: number) => t('articleStatistic.quantityText', { count }, count),
  chartLabel: (total: string) => t(measure.value === 'gross' ? 'articleStatistic.chartLabelGross' : 'articleStatistic.chartLabelNet', { total: `${total} ${currency.value}`.trim() }),
}));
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
  <v-card :title="t('articleStatistic.title')" class="mb-4">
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
        <v-switch v-model="asTable" :label="t('articleStatistic.asTable')" density="compact" hide-details color="primary" />
      </div>
      <v-alert v-if="error" type="warning" variant="tonal" density="compact" class="mb-2" role="status">{{ error }}</v-alert>
      <template v-if="chart">
        <h3 class="text-subtitle-1">{{ texts.amount }}</h3>
        <SalesChart :chart="chart" :table="asTable" :texts="texts" />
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
