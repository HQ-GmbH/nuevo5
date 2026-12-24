<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Orders (C3b1, preview): order list of the Ext JS order module with filter panel, search and sorting; the
// positions and documents of the chosen order below the list, changing its status (C3b3) and deleting it. The
// order page (C3b2) edits the rest. Batch processing of the selected orders (C3b7). The classic module stays the
// default.
import { mdiFormatListChecks, mdiOpenInApp, mdiSwapHorizontal } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { ApiError } from '../../api/client';
import type { OrderFilterOptions, OrderListItem, OrderStatusResult } from '../../api/types/orders';
import OrderBatchDialog from './OrderBatchDialog.vue';
import OrderItems from './OrderItems.vue';
import OrderStatusDialog from './OrderStatusDialog.vue';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { formatMoney } from '../customers/customers';
import { findMenuItemByController } from '../../legacy';
import { amountExportColumns, customerExportColumns, customerName, emptyOrderFilters, orderDeleteError, orderFiltersFromQuery, orderOperatorFilters } from './orders';
import { presetRange } from '../../dates';
import { formatDate, formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';

const { t, locale } = useI18n();
const session = useSessionStore();

// exportColumns: fields for ListExportButton where the column is only the name to sort by
const columns = computed(() => [
  { key: 'number', title: t('orders.number') },
  { key: 'orderTime', title: t('orders.orderTime') },
  { key: 'lastname', title: t('orderList.customer'), exportColumns: customerExportColumns(t) },
  { key: 'invoiceAmount', title: t('orders.amount'), align: 'end' as const, exportColumns: amountExportColumns(t) },
  { key: 'orderStatusId', title: t('orders.orderStatus'), exportColumns: [{ key: 'orderStatus', title: t('orders.orderStatus') }] },
  { key: 'paymentStatusId', title: t('orders.paymentStatus'), exportColumns: [{ key: 'paymentStatus', title: t('orders.paymentStatus') }] },
  { key: 'payment', title: t('orders.payment') },
  { key: 'dispatch', title: t('orders.dispatch') },
  { key: 'shop', title: t('orderList.shop') },
]);
const classicModule = computed(() => findMenuItemByController(session.menu, 'Order'));

// filters
// links from the start page, e.g. "?orderStatus=5"
const filterState = ref(orderFiltersFromQuery(useRoute().query));
const withdrawalItems = computed(() => (['open', 'processed'] as const).map((value) => ({ value, title: t(`orderList.withdrawalState.${value}`) })));
/** Text of a filled filter field for its chip */
function filterLabel(path: string, value: unknown): string {
  if (path === 'withdrawal') {
    return `${t('orderList.withdrawal')}: ${t(`orderList.withdrawalState.${String(value)}`)}`;
  }
  const [label, choices] = {
    orderStatusId: ['orders.orderStatus', options.value.orderStates],
    paymentStatusId: ['orders.paymentStatus', options.value.paymentStates],
    paymentId: ['orders.payment', options.value.payments],
    dispatchId: ['orders.dispatch', options.value.dispatches],
    shopId: ['orderList.shop', options.value.shops],
    customerGroupKey: ['customers.customerGroup', options.value.customerGroups],
    billingCountryId: ['orderList.billingCountry', options.value.countries],
    shippingCountryId: ['orderList.shippingCountry', options.value.countries],
    supplierId: ['orderList.supplier', options.value.suppliers],
    partnerId: ['orderList.partner', options.value.partners],
  }[path] as [string, Array<{ id: number | string; key?: string; name: string }>] | undefined ?? [`orderList.${path}`, []];
  const choice = choices.find((item) => (path === 'customerGroupKey' ? item.key : item.id) === value);

  return `${t(label)}: ${choice?.name ?? (path === 'from' || path === 'to' ? formatDate(String(value), locale.value) : String(value))}`;
}
/** Order states of the shop system by their fixed ids; without the state there is no view. */
const PRESET_STATES = [{ id: 'open', state: 0 }, { id: 'ready', state: 5 }, { id: 'clarify', state: 8 }] as const;
const presets = computed(() => [
  ...PRESET_STATES.flatMap(({ id, state }) => {
    const found = options.value.orderStates.find((item) => item.id === state);
    return found === undefined ? [] : [{ id, name: found.name, panel: { orderStatusId: state } }];
  }),
  { id: 'today', name: t('orderList.today'), panel: { from: presetRange('today').from } },
]);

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

// chosen order: shown below the list
const list = ref<{ reload: () => Promise<void> } | null>(null);
const current = ref<OrderListItem | null>(null);
const message = ref<{ type: 'success' | 'warning'; text: string } | null>(null);

function choose(order: OrderListItem): void {
  current.value = order;
}

// batch processing of the selected orders (C3b7)
const selected = ref<unknown[]>([]);
const selectedIds = computed(() => selected.value.filter((id): id is number => typeof id === 'number'));
const batchOpen = ref(false);
/** The list is loaded again when the dialog closes, which also clears the selection. */
const batchRan = ref(false);
watch(batchOpen, async (value) => {
  if (!value && batchRan.value) {
    batchRan.value = false;
    await list.value?.reload();
  }
});

// status
const statusOpen = ref(false);

async function statusUpdated(result: OrderStatusResult): Promise<void> {
  if (current.value) {
    current.value = { ...current.value, changed: result.changed, orderStatus: result.orderStatus, paymentStatus: result.paymentStatus };
  }
  message.value = { type: 'success', text: t('orderStatus.saved') };
  await list.value?.reload();
}

function mailSent(): void {
  message.value = { type: 'success', text: t('orderMail.sent') };
}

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
    const failure = orderDeleteError(error instanceof ApiError ? error.problem : null);
    message.value = { type: 'warning', text: t(failure.key, failure.params) };
  } finally {
    deleting.value = false;
    confirmDelete.value = false;
  }
}

