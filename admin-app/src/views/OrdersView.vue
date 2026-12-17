<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Orders (C3b1, preview): order list of the Ext JS order module with filter panel, search and sorting; the
// positions and documents of the chosen order below the list, and deleting it. Editing follows in C3b2 to C3b7,
// until then an order opens in the classic module. The classic module stays the default.
import { mdiFilterVariant, mdiOpenInApp } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { OrderDocument, OrderFilterOptions, OrderListItem, OrderPosition } from '../api/types';
import ResourceList from '../components/ResourceList.vue';
import { formatDate, formatMoney } from '../customers';
import ShellLayout from '../layouts/ShellLayout.vue';
import { findMenuItemByController } from '../legacy';
import { activeFilterCount, customerName, emptyOrderFilters, orderOperatorFilters, positionMode } from '../orders';
import { useSessionStore } from '../stores/session';

const { t, locale } = useI18n();
const session = useSessionStore();

const columns = computed(() => [
  { key: 'orderTime', title: t('orders.orderTime') },
  { key: 'number', title: t('orders.number') },
  { key: 'lastname', title: t('orderList.customer') },
  { key: 'invoiceAmount', title: t('orders.amount'), align: 'end' as const },
  { key: 'orderStatusId', title: t('orders.orderStatus') },
  { key: 'paymentStatusId', title: t('orders.paymentStatus') },
  { key: 'payment', title: t('orders.payment') },
  { key: 'dispatch', title: t('orders.dispatch') },
  { key: 'shop', title: t('orderList.shop') },
]);
const classicModule = computed(() => findMenuItemByController(session.menu, 'Order'));

// filters
const showFilters = ref(false);
const filterState = ref(emptyOrderFilters());
const applied = ref<Record<string, Record<string, string | number | null>>>({});
const filterCount = computed(() => activeFilterCount(filterState.value));
let filterTimer: ReturnType<typeof setTimeout> | undefined;
watch(filterState, () => {
  clearTimeout(filterTimer);
  filterTimer = setTimeout(() => (applied.value = orderOperatorFilters(filterState.value)), 300);
}, { deep: true });

const options = ref<OrderFilterOptions>({ orderStates: [], paymentStates: [], payments: [], dispatches: [], shops: [], countries: [], customerGroups: [], suppliers: [], partners: [] });
onMounted(async () => {
  try {
    options.value = await session.api().get<OrderFilterOptions>('/orders/filter-options');
  } catch {
    // the list shows its own error if the user may not read orders
  }
});
/** Inactive payment and dispatch methods stay selectable, as old orders use them, but are marked. */
const payments = computed(() => options.value.payments.map((item) => ({ ...item, title: item.active ? item.name : t('orderList.inactive', { name: item.name }) })));
const dispatches = computed(() => options.value.dispatches.map((item) => ({ ...item, title: item.active ? item.name : t('orderList.inactive', { name: item.name }) })));

// chosen order
const list = ref<{ reload: () => Promise<void> } | null>(null);
const current = ref<OrderListItem | null>(null);
const positions = ref<OrderPosition[]>([]);
const documents = ref<OrderDocument[]>([]);
const detailLoading = ref(false);
const detailError = ref<string | null>(null);
const message = ref<{ type: 'success' | 'warning'; text: string } | null>(null);
let detailRequest = 0;

async function choose(order: OrderListItem): Promise<void> {
  const request = ++detailRequest;
  current.value = order;
  positions.value = [];
  documents.value = [];
  detailError.value = null;
  detailLoading.value = true;
  try {
    const [positionList, documentList] = await Promise.all([
      session.api().get<{ items: OrderPosition[] }>(`/orders/${order.id}/positions`),
      session.api().get<{ items: OrderDocument[] }>(`/orders/${order.id}/documents`),
    ]);
    if (request === detailRequest) {
      positions.value = positionList.items;
      documents.value = documentList.items;
    }
  } catch (error) {
    if (request === detailRequest) {
      detailError.value = error instanceof ApiError && error.problem.status === 404 ? t('orderList.gone') : t('orderList.detailFailed');
    }
  } finally {
    if (request === detailRequest) {
      detailLoading.value = false;
    }
  }
}

