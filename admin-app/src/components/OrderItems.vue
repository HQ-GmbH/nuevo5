<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Positions and documents of an order (C3b1), read only; shown under the order list and on the order page.
// Editing follows in C3b5 (positions) and C3b6 (documents).
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { OrderDocument, OrderPosition } from '../api/types';
import { formatDate, formatMoney } from '../customers';
import { positionMode } from '../orders';
import { useSessionStore } from '../stores/session';

const props = defineProps<{ orderId: number; currency: string }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const positions = ref<OrderPosition[]>([]);
const documents = ref<OrderDocument[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
let request = 0;

async function load(): Promise<void> {
  const current = ++request;
  positions.value = [];
  documents.value = [];
  error.value = null;
  loading.value = true;
  try {
    const [positionList, documentList] = await Promise.all([
      session.api().get<{ items: OrderPosition[] }>(`/orders/${props.orderId}/positions`),
      session.api().get<{ items: OrderDocument[] }>(`/orders/${props.orderId}/documents`),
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

function formatNumber(value: number): string {
  return new Intl.NumberFormat(locale.value, { maximumFractionDigits: 2 }).format(value);
}
</script>

<template>
  <div :aria-busy="loading">
    <v-alert v-if="error" type="warning" variant="tonal" density="compact" class="mb-2" role="alert">{{ error }}</v-alert>

    <h3 class="text-subtitle-1 mb-1">{{ t('orderList.positions') }}</h3>
    <v-data-table
      :headers="positionHeaders"
      :items="positions"
      :loading="loading"
      :no-data-text="t('orderList.noPositions')"
      :items-per-page="-1"
      density="compact"
      hide-default-footer
      class="mb-4"
    >
      <template #[`item.mode`]="{ item }">{{ t(`orderList.modes.${positionMode(item.mode)}`) }}</template>
      <template #[`item.price`]="{ item }">{{ formatMoney(item.price, currency, locale) }}</template>
      <template #[`item.total`]="{ item }">{{ formatMoney(item.total, currency, locale) }}</template>
      <template #[`item.taxRate`]="{ item }">{{ formatNumber(item.taxRate) }} %</template>
      <template #[`item.status`]="{ item }">{{ item.status.name }}</template>
      <template #[`item.inStock`]="{ item }">{{ item.inStock ?? '–' }}</template>
    </v-data-table>

    <h3 class="text-subtitle-1 mb-1">{{ t('orderList.documents') }}</h3>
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
    </v-data-table>
    <p class="text-caption text-medium-emphasis mt-1">{{ t('orderList.documentsNote') }}</p>
  </div>
</template>