function order(row: Record<string, unknown>): OrderListItem {
  return row as unknown as OrderListItem;
}

function formatTime(value: string | null): string {
  return value === null ? '' : formatDateTime(value, locale.value);
}

</script>

<template>
  <PageHeader
    :title="t('orderList.heading')"
    :subtitle="t('orderList.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
    :classic-label="t('orderList.classic')"
  >
    <template #actions>
      <v-btn variant="outlined" :to="{ name: 'order-batch-runs' }">{{ t('orderBatchRuns.heading') }}</v-btn>
      <v-btn variant="outlined" :to="{ name: 'cancelled-orders' }">{{ t('nav.pages.cancelled-orders.label') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>

  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/orders"
    item-key="id"
    extensions="orders"
    selectable
    :columns="columns"
    :exportable="session.can('order', 'export')"
    v-model:panel="filterState"
    :panel-empty="emptyOrderFilters()"
    :panel-conditions="orderOperatorFilters"
    :panel-label="filterLabel"
    :presets="presets"
    :search-label="t('orderList.search')"
    clickable
    @select="choose(order($event))"
  >
    <template #filters>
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
          <v-select v-model="filterState.withdrawal" :items="withdrawalItems" :label="t('orderList.withdrawal')" hide-details clearable />
        </div>
    </template>
    <template #bulk>
      <v-btn variant="tonal" color="primary" size="small" :prepend-icon="mdiFormatListChecks" @click="batchOpen = true">{{ t('orderList.batch') }}</v-btn>
    </template>
    <template #item.orderTime="{ item }">{{ formatTime(order(item).orderTime) }}</template>
    <template #item.number="{ item }">
      <router-link :to="{ name: 'order', params: { id: String(order(item).id) } }" class="row-link" @click.stop>{{ order(item).number }}</router-link>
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

  <v-card v-if="current" class="mt-4" variant="outlined">
    <v-card-title class="d-flex flex-wrap align-center ga-2">
      <h2>{{ t('orderList.detailHeading', { number: current.number }) }}</h2>
      <v-spacer />
      <v-btn color="primary" variant="tonal" :to="{ name: 'order', params: { id: String(current.id) } }">{{ t('orderList.openDetail') }}</v-btn>
      <v-btn :prepend-icon="mdiSwapHorizontal" variant="tonal" :disabled="options.orderStates.length === 0" @click="statusOpen = true">{{ t('orderStatus.change') }}</v-btn>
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

      <OrderItems :order-id="current.id" :currency="current.currency" />
    </v-card-text>
  </v-card>

  <OrderStatusDialog
    v-if="current"
    v-model="statusOpen"
    :order="current"
    :order-states="options.orderStates"
    :payment-states="options.paymentStates"
    @updated="statusUpdated"
    @mail-sent="mailSent"
  />

  <OrderBatchDialog
    v-model="batchOpen"
    :order-ids="selectedIds"
    :order-states="options.orderStates"
    :payment-states="options.paymentStates"
    @finished="batchRan = true"
  />

  <v-dialog v-model="confirmDelete" max-width="520">
    <v-card>
      <v-card-title tag="h2">{{ t('orderList.confirmTitle') }}</v-card-title>
      <v-card-text>{{ t('orderList.confirmText', { number: confirmNumber }) }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn :disabled="deleting" @click="confirmDelete = false">{{ t('customers.cancel') }}</v-btn>
        <v-btn color="error" :loading="deleting" @click="deleteCurrent">{{ t('customers.delete') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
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