const positionHeaders = computed(() => [
  { key: 'number', title: t('orderList.articleNumber'), sortable: false },
  { key: 'name', title: t('orderList.positionName'), sortable: false },
  { key: 'mode', title: t('orderList.mode'), sortable: false },
  { key: 'quantity', title: t('orderList.quantity'), sortable: false, align: 'end' as const },
  { key: 'price', title: t('orderList.price'), sortable: false, align: 'end' as const },
  { key: 'total', title: t('orderList.total'), sortable: false, align: 'end' as const },
  { key: 'taxRate', title: t('orderList.taxRate'), sortable: false, align: 'end' as const },
  { key: 'status', title: t('orderList.positionStatus'), sortable: false },
  { key: 'inStock', title: t('orderList.inStock'), sortable: false, align: 'end' as const },
]);
const documentHeaders = computed(() => [
  { key: 'date', title: t('orderList.documentDate'), sortable: false },
  { key: 'type', title: t('orderList.documentType'), sortable: false },
  { key: 'number', title: t('orderList.documentNumber'), sortable: false },
  { key: 'amount', title: t('orders.amount'), sortable: false, align: 'end' as const },
]);

// delete
const confirmDelete = ref(false);
const deleting = ref(false);
/** Number shown in the dialog, kept while it closes. */
const confirmNumber = ref('');

async function deleteCurrent(): Promise<void> {
  if (current.value === null) {
    return;
  }
  deleting.value = true;
  message.value = null;
  const number = current.value.number;
  try {
    await session.api().delete(`/orders/${current.value.id}`);
    message.value = { type: 'success', text: t('orderList.deleted', { number }) };
    current.value = null;
    await list.value?.reload();
  } catch (error) {
    message.value = {
      type: 'warning',
      text: error instanceof ApiError && error.problem.status === 403 ? t('orderList.deleteForbidden')
        : error instanceof ApiError && error.problem.status === 404 ? t('orderList.gone') : t('orderList.deleteFailed'),
    };
  } finally {
    deleting.value = false;
    confirmDelete.value = false;
  }
}

function order(row: Record<string, unknown>): OrderListItem {
  return row as unknown as OrderListItem;
}

