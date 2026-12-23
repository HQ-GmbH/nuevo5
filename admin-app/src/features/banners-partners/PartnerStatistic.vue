<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Turnover and commission of a partner: totals, chart by month or week and the orders with export
// (docs/backend/banners-partners.md).
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { PartnerInterval, PartnerOrder, PartnerStatistic } from '../../api/types/banners-partners';
import DataChart from '../../components/DataChart.vue';
import DateRange from '../../components/DateRange.vue';
import ResourceList from '../../components/ResourceList.vue';
import { problemKey } from '../../composables/useSave';
import { formatMoney, formatNumber, formatPercent, nextDay } from '../../format';
import type { DateRangeValue } from '../../lists';
import { useSessionStore } from '../../stores/session';
import { lastYear, stepCategories } from './partners';

const props = defineProps<{ partnerId: number }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const range = ref<DateRangeValue>(lastYear());
const interval = ref<PartnerInterval>('month');
const data = ref<PartnerStatistic | null>(null);
const error = ref<string | null>(null);

watch([() => props.partnerId, range, interval], async () => {
  const state = (): string => JSON.stringify([props.partnerId, range.value, interval.value]);
  const asked = state();
  const query = new URLSearchParams([...Object.entries(range.value).filter((entry): entry is [string, string] => entry[1] !== null), ['interval', interval.value]]);
  try {
    const answer = await session.api().get<PartnerStatistic>(`/partners/${props.partnerId}/statistic?${query}`);
    if (asked === state()) {
      data.value = answer;
      error.value = null;
    }
  } catch (problem) {
    if (!(problem instanceof ApiError)) {
      throw problem;
    }
    if (asked === state()) {
      error.value = t(problem.status === 400 ? 'partners.statistic.range' : problemKey(problem.problem));
    }
  }
}, { immediate: true, deep: true });

const money = (value: number): string => formatMoney(value, data.value?.currency ?? null, locale.value);
const totals = computed(() => (data.value === null ? [] : [
  { key: 'orders', label: t('partners.statistic.orders'), value: formatNumber(data.value.orders, 0, locale.value) },
  { key: 'turnover', label: t('partners.statistic.turnover'), value: money(data.value.turnover) },
  { key: 'commission', label: t('partners.statistic.commission', { percent: formatPercent(data.value.percent, locale.value) }), value: money(data.value.commission) },
]));
const categories = computed(() => stepCategories(data.value?.steps ?? [], data.value?.interval ?? 'month', locale.value, (day) => t('partners.statistic.weekOf', { day })));

// The same period as the chart
const operatorFilters = computed(() => ({
  orderTime: { gte: range.value.from, lt: range.value.to === null ? null : nextDay(range.value.to) },
}));
const columns = computed(() => [
  { key: 'orderTime', title: t('partners.order.time'), format: 'datetime' as const },
  { key: 'number', title: t('partners.order.number') },
  { key: 'netAmount', title: t('partners.statistic.turnover'), format: 'money' as const, currencyKey: 'currency', exportColumns: [{ key: 'netAmount', title: t('partners.statistic.turnover') }] },
  { key: 'commission', title: t('partners.order.commission'), format: 'money' as const, currencyKey: 'currency', exportColumns: [{ key: 'commission', title: t('partners.order.commission') }, { key: 'currency', title: t('partners.column.currency') }] },
  { key: 'orderStatus', title: t('partners.order.status') },
  { key: 'customer', title: t('partners.order.customer'), exportColumns: [{ key: 'customerNumber', title: t('partners.order.customerNumber') }, { key: 'customer', title: t('partners.order.customer') }] },
]);

function row(item: Record<string, unknown>): PartnerOrder {
  return item as unknown as PartnerOrder;
}
</script>

<template>
  <v-card tag="section" class="mb-4">
    <v-card-title tag="h2">{{ t('partners.statistic.title') }}</v-card-title>
    <v-card-text>
      <div class="d-flex flex-wrap ga-4 mb-3">
        <DateRange v-model="range" :presets="['month', 'lastMonth', 'year', 'lastYear']" :clearable="false" compact />
        <v-select v-model="interval" density="compact" hide-details class="interval" :label="t('partners.statistic.interval')" :items="[{ value: 'month', title: t('partners.statistic.month') }, { value: 'week', title: t('partners.statistic.week') }]" />
      </div>
      <v-alert v-if="error" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
      <template v-if="data">
        <dl class="totals mb-4" aria-live="polite">
          <div v-for="total in totals" :key="total.key">
            <dt class="text-body-2 text-medium-emphasis">{{ total.label }}</dt>
            <dd class="total">{{ total.value }}</dd>
          </div>
        </dl>
        <DataChart
          :title="t('partners.statistic.chart')"
          type="lines"
          :categories="categories"
          :category-title="t(data.interval === 'week' ? 'partners.statistic.week' : 'partners.statistic.month')"
          :series="[
            { key: 'turnover', name: t('partners.statistic.turnover'), values: data.steps.map((step) => step.turnover) },
            { key: 'commission', name: t('partners.order.commission'), values: data.steps.map((step) => step.commission) },
          ]"
          :details="[{ key: 'orders', name: t('partners.statistic.orders'), values: data.steps.map((step) => String(step.orders)) }]"
          :format="money"
        />
      </template>
      <p class="text-body-2 text-medium-emphasis mt-3 mb-0">{{ t('partners.statistic.basis') }} {{ t('partners.statistic.rate') }}</p>
    </v-card-text>
  </v-card>

  <v-card tag="section" class="mb-4">
    <v-card-title tag="h2">{{ t('partners.order.title') }}</v-card-title>
    <v-card-text>
      <ResourceList
        :key="partnerId"
        :resource="`/partners/${partnerId}/orders`"
        item-key="id"
        :columns="columns"
        :operator-filters="operatorFilters"
        :search-label="t('partners.order.number')"
        :empty-text="t('partners.order.empty')"
        exportable
      >
        <template #item.number="{ item }">
          <router-link v-if="session.can('order', 'read')" :to="{ name: 'order', params: { id: String(row(item).id) } }" class="row-link">{{ row(item).number }}</router-link>
          <template v-else>{{ row(item).number }}</template>
        </template>
        <template #item.customer="{ item }">
          <template v-if="row(item).customerId !== null">
            <router-link v-if="session.can('customer', 'detail')" :to="{ name: 'customer', params: { id: String(row(item).customerId) } }" class="row-link">{{ row(item).customer || row(item).customerNumber }}</router-link>
            <template v-else>{{ row(item).customer || row(item).customerNumber }}</template>
          </template>
        </template>
      </ResourceList>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.interval {
  flex: 0 1 200px;
}
.totals {
  display: flex;
  flex-wrap: wrap;
  gap: 16px 32px;
}
.total {
  margin: 0;
  font-weight: 600;
}
</style>
