<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Logged mails with search and filters; deleting several at once.
import { mdiDeleteOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { MailLogEntry } from '../../api/types/mail-log';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { chunks } from '../manufacturers/manufacturers';
import { useTemplateNames } from '../mail-templates/useTemplateNames';

const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();
const names = useTemplateNames();

const columns = computed(() => [
  { key: 'sentAt', title: t('mailLog.column.sentAt'), format: 'datetime' as const },
  { key: 'subject', title: t('mailLog.column.subject') },
  { key: 'sender', title: t('mailLog.column.sender') },
  { key: 'recipients', title: t('mailLog.column.recipients') },
  { key: 'template', title: t('mailLog.column.template') },
  ...(session.can('order', 'read') ? [{ key: 'orderNumber', title: t('mailLog.column.order') }] : []),
  { key: 'shop', title: t('mailLog.column.shop') },
]);
const filters = computed(() => [
  { key: 'sentAt', title: t('mailLog.column.sentAt') },
  { key: 'subject', title: t('mailLog.filter.subject') },
  { key: 'sender', title: t('mailLog.filter.sender') },
  { key: 'recipient', title: t('mailLog.filter.recipient') },
  ...(session.can('order', 'read') ? [{ key: 'orderNumber', title: t('mailLog.filter.order') }] : []),
  { key: 'shopId', title: t('mailLog.column.shop'), entity: 'shop' },
]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const deleting = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

function row(item: Record<string, unknown>): MailLogEntry {
  return item as unknown as MailLogEntry;
}
function templateName(name: string): string {
  return names({ name, label: null, group: 'system' }).title;
}

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  message.value = null;
  if (!(await ask({ title: t('mailLog.delete.title', ids.length), text: t('mailLog.delete.text'), confirmLabel: t('mailLog.delete.confirm'), danger: true }))) {
    return;
  }
  deleting.value = true;
  try {
    let deleted = 0;
    for (const part of chunks(ids, 500)) {
      deleted += (await session.api().post<{ deleted: number }>('/mail-log/delete', { ids: part })).deleted;
    }
    message.value = { type: 'success', text: t('mailLog.delete.done', deleted) };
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
  <!-- no url-state: addresses must not end up in the history -->
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/mail-log"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t(session.can('order', 'read') ? 'mailLog.searchOrder' : 'mailLog.search')"
    :empty-text="t('mailLog.empty')"
    column-chooser
    exportable
    :selectable="session.can('maillog', 'manage')"
    clickable
    @select="(item) => router.push({ name: 'mail-log-mail', params: { id: String(row(item).id) } })"
  >
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="deleteSelected">{{ t('mailLog.delete.confirm') }}</v-btn>
    </template>
    <template #item.subject="{ item }">
      <router-link :to="{ name: 'mail-log-mail', params: { id: String(row(item).id) } }" @click.stop>{{ row(item).subject || t('mailLog.noSubject') }}</router-link>
    </template>
    <template #item.recipients="{ item }">{{ row(item).recipients.join(', ') }}</template>
    <template #item.template="{ item }">
      <template v-if="row(item).template">{{ templateName(row(item).template ?? '') }}</template>
    </template>
    <template #item.orderNumber="{ item }">
      <router-link v-if="row(item).orderId !== null" :to="{ name: 'order', params: { id: String(row(item).orderId) } }" @click.stop>{{ row(item).orderNumber }}</router-link>
    </template>
  </ResourceList>
</template>
