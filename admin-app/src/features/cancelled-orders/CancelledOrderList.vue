<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Orders that were not completed; several can be deleted at once.
import { mdiDeleteOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { CancelledOrder } from '../../api/types/cancelled-orders';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { useShops } from '../../composables/useShops';
import { formatDateTime, formatMoney } from '../../format';
import { useSessionStore } from '../../stores/session';
import { chunks } from '../manufacturers/manufacturers';
import { amountExportColumns, customerExportColumns } from '../orders/orders';
import { customerName, DELETE_LIMIT, shopName } from './cancelledOrders';

const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();
const { shops } = useShops();

// exportColumns: fields for ListExportButton where the column is only the name to sort by
const columns = computed(() => [
  { key: 'orderTime', title: t('cancelledOrders.column.orderTime') },
  { key: 'lastname', title: t('cancelledOrders.column.customer'), exportColumns: customerExportColumns(t) },
  { key: 'email', title: t('cancelledOrders.column.email'), exportColumns: [{ key: 'customer.email', title: t('cancelledOrders.column.email') }] },
  { key: 'invoiceAmount', title: t('cancelledOrders.column.amount'), align: 'end' as const, exportColumns: amountExportColumns(t) },
  { key: 'payment', title: t('cancelledOrders.column.payment') },
  { key: 'contact', title: t('cancelledOrders.column.contact'), exportColumns: [{ key: 'questionSent', title: t('cancelledOrders.column.questionSent') }, { key: 'voucherSent', title: t('cancelledOrders.column.voucherSent') }] },
  { key: 'positions', title: t('cancelledOrders.column.positions'), align: 'end' as const },
  { key: 'transactionId', title: t('cancelledOrders.column.transaction') },
  { key: 'deviceType', title: t('cancelledOrders.column.device') },
  { key: 'shop', title: t('cancelledOrders.column.shop') },
]);
const filters = computed(() => [
  { key: 'orderTime', title: t('cancelledOrders.column.orderTime') },
  { key: 'paymentId', title: t('cancelledOrders.column.payment'), entity: 'payment-method' },
  { key: 'contact', title: t('cancelledOrders.column.contact') },
  { key: 'invoiceAmount', title: t('cancelledOrders.column.amount') },
  { key: 'shopId', title: t('cancelledOrders.column.shop'), entity: 'shop' },
]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const deleting = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);

function row(item: Record<string, unknown>): CancelledOrder {
  return item as unknown as CancelledOrder;
}
function device(name: string): string {
  const key = `cancelledOrders.device.${name}`;
  return te(key) ? t(key) : name;
}

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  message.value = null;
  if (!(await ask({ title: t('cancelledOrders.delete.title', ids.length), text: t('cancelledOrders.delete.text'), warning: t('cancelledOrders.delete.warning'), confirmLabel: t('cancelledOrders.delete.action'), danger: true }))) {
    return;
  }
  deleting.value = true;
  try {
    let deleted = 0;
    let kept = 0;
    for (const part of chunks(ids, DELETE_LIMIT)) {
      const answer = await session.api().post<{ deleted: number; kept: number[] }>('/orders/cancelled/delete', { ids: part });
      deleted += answer.deleted;
      kept += answer.kept.length;
    }
    message.value = kept > 0
      ? { type: 'warning', text: t('cancelledOrders.delete.partly', { deleted, kept }) }
      : { type: 'success', text: t('cancelledOrders.delete.done', deleted) };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    deleting.value = false;
    selected.value = [];
    await list.value?.reload();
  }
}
</script>

<template>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
  <!-- no url-state: names must not end up in the history -->
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/orders/cancelled"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :hidden-columns="['transactionId', 'deviceType', 'shop']"
    :search-label="t('cancelledOrders.search')"
    :empty-text="t('cancelledOrders.empty')"
    :exportable="session.can('canceledorder', 'export')"
    clickable
    :selectable="session.can('canceledorder', 'delete')"
    @select="router.push({ name: 'cancelled-order', params: { id: String(row($event).id) } })"
  >
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="deleteSelected">{{ t('cancelledOrders.delete.action') }}</v-btn>
    </template>
    <template #item.orderTime="{ item }">
      <router-link :to="{ name: 'cancelled-order', params: { id: String(row(item).id) } }" @click.stop>{{ row(item).orderTime ? formatDateTime(row(item).orderTime, locale) : t('cancelledOrders.noTime') }}</router-link>
    </template>
    <template #item.lastname="{ item }">{{ customerName(row(item).customer) || t('cancelledOrders.noCustomer') }}</template>
    <template #item.email="{ item }"><span class="mail">{{ row(item).customer?.email ?? '' }}</span></template>
    <template #item.invoiceAmount="{ item }">{{ formatMoney(row(item).invoiceAmount, row(item).currency, locale) }}</template>
    <template #item.payment="{ item }">{{ row(item).payment?.name ?? '' }}</template>
    <template #item.contact="{ item }">
      <v-chip v-if="row(item).contact !== 'none'" size="small" variant="tonal">{{ t(`cancelledOrders.contact.state.${row(item).contact}`) }}</v-chip>
      <span v-else class="text-medium-emphasis">{{ t('cancelledOrders.contact.state.none') }}</span>
    </template>
    <template #item.deviceType="{ item }">{{ device(row(item).deviceType) }}</template>
    <template #item.shop="{ item }">{{ shopName(row(item).shop, shops) }}</template>
  </ResourceList>
</template>

<style scoped>
/* Only in the narrow layout: in the table, it would make the column as narrow as possible and break every address */
@media (max-width: 759.98px) {
  .mail {
    overflow-wrap: anywhere;
  }
}
</style>