function formatTime(value: string | null): string {
  if (value === null) {
    return '';
  }
  const date = new Date(value.replace(' ', 'T'));

  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

function formatNumber(value: number): string {
  return new Intl.NumberFormat(locale.value, { maximumFractionDigits: 2 }).format(value);
}
</script>

<template>
  <ShellLayout>
    <h1 class="text-h4 mb-2">{{ t('orderList.heading') }} <v-chip size="small" color="primary" variant="tonal">{{ t('customers.preview') }}</v-chip></h1>
    <p class="mb-4">
      {{ t('orderList.intro') }}
      <router-link v-if="classicModule" :to="{ name: 'legacy', params: { id: String(classicModule.id) } }">{{ t('orderList.classic') }}</router-link>
    </p>

    <div class="d-flex flex-wrap ga-2 mb-2">
      <v-btn :prepend-icon="mdiFilterVariant" variant="tonal" :aria-expanded="showFilters" aria-controls="order-filters" @click="showFilters = !showFilters">
        {{ filterCount > 0 ? t('orderList.filtersActive', { count: filterCount }) : t('customers.filters') }}
      </v-btn>
      <v-btn v-if="showFilters || filterCount > 0" variant="text" @click="filterState = emptyOrderFilters()">{{ t('customers.resetFilters') }}</v-btn>
    </div>

    <v-card v-show="showFilters" id="order-filters" variant="outlined" class="pa-4 mb-4">
      <div class="filter-grid">
        <v-text-field v-model="filterState.from" type="date" :label="t('orderList.from')" hide-details />
        <v-text-field v-model="filterState.to" type="date" :label="t('orderList.to')" hide-details />
        <v-select v-model="filterState.orderStatusId" :items="options.orderStates" item-title="name" item-value="id" :label="t('orders.orderStatus')" hide-details clearable />
        <v-select v-model="filterState.paymentStatusId" :items="options.paymentStates" item-title="name" item-value="id" :label="t('orders.paymentStatus')" hide-details clearable />
        <v-select v-model="filterState.paymentId" :items="payments" item-title="title" item-value="id" :label="t('orders.payment')" hide-details clearable />
        <v-select v-model="filterState.dispatchId" :items="dispatches" item-title="title" item-value="id" :label="t('orders.dispatch')" hide-details clearable />
        <v-select v-model="filterState.shopId" :items="options.shops" item-title="name" item-value="id" :label="t('orderList.shop')" hide-details clearable />
        <v-select v-model="filterState.customerGroupKey" :items="options.customerGroups" item-title="name" item-value="key" :label="t('customers.customerGroup')" hide-details clearable />
        <v-autocomplete v-model="filterState.billingCountryId" :items="options.countries" item-title="name" item-value="id" :label="t('orderList.billingCountry')" hide-details clearable />
        <v-autocomplete v-model="filterState.shippingCountryId" :items="options.countries" item-title="name" item-value="id" :label="t('orderList.shippingCountry')" hide-details clearable />
        <v-autocomplete v-model="filterState.supplierId" :items="options.suppliers" item-title="name" item-value="id" :label="t('orderList.supplier')" hide-details clearable />
        <v-select v-model="filterState.partnerId" :items="options.partners" item-title="name" item-value="id" :label="t('orderList.partner')" :disabled="options.partners.length === 0" hide-details clearable />
        <v-text-field v-model="filterState.articleNumber" :label="t('orderList.articleNumber')" maxlength="255" hide-details clearable />
      </div>
    </v-card>

    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>

    <ResourceList
      ref="list"
      resource="/orders"
      item-key="id"
      :columns="columns"
      :operator-filters="applied"
      @select="choose(order($event))"
    >
      <template #item.orderTime="{ item }">{{ formatTime(order(item).orderTime) }}</template>
      <template #item.number="{ item }">
        <a href="#" @click.prevent.stop="choose(order(item))">{{ order(item).number }}</a>
      </template>
      <template #item.lastname="{ item }">
        <span>{{ customerName(order(item).customer) }}</span>
        <span v-if="order(item).customer.company && order(item).customer.lastname" class="d-block text-caption text-medium-emphasis">{{ order(item).customer.company }}</span>
      </template>
      <template #item.invoiceAmount="{ item }">{{ formatMoney(order(item).invoiceAmount, order(item).currency, locale) }}</template>
      <template #item.payment="{ item }">{{ order(item).payment?.name ?? '' }}</template>
      <template #item.dispatch="{ item }">{{ order(item).dispatch?.name ?? '' }}</template>
      <template #item.shop="{ item }">{{ order(item).shop?.name ?? '' }}</template>
      <template #item.orderStatusId="{ item }">{{ order(item).orderStatus.name }}</template>
      <template #item.paymentStatusId="{ item }">{{ order(item).paymentStatus.name }}</template>
    </ResourceList>
    <p class="text-caption text-medium-emphasis mt-1">{{ t('orderList.hint') }}</p>

    <v-card v-if="current" class="mt-4" variant="outlined" :aria-busy="detailLoading">
      <v-card-title class="d-flex flex-wrap align-center ga-2">
        <h2 class="text-h6">{{ t('orderList.detailHeading', { number: current.number }) }}</h2>
        <v-spacer />
        <v-btn
          v-if="classicModule"
          :prepend-icon="mdiOpenInApp"
          variant="tonal"
          :to="{ name: 'legacy', params: { id: String(classicModule.id) }, query: { record: String(current.id) } }"
        >
          {{ t('orderList.openClassic') }}
        </v-btn>
        <v-btn color="error" variant="tonal" @click="confirmNumber = current.number; confirmDelete = true">{{ t('orderList.delete') }}</v-btn>
      </v-card-title>
      <v-card-text>
        <dl class="facts mb-4">
          <dt>{{ t('orderList.customer') }}</dt>
          <dd>
            <router-link v-if="!current.customer.deleted" :to="{ name: 'customer', params: { id: String(current.customer.id) } }">{{ customerName(current.customer) }}</router-link>
            <template v-else>{{ customerName(current.customer) }} ({{ t('orderList.customerDeleted') }})</template>
            <template v-if="current.customer.number"> · {{ current.customer.number }}</template>
          </dd>
          <template v-if="current.customer.email">
            <dt>{{ t('orderList.email') }}</dt>
            <dd><a :href="`mailto:${current.customer.email}`">{{ current.customer.email }}</a></dd>
          </template>
          <template v-if="current.transactionId">
            <dt>{{ t('orderList.transactionId') }}</dt>
            <dd>{{ current.transactionId }}</dd>
          </template>
          <dt>{{ t('orders.orderTime') }}</dt>
          <dd>{{ formatTime(current.orderTime) }}</dd>
          <template v-if="current.customerComment">
            <dt>{{ t('orderList.customerComment') }}</dt>
            <dd class="comment">{{ current.customerComment }}</dd>
          </template>
          <template v-if="current.comment">
            <dt>{{ t('orderList.comment') }}</dt>
            <dd class="comment">{{ current.comment }}</dd>
          </template>
          <template v-if="current.internalComment">
            <dt>{{ t('orderList.internalComment') }}</dt>
            <dd class="comment">{{ current.internalComment }}</dd>
          </template>
        </dl>

        <v-alert v-if="detailError" type="warning" variant="tonal" density="compact" class="mb-2" role="alert">{{ detailError }}</v-alert>

        <h3 class="text-subtitle-1 mb-1">{{ t('orderList.positions') }}</h3>
        <v-data-table
          :headers="positionHeaders"
          :items="positions"
          :loading="detailLoading"
          :no-data-text="t('orderList.noPositions')"
          :items-per-page="-1"
          density="compact"
          hide-default-footer
          class="mb-4"
        >
          <template #[`item.mode`]="{ item }">{{ t(`orderList.modes.${positionMode(item.mode)}`) }}</template>
          <template #[`item.price`]="{ item }">{{ formatMoney(item.price, current.currency, locale) }}</template>
          <template #[`item.total`]="{ item }">{{ formatMoney(item.total, current.currency, locale) }}</template>
          <template #[`item.taxRate`]="{ item }">{{ formatNumber(item.taxRate) }} %</template>
          <template #[`item.status`]="{ item }">{{ item.status.name }}</template>
          <template #[`item.inStock`]="{ item }">{{ item.inStock ?? '–' }}</template>
        </v-data-table>

        <h3 class="text-subtitle-1 mb-1">{{ t('orderList.documents') }}</h3>
        <v-data-table
          :headers="documentHeaders"
          :items="documents"
          :loading="detailLoading"
          :no-data-text="t('orderList.noDocuments')"
          :items-per-page="-1"
          density="compact"
          hide-default-footer
        >
          <template #[`item.date`]="{ item }">{{ formatDate(item.date, locale) }}</template>
          <template #[`item.type`]="{ item }">{{ item.type.name }}</template>
          <template #[`item.amount`]="{ item }">{{ formatMoney(item.amount, current.currency, locale) }}</template>
        </v-data-table>
        <p class="text-caption text-medium-emphasis mt-1">{{ t('orderList.documentsNote') }}</p>
      </v-card-text>
    </v-card>

    <v-dialog v-model="confirmDelete" max-width="520">
      <v-card :title="t('orderList.confirmTitle')">
        <v-card-text>{{ t('orderList.confirmText', { number: confirmNumber }) }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="deleting" @click="confirmDelete = false">{{ t('customers.cancel') }}</v-btn>
          <v-btn color="error" :loading="deleting" @click="deleteCurrent">{{ t('customers.delete') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </ShellLayout>
</template>

<style scoped>
.filter-grid {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
}
.facts {
  display: grid;
  gap: 4px 16px;
  grid-template-columns: max-content 1fr;
}
.facts dt {
  font-weight: 500;
}
.comment {
  white-space: pre-wrap;
}
</style>
