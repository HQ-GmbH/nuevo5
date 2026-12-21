<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Orders of a customer (C3a4), as the tab "Orders" of the customer window of the Ext JS backend: sales per month
// for a range, list with search, sorting and paging; an order opens in the order module of the classic backend.
import { mdiOpenInApp } from '@mdi/js';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CustomerOrder, CustomerSalesChart } from '../../api/types/customers';
import { formatAmount, formatMoney, monthCategories } from './customers';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import DataChart from '../../components/DataChart.vue';

const props = defineProps<{ customerId: number }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const forbidden = ref(false);
const message = ref<string | null>(null);

// chart
const chart = ref<CustomerSalesChart | null>(null);
const from = ref('');
const to = ref('');
const chartError = ref<string | null>(null);

// list
const items = ref<CustomerOrder[]>([]);
const total = ref(0);
const loading = ref(false);
const search = ref('');
const options = ref({ page: 1, itemsPerPage: 10, sortBy: [{ key: 'orderTime', order: 'desc' as 'asc' | 'desc' }] });

const orderModule = computed(() => findMenuItemByController(session.menu, 'Order'));
const headers = computed(() => [
  { title: t('orders.orderTime'), key: 'orderTime' },
  { title: t('orders.number'), key: 'number' },
  { title: t('orders.payment'), key: 'payment', sortable: false },
  { title: t('orders.dispatch'), key: 'dispatch', sortable: false },
  { title: t('orders.orderStatus'), key: 'orderStatus' },
  { title: t('orders.paymentStatus'), key: 'paymentStatus' },
  { title: t('orders.amount'), key: 'invoiceAmount', align: 'end' as const },
  ...(orderModule.value ? [{ title: '', key: 'actions', sortable: false, align: 'end' as const }] : []),
]);

function problemText(error: unknown): string {
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

async function loadChart(): Promise<void> {
  const query = new URLSearchParams();
  if (from.value) query.set('from', from.value);
  if (to.value) query.set('to', to.value);
  try {
    chart.value = await session.api().get<CustomerSalesChart>(`/customers/${props.customerId}/orders/chart?${query}`);
    chartError.value = null;
    from.value = chart.value.from;
    to.value = chart.value.to;
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 403) {
      forbidden.value = true;
      return;
    }
    chartError.value = error instanceof ApiError && error.problem.status === 400 ? t('orders.invalidRange') : problemText(error);
  }
}

async function loadList(): Promise<void> {
  const sort = options.value.sortBy[0];
  const query = new URLSearchParams({
    page: String(options.value.page),
    limit: String(options.value.itemsPerPage),
    sort: sort ? `${sort.order === 'desc' ? '-' : ''}${sort.key}` : '-orderTime',
  });
  if (search.value.trim() !== '') {
    query.set('search', search.value.trim());
  }
  loading.value = true;
  try {
    const list = await session.api().get<{ items: CustomerOrder[]; total: number }>(`/customers/${props.customerId}/orders?${query}`);
    items.value = list.items;
    total.value = list.total;
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 403) {
      forbidden.value = true;
    } else {
      message.value = problemText(error);
    }
  } finally {
    loading.value = false;
  }
}

function update(next: { page: number; itemsPerPage: number; sortBy: { key: string; order: 'asc' | 'desc' }[] }): void {
  options.value = { page: next.page, itemsPerPage: next.itemsPerPage, sortBy: next.sortBy.length > 0 ? next.sortBy : options.value.sortBy };
  void loadList();
}

let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
  clearTimeout(timer);
  timer = setTimeout(() => {
    options.value = { ...options.value, page: 1 };
    void loadList();
  }, 400);
});
onBeforeUnmount(() => clearTimeout(timer));

function formatTime(value: string | null): string {
  if (value === null) {
    return '';
  }
  const date = new Date(value.replace(' ', 'T'));
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

// the list loads through update:options, which the table emits when it is mounted
onMounted(() => void loadChart());
</script>

<template>
  <v-card>
    <v-card-title>{{ t('orders.title') }}</v-card-title>
    <v-card-text>
      <v-alert v-if="forbidden" type="info" variant="tonal" density="compact">{{ t('orders.forbidden') }}</v-alert>
      <template v-else>
        <div class="d-flex flex-wrap ga-3 align-center mb-2">
          <h3 class="text-subtitle-1 mr-auto">{{ t('orders.sales') }}</h3>
          <v-text-field v-model="from" type="date" :label="t('orders.from')" density="compact" hide-details class="date" />
          <v-text-field v-model="to" type="date" :label="t('orders.to')" density="compact" hide-details class="date" />
          <v-btn variant="tonal" @click="loadChart">{{ t('orders.apply') }}</v-btn>
        </div>
        <v-alert v-if="chartError" type="warning" variant="tonal" density="compact" class="mb-2">{{ chartError }}</v-alert>
        <DataChart
          v-if="chart"
          :title="t('orders.sales')"
          :categories="monthCategories(chart.months, locale)"
          :category-title="t('orders.month')"
          :series="[{ key: 'amount', name: t('orders.amount'), values: chart.months.map((month) => month.amount) }]"
          :details="[{ key: 'count', name: t('orders.orders'), values: chart.months.map((month) => String(month.count)) }]"
          :format="(value: number) => formatAmount(value, locale)"
        />
        <p class="text-caption text-medium-emphasis mb-4">{{ t('orders.amountNote') }}</p>

        <v-alert v-if="message" type="warning" variant="tonal" density="compact" class="mb-2">{{ message }}</v-alert>
        <v-text-field
          v-model="search"
          :label="t('orders.search')"
          density="compact"
          hide-details
          clearable
          class="search mb-2"
        />
        <v-data-table-server
          :headers="headers"
          :items="items"
          :items-length="total"
          :loading="loading"
          :page="options.page"
          :items-per-page="options.itemsPerPage"
          :sort-by="options.sortBy"
          :items-per-page-options="[10, 25, 50, 100]"
          item-value="id"
          density="compact"
          :no-data-text="t('orders.none')"
          @update:options="update"
        >
          <template #[`item.orderTime`]="{ item }">{{ formatTime(item.orderTime) }}</template>
          <template #[`item.payment`]="{ item }">{{ item.payment?.name ?? '' }}</template>
          <template #[`item.dispatch`]="{ item }">{{ item.dispatch?.name ?? '' }}</template>
          <template #[`item.orderStatus`]="{ item }">{{ item.orderStatus.name }}</template>
          <template #[`item.paymentStatus`]="{ item }">{{ item.paymentStatus.name }}</template>
          <template #[`item.invoiceAmount`]="{ item }">{{ formatMoney(item.invoiceAmount, item.currency, locale) }}</template>
          <template #[`item.actions`]="{ item }">
            <v-btn
              v-if="orderModule"
              :to="{ name: 'legacy', params: { id: String(orderModule.id) }, query: { record: String(item.id) } }"
              :icon="mdiOpenInApp"
              :aria-label="t('orders.open', { number: item.number })"
              :title="t('orders.open', { number: item.number })"
              variant="text"
              size="small"
            />
          </template>
        </v-data-table-server>
      </template>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.date {
  max-width: 180px;
}
.search {
  max-width: 320px;
}
</style>
