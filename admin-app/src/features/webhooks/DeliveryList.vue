<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Log of the messages, of all webhooks or of one, and sending them again.
import { mdiAlertCircleOutline, mdiCheckCircleOutline, mdiClockOutline, mdiSendOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Webhook, WebhookDelivery, WebhookEventType } from '../../api/types/webhooks';
import ResourceList from '../../components/ResourceList.vue';
import { problemKey } from '../../composables/useSave';
import { focusIfLost } from '../../focus';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { MAX_RESEND } from './webhooks';

const props = defineProps<{
  types: readonly WebhookEventType[];
  /** Only the messages of this webhook */
  webhookId?: number;
  /** To choose from, if the list shows the messages of all */
  webhooks?: readonly Webhook[];
}>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const canResend = computed(() => session.can('webhooks', 'update'));

const STATES = {
  open: { icon: mdiClockOutline, color: 'info' },
  done: { icon: mdiCheckCircleOutline, color: 'success' },
  failed: { icon: mdiAlertCircleOutline, color: 'error' },
} as const;
const TEST = 'webhook.test';

const columns = computed(() => [
  { key: 'createdAt', title: t('webhooks.log.createdAt'), format: 'datetime' as const },
  ...(props.webhookId === undefined ? [{ key: 'webhook', title: t('webhooks.log.webhook') }] : []),
  { key: 'type', title: t('webhooks.log.type') },
  { key: 'recordIds', title: t('webhooks.log.records') },
  { key: 'status', title: t('webhooks.log.status') },
  { key: 'error', title: t('webhooks.log.result'), exportColumns: [{ key: 'error', title: t('webhooks.log.result') }, { key: 'responseStatus', title: t('webhooks.log.responseStatus') }] },
  { key: 'attempts', title: t('webhooks.log.attempts'), format: 'number' as const },
  { key: 'durationMs', title: t('webhooks.log.duration'), format: 'number' as const },
  { key: 'finishedAt', title: t('webhooks.log.finishedAt'), format: 'datetime' as const },
  { key: 'messageId', title: t('webhooks.log.messageId') },
]);
const filters = computed(() => [
  ...(props.webhookId === undefined ? [{ key: 'webhookId', title: t('webhooks.log.webhook'), type: 'select' as const, options: (props.webhooks ?? []).map(({ id, name }) => ({ value: id, label: name })) }] : []),
  { key: 'status', title: t('webhooks.log.status'), type: 'select' as const, options: (['open', 'done', 'failed'] as const).map((value) => ({ value, label: t(`webhooks.log.state.${value}`) })) },
  { key: 'type', title: t('webhooks.log.type'), type: 'select' as const, options: [...props.types.map(({ type, label }) => ({ value: type, label })), { value: TEST, label: t('webhooks.log.test') }] },
  { key: 'createdAt', title: t('webhooks.log.createdAt') },
]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const sending = ref(false);
const message = ref<{ type: 'success' | 'info' | 'error'; text: string } | null>(null);
const alert = ref<{ $el: HTMLElement } | null>(null);

function row(item: Record<string, unknown>): WebhookDelivery {
  return item as unknown as WebhookDelivery;
}
function typeLabel(type: string): string {
  return type === TEST ? t('webhooks.log.test') : props.types.find((item) => item.type === type)?.label ?? type;
}
/** A test message names no record. */
function records({ type, recordIds }: WebhookDelivery): string {
  const shown = recordIds.slice(0, 5).join(', ');
  if (type === TEST) {
    return '–';
  }

  return recordIds.length > 5 ? `${shown} ${t('webhooks.log.moreRecords', { n: formatNumber(recordIds.length - 5, 0, locale.value) })}` : shown;
}
function result({ error, responseStatus, status }: WebhookDelivery): string {
  if (error !== null) {
    return t(te(`webhooks.error.${error}`) ? `webhooks.error.${error}` : 'webhooks.error.unknown', { status: responseStatus ?? '–' });
  }

  return status === 'done' ? t('webhooks.log.accepted', { status: responseStatus ?? '–' }) : '';
}

async function resend(): Promise<void> {
  if (sending.value) {
    return;
  }
  const ids = selected.value.map(Number);
  let sent = 0;
  sending.value = true;
  message.value = null;
  try {
    let count = 0;
    while (sent < ids.length) {
      count += (await session.api().post<{ count: number }>('/webhook-deliveries/resend', { ids: ids.slice(sent, sent + MAX_RESEND) })).count;
      sent += MAX_RESEND;
    }
    message.value = count > 0
      ? { type: 'success', text: t('webhooks.log.resent', { n: formatNumber(count, 0, locale.value) }, count) }
      : { type: 'info', text: t('webhooks.log.nothingResent') };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    sending.value = false;
    // also after an error: a part may wait again already
    await list.value?.reload();
    // reload() clears the selection: what was not sent stays ticked
    selected.value = ids.slice(sent);
    // without a selection its bar is gone, and the button in it that had the focus
    void focusIfLost(() => alert.value?.$el);
  }
}

defineExpose({ reload: async () => list.value?.reload() });
</script>

<template>
  <p class="intro">{{ t('webhooks.log.intro') }} <template v-if="canResend">{{ t('webhooks.log.introResend') }}</template></p>
  <v-alert v-if="message" ref="alert" tabindex="-1" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'error' ? 'alert' : 'status'">{{ message.text }}</v-alert>
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/webhook-deliveries"
    item-key="id"
    :columns="columns"
    :hidden-columns="['attempts', 'durationMs', 'finishedAt', 'messageId']"
    :filters="filters"
    :operator-filters="webhookId === undefined ? undefined : { webhookId: { eq: webhookId } }"
    :url-state="webhookId === undefined ? '' : undefined"
    :search-label="t('webhooks.log.search')"
    :empty-text="t('webhooks.log.empty')"
    column-chooser
    exportable
    :selectable="canResend"
  >
    <template #bulk>
      <v-btn variant="tonal" size="small" :prepend-icon="mdiSendOutline" :loading="sending" @click="resend">{{ t('webhooks.log.resend') }}</v-btn>
    </template>
    <template #item.webhook="{ item }">
      <router-link :to="{ name: 'webhook', params: { id: String(row(item).webhookId) } }">{{ row(item).webhook }}</router-link>
    </template>
    <template #item.type="{ item }">{{ typeLabel(row(item).type) }}</template>
    <template #item.recordIds="{ item }">{{ records(row(item)) }}</template>
    <template #item.status="{ item }">
      <v-chip size="small" variant="tonal" :color="STATES[row(item).status].color" :prepend-icon="STATES[row(item).status].icon">{{ t(`webhooks.log.state.${row(item).status}`) }}</v-chip>
    </template>
    <template #item.error="{ item }">
      {{ result(row(item)) }}
      <span v-if="row(item).nextAttemptAt && row(item).attempts > 0" class="d-block text-body-2 text-medium-emphasis">{{ t('webhooks.log.nextAttempt', { date: formatDateTime(row(item).nextAttemptAt, locale) }) }}</span>
    </template>
  </ResourceList>
</template>

<style scoped>
.intro {
  max-width: 80ch;
}
</style>
