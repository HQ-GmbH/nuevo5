<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Registrations of all articles or of one; deleting several at once, e.g. if somebody asks for it.
import { mdiDeleteOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { StockNotification } from '../../api/types/stock-notifications';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { chunks } from '../manufacturers/manufacturers';

const props = defineProps<{ article: string | null }>();
const emit = defineEmits<{ all: []; changed: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const columns = computed(() => [
  { key: 'date', title: t('stockNotifications.column.date'), format: 'datetime' as const },
  { key: 'email', title: t('stockNotifications.column.email') },
  ...(session.can('customer', 'read') ? [{ key: 'customer', title: t('stockNotifications.column.customer'), exportColumns: [{ key: 'customer.number', title: t('stockNotifications.column.customerNumber') }, { key: 'customer.name', title: t('stockNotifications.column.customer') }] }] : []),
  { key: 'article', title: t('stockNotifications.column.article') },
  { key: 'articleNumber', title: t('stockNotifications.column.articleNumber') },
  { key: 'sent', title: t('stockNotifications.column.sent'), exportColumns: [{ key: 'sent', title: t('stockNotifications.column.sent') }, { key: 'sentAt', title: t('stockNotifications.column.sentAt') }] },
  { key: 'shop', title: t('stockNotifications.column.shop') },
]);
const filters = computed(() => [
  { key: 'sent', title: t('stockNotifications.column.sent') },
  { key: 'date', title: t('stockNotifications.column.date') },
  { key: 'shopId', title: t('stockNotifications.column.shop'), entity: 'shop' },
]);
const operatorFilters = computed(() => (props.article !== null ? { articleNumber: { eq: props.article } } : {}));

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const deleting = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

function row(item: Record<string, unknown>): StockNotification {
  return item as unknown as StockNotification;
}

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  message.value = null;
  if (!(await ask({ title: t('stockNotifications.delete.title', ids.length), text: t('stockNotifications.delete.text'), confirmLabel: t('stockNotifications.delete.action'), danger: true }))) {
    return;
  }
  deleting.value = true;
  try {
    let deleted = 0;
    for (const part of chunks(ids, 500)) {
      deleted += (await session.api().post<{ deleted: number }>('/stock-notifications/delete', { ids: part })).deleted;
    }
    message.value = { type: 'success', text: t('stockNotifications.delete.done', deleted) };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    deleting.value = false;
    selected.value = [];
    emit('changed');
    await list.value?.reload();
  }
}
</script>

<template>
  <p v-if="article !== null" class="mb-3">
    {{ t('stockNotifications.onlyArticle', { number: article }) }}
    <v-btn size="small" variant="text" @click="emit('all')">{{ t('stockNotifications.showAll') }}</v-btn>
  </p>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
  <!-- no url-state: addresses must not end up in the history -->
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/stock-notifications"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :operator-filters="operatorFilters"
    :search-label="t('stockNotifications.search')"
    :empty-text="t('stockNotifications.empty')"
    column-chooser
    exportable
    :selectable="session.can('notification', 'delete')"
  >
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="deleteSelected">{{ t('stockNotifications.delete.action') }}</v-btn>
    </template>
    <template #item.customer="{ item }">
      <template v-if="row(item).customer">
        <router-link v-if="session.can('customer', 'detail')" :to="{ name: 'customer', params: { id: String(row(item).customer?.id) } }">{{ row(item).customer?.name || row(item).customer?.number }}</router-link>
        <template v-else>{{ row(item).customer?.name || row(item).customer?.number }}</template>
      </template>
      <span v-else class="text-medium-emphasis">{{ t('stockNotifications.noCustomer') }}</span>
    </template>
    <template #item.article="{ item }">
      <router-link v-if="row(item).articleId !== null && session.can('article', 'read')" :to="{ name: 'article', params: { id: String(row(item).articleId) } }">{{ row(item).article }}</router-link>
      <template v-else>{{ row(item).article ?? t('stockNotifications.articleGone') }}</template>
    </template>
    <template #item.sent="{ item }">
      <v-chip size="small" variant="tonal" :color="row(item).sent ? 'success' : undefined">{{ t(row(item).sent ? 'stockNotifications.sent.yes' : 'stockNotifications.sent.no') }}</v-chip>
      <span v-if="row(item).sentAt" class="d-block text-body-2 text-medium-emphasis">{{ formatDateTime(row(item).sentAt, locale) }}</span>
    </template>
  </ResourceList>
</template>
