<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Cancelled orders (C3b7, preview): orders that were not completed in the checkout, as the tab "Orders" of the
// module for cancelled orders of the Ext JS backend, and converting one into a regular order. Statistics, vouchers
// and mails of that module stay in the classic module.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CancelledOrder } from '../../api/types/cancelled-orders';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { formatMoney } from '../customers/customers';
import { findMenuItemByController } from '../../legacy';
import { amountExportColumns, customerExportColumns } from '../orders/orders';
import { convertError } from './cancelledOrders';
import { useSessionStore } from '../../stores/session';

const { t, locale } = useI18n();
const session = useSessionStore();

// exportColumns: fields for ListExportButton where the column is only the name to sort by
const columns = computed(() => [
  { key: 'orderTime', title: t('orders.orderTime') },
  { key: 'lastname', title: t('orderList.customer'), exportColumns: customerExportColumns(t) },
  { key: 'email', title: t('orderList.email'), exportColumns: [{ key: 'customer.email', title: t('orderList.email') }] },
  { key: 'invoiceAmount', title: t('orders.amount'), align: 'end' as const, exportColumns: amountExportColumns(t) },
  { key: 'payment', title: t('orders.payment') },
  { key: 'positions', title: t('cancelledOrders.positions'), align: 'end' as const },
]);
const classicModule = computed(() => findMenuItemByController(session.menu, 'CanceledOrder'));

const list = ref<{ reload: () => Promise<void> } | null>(null);
const current = ref<CancelledOrder | null>(null);
const message = ref<{ type: 'success' | 'warning'; text: string; orderId?: number } | null>(null);

function row(item: Record<string, unknown>): CancelledOrder {
  return item as unknown as CancelledOrder;
}

function customerText(order: CancelledOrder): string {
  if (order.customer === null) {
    return t('cancelledOrders.noCustomer');
  }
  const name = `${order.customer.firstname} ${order.customer.lastname}`.trim();
  return order.customer.company ? `${order.customer.company}${name ? ` (${name})` : ''}` : name;
}

function formatTime(value: string | null): string {
  if (value === null) {
    return '';
  }
  const date = new Date(value.replace(' ', 'T'));

  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

// converting
const confirmOpen = ref(false);
const refreshInStock = ref(true);
const converting = ref(false);

async function convert(): Promise<void> {
  if (current.value === null) {
    return;
  }
  converting.value = true;
  message.value = null;
  try {
    const result = await session.api().post<{ id: number; number: string }>(`/orders/cancelled/${current.value.id}/convert`, { refreshInStock: refreshInStock.value });
    message.value = { type: 'success', text: t('cancelledOrders.converted', { number: result.number }), orderId: result.id };
    current.value = null;
    await list.value?.reload();
  } catch (error) {
    const failure = convertError(error instanceof ApiError ? error.problem : null);
    message.value = { type: 'warning', text: t(failure.key, failure.params) };
  } finally {
    converting.value = false;
    confirmOpen.value = false;
  }
}
</script>

<template>
  <PageHeader
    :title="t('cancelledOrders.heading')"
    :subtitle="t('cancelledOrders.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
    :classic-label="t('cancelledOrders.classic')"
  />

  <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-2" role="status" closable @click:close="message = null">
    {{ message.text }}
    <router-link v-if="message.orderId" :to="{ name: 'order', params: { id: String(message.orderId) } }">{{ t('cancelledOrders.openOrder') }}</router-link>
  </v-alert>

  <ResourceList ref="list" resource="/orders/cancelled" item-key="id" :columns="columns" @select="current = row($event)">
    <template #item.orderTime="{ item }">{{ formatTime(row(item).orderTime) }}</template>
    <template #item.lastname="{ item }">{{ customerText(row(item)) }}</template>
    <template #item.email="{ item }">{{ row(item).customer?.email ?? '' }}</template>
    <template #item.invoiceAmount="{ item }">{{ formatMoney(row(item).invoiceAmount, row(item).currency, locale) }}</template>
    <template #item.payment="{ item }">{{ row(item).payment?.name ?? '' }}</template>
  </ResourceList>

  <v-card v-if="current" class="mt-4" variant="outlined">
    <v-card-title class="d-flex flex-wrap align-center ga-2">
      <h2 class="text-h6">{{ t('cancelledOrders.detailHeading', { time: formatTime(current.orderTime) }) }}</h2>
      <v-spacer />
      <v-btn color="primary" variant="tonal" :disabled="current.customer === null" @click="confirmOpen = true">{{ t('cancelledOrders.convert') }}</v-btn>
    </v-card-title>
    <v-card-text>
      <p>{{ customerText(current) }}<template v-if="current.customer"> · {{ current.customer.email }}</template></p>
      <p>{{ formatMoney(current.invoiceAmount, current.currency, locale) }} · {{ t('cancelledOrders.positionCount', { count: current.positions }) }}</p>
      <router-link v-if="current.customer" :to="{ name: 'customer', params: { id: String(current.customer.id) } }">{{ t('cancelledOrders.openCustomer') }}</router-link>
    </v-card-text>
  </v-card>

  <v-dialog v-model="confirmOpen" max-width="520">
    <v-card :title="t('cancelledOrders.confirmTitle')">
      <v-card-text>
        <p class="mb-2">{{ t('cancelledOrders.confirmText') }}</p>
        <v-checkbox v-model="refreshInStock" :label="t('cancelledOrders.refreshInStock')" hide-details density="compact" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn :disabled="converting" @click="confirmOpen = false">{{ t('customers.cancel') }}</v-btn>
        <v-btn color="primary" :loading="converting" @click="convert">{{ t('cancelledOrders.convert') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
