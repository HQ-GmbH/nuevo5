<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Withdrawals without an order, e.g. after a typing error in the order number (docs/backend/orders.md): marking them as
// processed or assigning them to an order.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { UnassignedWithdrawal } from '../../api/types/orders';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { problemKey } from '../../composables/useSave';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import AssignWithdrawalDialog from './AssignWithdrawalDialog.vue';
import { withdrawalExtent } from './withdrawals';

const { t, locale } = useI18n();
const session = useSessionStore();
const canUpdate = computed(() => session.can('order', 'update'));

const columns = computed(() => [
  { key: 'receivedAt', title: t('unassignedWithdrawals.column.receivedAt'), format: 'datetime' as const },
  { key: 'orderNumber', title: t('unassignedWithdrawals.column.number'), exportColumns: [{ key: 'orderNumber', title: t('unassignedWithdrawals.column.orderNumber') }] },
  {
    key: 'name',
    title: t('unassignedWithdrawals.column.name'),
    exportColumns: [
      { key: 'name', title: t('unassignedWithdrawals.column.name') },
      { key: 'email', title: t('unassignedWithdrawals.column.email') },
    ],
  },
  { key: 'scope', title: t('unassignedWithdrawals.column.scope') },
  { key: 'shop', title: t('unassignedWithdrawals.column.shop') },
  {
    key: 'processed',
    title: t('unassignedWithdrawals.column.processed'),
    exportColumns: [
      { key: 'processed', title: t('unassignedWithdrawals.view.processed') },
      { key: 'processedAt', title: t('unassignedWithdrawals.column.processedAt') },
      { key: 'processedBy', title: t('unassignedWithdrawals.column.processedBy') },
      { key: 'receiptSentAt', title: t('unassignedWithdrawals.column.receiptSentAt') },
    ],
  },
  ...(canUpdate.value ? [{ key: 'actions', title: t('unassignedWithdrawals.column.actions'), align: 'end' as const, exportColumns: [] }] : []),
]);
const filters = computed(() => [
  { key: 'processed', title: t('unassignedWithdrawals.column.processed'), type: 'select' as const, options: [{ value: false, label: t('withdrawal.open') }, { value: true, label: t('unassignedWithdrawals.view.processed') }] },
  { key: 'receivedAt', title: t('unassignedWithdrawals.column.receivedAt') },
  { key: 'shopId', title: t('unassignedWithdrawals.column.shop'), entity: 'shop' },
]);
/** "open" is also the link of the start page: the withdrawals it has counted */
const presets = computed(() => [
  { id: 'open', name: t('unassignedWithdrawals.view.open'), filters: { processed: false } },
  { id: 'processed', name: t('unassignedWithdrawals.view.processed'), filters: { processed: true } },
]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const saving = ref<number | null>(null);
const message = ref<{ type: 'success' | 'error'; text: string; orderId?: number } | null>(null);
const dialog = ref(false);
const chosen = ref<UnassignedWithdrawal | null>(null);

function row(item: Record<string, unknown>): UnassignedWithdrawal {
  return item as unknown as UnassignedWithdrawal;
}

function receivedAt(item: UnassignedWithdrawal): string {
  return formatDateTime(item.receivedAt, locale.value, 'medium');
}

function stateText(item: UnassignedWithdrawal): string {
  if (!item.processed) {
    return t('withdrawal.open');
  }

  return t(item.processedBy ? 'withdrawal.processedBy' : 'withdrawal.processed', { date: formatDateTime(item.processedAt, locale.value), user: item.processedBy ?? '' });
}

async function mark(item: UnassignedWithdrawal): Promise<void> {
  saving.value = item.id;
  message.value = null;
  try {
    const saved = await session.api().put<UnassignedWithdrawal>(`/orders/withdrawals/${item.id}`, { processed: !item.processed });
    message.value = { type: 'success', text: t(saved.processed ? 'unassignedWithdrawals.markedProcessed' : 'unassignedWithdrawals.markedOpen') };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    saving.value = null;
    await list.value?.reload();
  }
}

function openAssign(item: UnassignedWithdrawal): void {
  chosen.value = item;
  message.value = null;
  dialog.value = true;
}

async function assigned(orderId: number): Promise<void> {
  message.value = { type: 'success', text: t('unassignedWithdrawals.assign.done'), orderId };
  await list.value?.reload();
}
</script>

<template>
  <PageHeader :title="t('unassignedWithdrawals.title')" :subtitle="t('unassignedWithdrawals.intro')" />
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">
    {{ message.text }}
    <router-link v-if="message.orderId" :to="{ name: 'order', params: { id: String(message.orderId) } }">{{ t('unassignedWithdrawals.assign.openOrder') }}</router-link>
  </v-alert>

  <!-- no url-state: the search finds names and mail addresses -->
  <ResourceList
    ref="list"
    resource="/orders/withdrawals"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :presets="presets"
    :search-label="t('unassignedWithdrawals.search')"
    :empty-text="t('unassignedWithdrawals.empty')"
    column-chooser
    :hidden-columns="['shop']"
    exportable
  >
    <template #item.orderNumber="{ item }"><span class="break">{{ row(item).orderNumber }}</span></template>
    <template #item.name="{ item }">
      <span class="d-block break wide">{{ row(item).name }}</span>
      <span class="d-block break text-body-2 text-medium-emphasis">{{ row(item).email }}</span>
    </template>
    <template #item.scope="{ item }">
      <span v-for="(line, index) in withdrawalExtent(row(item))" :key="index" class="d-block break wide">{{ line }}</span>
      <template v-if="withdrawalExtent(row(item)).length === 0">{{ t('withdrawal.wholeOrder') }}</template>
    </template>
    <template #item.processed="{ item }">
      {{ stateText(row(item)) }}
      <span v-if="row(item).receiptSentAt === null" class="d-block text-body-2 text-medium-emphasis">{{ t('withdrawal.receipt') }}: {{ t('withdrawal.receiptMissing') }}</span>
    </template>
    <template #item.actions="{ item }">
      <div class="d-flex flex-wrap justify-end ga-1">
        <v-btn size="small" variant="tonal" :disabled="saving !== null" :aria-label="t('unassignedWithdrawals.assign.named', { name: row(item).name, date: receivedAt(row(item)) })" @click="openAssign(row(item))">{{ t('unassignedWithdrawals.assign.action') }}</v-btn>
        <v-btn
          size="small"
          variant="text"
          height="auto"
          min-height="32"
          class="mark py-1"
          :loading="saving === row(item).id"
          :disabled="saving !== null"
          :aria-label="t('withdrawal.named', { action: t(row(item).processed ? 'withdrawal.reopen' : 'withdrawal.process'), date: receivedAt(row(item)) })"
          @click="mark(row(item))"
        >{{ t(row(item).processed ? 'withdrawal.reopen' : 'withdrawal.process') }}</v-btn>
      </div>
    </template>
  </ResourceList>
  <AssignWithdrawalDialog v-model:open="dialog" :withdrawal="chosen" @assigned="assigned" />
</template>

<style scoped>
.break {
  overflow-wrap: anywhere;
}

.wide {
  min-width: 9rem;
}

/* The buttons stay visible without scrolling on common screens */
.mark {
  max-width: 9rem;
}
.mark :deep(.v-btn__content) {
  white-space: normal;
}
</style>
