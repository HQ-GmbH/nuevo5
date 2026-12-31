<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Log of the documents of an order: who created, sent, downloaded and exported them. Loaded when it is opened, because
// the server compares the files with their checksums for it.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { OrderDocument, OrderDocumentHistory } from '../../api/types/orders';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { documentsInState, historyAction, historyActor } from './orders';

const props = defineProps<{ orderId: number; documents: OrderDocument[] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const id = useId();

const open = ref(false);
const loading = ref(false);
const failed = ref(false);
const history = ref<OrderDocumentHistory | null>(null);

const headers = computed(() => [
  { key: 'createdAt', title: t('orderDocument.history.when'), sortable: false },
  { key: 'number', title: t('orderDocument.history.document'), sortable: false },
  { key: 'action', title: t('orderDocument.history.action'), sortable: false },
  { key: 'userName', title: t('orderDocument.history.who'), sortable: false },
]);
const changed = computed(() => documentsInState(history.value, props.documents, 'changed'));
const missing = computed(() => documentsInState(history.value, props.documents, 'missing'));

async function load(): Promise<void> {
  const orderId = props.orderId;
  loading.value = true;
  failed.value = false;
  try {
    const result = await session.api().get<OrderDocumentHistory>(`/orders/${orderId}/documents/history`);
    if (orderId === props.orderId) {
      history.value = result;
    }
  } catch {
    failed.value = true;
  } finally {
    loading.value = false;
  }
}

function toggle(): void {
  open.value = !open.value;
  if (open.value) {
    void load();
  }
}

async function refresh(): Promise<void> {
  if (open.value) {
    await load();
  }
}

watch(() => props.orderId, () => {
  history.value = null;
  void refresh();
});

defineExpose({ refresh });
</script>

<template>
  <section>
    <v-btn variant="text" size="small" :aria-expanded="open" :aria-controls="id" @click="toggle">{{ t(open ? 'orderDocument.history.hide' : 'orderDocument.history.show') }}</v-btn>
    <div v-if="open" :id="id" :aria-busy="loading">
      <h3 class="mt-2">{{ t('orderDocument.history.title') }}</h3>
      <p class="text-body-2 text-medium-emphasis mb-2">{{ t('orderDocument.history.intro') }}</p>
      <v-alert v-if="failed" type="warning" variant="tonal" density="compact" class="mb-2" role="status">{{ t('orderDocument.history.failed') }}</v-alert>
      <v-alert v-if="changed" type="error" variant="tonal" density="compact" class="mb-2" role="status">{{ t('orderDocument.history.changed', { numbers: changed }) }}</v-alert>
      <v-alert v-if="missing" type="error" variant="tonal" density="compact" class="mb-2" role="status">{{ t('orderDocument.history.missing', { numbers: missing }) }}</v-alert>
      <v-data-table
        :headers="headers"
        :items="history?.items ?? []"
        :loading="loading"
        :no-data-text="t('orderDocument.history.empty')"
        :items-per-page="-1"
        density="compact"
        hide-default-footer
      >
        <template #[`item.createdAt`]="{ item }">{{ formatDateTime(item.createdAt, locale) }}</template>
        <template #[`item.number`]="{ item }">{{ item.typeName }} {{ item.number }}</template>
        <template #[`item.action`]="{ item }">{{ historyAction(item, t) }}</template>
        <template #[`item.userName`]="{ item }">{{ historyActor(item, t) }}</template>
      </v-data-table>
    </div>
  </section>
</template>
