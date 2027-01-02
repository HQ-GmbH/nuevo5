<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Positions and documents of an order (C3b1); shown under the order list and on the order page. On the order page
// positions can be added, changed and deleted (C3b5, "editable"); documents are opened here and managed on the order
// page (C3b6, OrderDocuments), which hides them here ("showDocuments" false).
import { mdiDeleteOutline, mdiOpenInNew, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { computed, inject, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { OrderDocument, OrderPosition, OrderPositionOptions, OrderPositionsResult } from '../../api/types/orders';
import { apiUrl, type AdminConfig } from '../../config';
import { formatDate, formatMoney } from '../customers/customers';
import { positionMode } from './orders';
import { useSessionStore } from '../../stores/session';
import OrderPositionDialog from './OrderPositionDialog.vue';

const props = withDefaults(defineProps<{ orderId: number; currency: string; editable?: boolean; changed?: string | null; showDocuments?: boolean }>(), {
  editable: false,
  changed: null,
  showDocuments: true,
});
const emit = defineEmits<{ updated: [order: OrderPositionsResult['order']] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const options = ref<OrderPositionOptions | null>(null);
const selected = ref<number[]>([]);
const dialogOpen = ref(false);
const editing = ref<OrderPosition | null>(null);
const deleteOpen = ref(false);
const deleting = ref(false);
const deleteConflict = ref(false);
const deleteMessage = ref<string | null>(null);
const notice = ref<string | null>(null);

const positions = ref<OrderPosition[]>([]);
const documents = ref<OrderDocument[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
let request = 0;

async function load(): Promise<void> {
  const current = ++request;
  positions.value = [];
  documents.value = [];
  selected.value = [];
  error.value = null;
  loading.value = true;
  if (props.editable && !options.value) {
    session.api().get<OrderPositionOptions>('/orders/position-options').then((result) => {
      options.value = result;
    }).catch(() => undefined);
  }
  try {
    const [positionList, documentList] = await Promise.all([
      session.api().get<{ items: OrderPosition[] }>(`/orders/${props.orderId}/positions`),
      props.showDocuments ? session.api().get<{ items: OrderDocument[] }>(`/orders/${props.orderId}/documents`) : Promise.resolve({ items: [] }),
    ]);
    if (current === request) {
      positions.value = positionList.items;
      documents.value = documentList.items;
    }
  } catch (e) {
    if (current === request) {
      error.value = e instanceof ApiError && e.problem.status === 404 ? t('orderList.gone') : t('orderList.detailFailed');
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}
watch(() => props.orderId, () => void load(), { immediate: true });
defineExpose({ reload: load });

const positionHeaders = computed(() => [
  // first, so the button stays visible when the table scrolls sideways
  ...(props.editable ? [{ key: 'actions', title: t('orderPosition.actions'), sortable: false, width: 56 }] : []),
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

function openDialog(position: OrderPosition | null): void {
  editing.value = position;
  notice.value = null;
  dialogOpen.value = true;
}

/** New positions and totals after a change; the order page takes over the totals and the "changed" mark. */
function applyResult(result: OrderPositionsResult, text: string): void {
  positions.value = result.items;
  selected.value = selected.value.filter((id) => result.items.some((item) => item.id === id));
  notice.value = text;
  emit('updated', result.order);
}

async function deleteSelected(force = false): Promise<void> {
  deleting.value = true;
  deleteConflict.value = false;
  deleteMessage.value = null;
  try {
    const result = await session.api().post<OrderPositionsResult>(`/orders/${props.orderId}/positions/delete`, {
      ids: selected.value,
      changed: props.changed ?? null,
      ...(force ? { force: true } : {}),
    });
    deleteOpen.value = false;
    const count = selected.value.length;
    applyResult(result, t('orderPosition.deleted', { count }, count));
  } catch (e) {
    if (e instanceof ApiError && e.problem.status === 409) {
      deleteConflict.value = true;
    } else if (e instanceof ApiError && e.problem.status === 422) {
      deleteMessage.value = t('orderPosition.deleteGone');
    } else if (e instanceof ApiError && e.problem.status === 403) {
      deleteMessage.value = t('order.forbidden');
    } else {
      deleteMessage.value = e instanceof ApiError && e.problem.detail ? e.problem.detail : t('error.generic');
    }
  } finally {
    deleting.value = false;
  }
}

function confirmDelete(): void {
  deleteConflict.value = false;
  deleteMessage.value = null;
  deleteOpen.value = true;
}
const documentHeaders = computed(() => [
  { key: 'date', title: t('orderList.documentDate'), sortable: false },
  { key: 'type', title: t('orderList.documentType'), sortable: false },
  { key: 'number', title: t('orderList.documentNumber'), sortable: false },
  { key: 'amount', title: t('orders.amount'), sortable: false, align: 'end' as const },
  { key: 'open', title: t('orderDocument.actions'), sortable: false, align: 'end' as const },
]);

function formatNumber(value: number): string {
  return new Intl.NumberFormat(locale.value, { maximumFractionDigits: 2 }).format(value);
}
</script>

<template>
  <div :aria-busy="loading">
    <v-alert v-if="error" type="warning" variant="tonal" density="compact" class="mb-2" role="alert">{{ error }}</v-alert>

    <div class="d-flex flex-wrap align-center ga-2 mb-1">
      <h3>{{ t('orderList.positions') }}</h3>
      <template v-if="editable">
        <v-spacer />
        <v-btn size="small" variant="tonal" :prepend-icon="mdiPlus" :disabled="!options || loading" @click="openDialog(null)">{{ t('orderPosition.add') }}</v-btn>
        <v-btn size="small" variant="tonal" color="error" :prepend-icon="mdiDeleteOutline" :disabled="selected.length === 0" @click="confirmDelete">
          {{ t('orderPosition.deleteSelected', { count: selected.length }) }}
        </v-btn>
      </template>
    </div>
    <v-alert v-if="notice" type="success" variant="tonal" density="compact" class="mb-2" role="status" closable @click:close="notice = null">{{ notice }}</v-alert>
    <v-data-table
      v-model="selected"
      :headers="positionHeaders"
      :items="positions"
      :show-select="editable"
      item-value="id"
      :loading="loading"
      :no-data-text="t('orderList.noPositions')"
      :items-per-page="-1"
      density="compact"
      hide-default-footer
      class="mb-4"
    >
      <template #[`item.mode`]="{ item }">{{ t(`orderList.modes.${positionMode(item.mode, item.voucherType)}`) }}</template>
      <template #[`item.price`]="{ item }">{{ formatMoney(item.price, currency, locale) }}</template>
      <template #[`item.total`]="{ item }">{{ formatMoney(item.total, currency, locale) }}</template>
      <template #[`item.taxRate`]="{ item }">{{ formatNumber(item.taxRate) }} %</template>
      <template #[`item.status`]="{ item }">{{ item.status.name }}</template>
      <template #[`item.inStock`]="{ item }">{{ item.inStock ?? '–' }}</template>
      <template #[`item.actions`]="{ item }">
        <v-btn
          :icon="mdiPencilOutline"
          size="small"
          variant="text"
          :disabled="!options"
          :aria-label="t('orderPosition.editLabel', { name: item.name })"
          @click="openDialog(item)"
        />
      </template>
    </v-data-table>
    <p v-if="editable" class="text-caption text-medium-emphasis mt-n3 mb-4">{{ t('orderPosition.listNote') }}</p>

    <template v-if="showDocuments">
    <h3 class="mb-1">{{ t('orderList.documents') }}</h3>
    <v-data-table
      :headers="documentHeaders"
      :items="documents"
      :loading="loading"
      :no-data-text="t('orderList.noDocuments')"
      :items-per-page="-1"
      density="compact"
      hide-default-footer
    >
      <template #[`item.date`]="{ item }">{{ formatDate(item.date, locale) }}</template>
      <template #[`item.type`]="{ item }">{{ item.type.name }}</template>
      <template #[`item.amount`]="{ item }">{{ formatMoney(item.amount, currency, locale) }}</template>
      <template #[`item.open`]="{ item }">
        <v-btn
          :icon="mdiOpenInNew"
          size="small"
          variant="text"
          :href="apiUrl(config, `/orders/${orderId}/documents/${item.id}/file`)"
          target="_blank"
          rel="noopener"
          :aria-label="t('orderDocument.open', { number: item.number })"
        />
      </template>
    </v-data-table>
    <p class="text-caption text-medium-emphasis mt-1">{{ t('orderList.documentsNote') }}</p>
    </template>

    <template v-if="editable && options">
      <OrderPositionDialog
        v-model="dialogOpen"
        :order-id="orderId"
        :currency="currency"
        :changed="changed"
        :position="editing"
        :options="options"
        @saved="(result) => applyResult(result, t(editing ? 'orderPosition.saved' : 'orderPosition.added'))"
      />
      <v-dialog v-model="deleteOpen" max-width="480">
        <v-card>
          <v-card-title tag="h2">{{ t('orderPosition.deleteTitle', { count: selected.length }, selected.length) }}</v-card-title>
          <v-card-text>
            <v-alert v-if="deleteMessage" type="warning" variant="tonal" density="compact" class="mb-4" role="alert">{{ deleteMessage }}</v-alert>
            <v-alert v-if="deleteConflict" type="warning" variant="tonal" density="compact" class="mb-4" role="alert">{{ t('orderPosition.conflict') }}</v-alert>
            {{ t('orderPosition.deleteText') }}
          </v-card-text>
          <v-card-actions>
            <v-spacer />
            <v-btn variant="text" :disabled="deleting" @click="deleteOpen = false">{{ t('orderStatus.cancel') }}</v-btn>
            <v-btn v-if="deleteConflict" variant="text" color="warning" :loading="deleting" @click="deleteSelected(true)">{{ t('orderPosition.deleteAnyway') }}</v-btn>
            <v-btn v-else color="error" variant="flat" :loading="deleting" @click="deleteSelected()">{{ t('orderPosition.delete') }}</v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
    </template>
  </div>
</template>
