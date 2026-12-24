<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Receivers of saved changes, the log of the messages, and where messages of other services are set up
// (docs/backend/webhooks.md).
import { mdiPlus } from '@mdi/js';
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { ListPage } from '../../api/types/common';
import type { Webhook, WebhookEventType, WebhookSettings } from '../../api/types/webhooks';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { problemKey } from '../../composables/useSave';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useTabs } from '../system-info/tabs';
import DeliveryList from './DeliveryList.vue';
import WebhookState from './WebhookState.vue';
import WebhookSwitch from './WebhookSwitch.vue';

const TABS = ['webhooks', 'log', 'incoming'] as const;

const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const { tab, select } = useTabs(() => TABS);

const settings = ref<WebhookSettings | null>(null);
const types = ref<WebhookEventType[] | null>(null);
/** All of them, a shop has at most 50: names for the filter of the log */
const webhooks = ref<Webhook[]>([]);
const error = ref<string | null>(null);

async function load(): Promise<void> {
  error.value = null;
  try {
    const [state, events, all] = await Promise.all([
      session.api().get<WebhookSettings>('/webhooks/settings'),
      session.api().get<{ data: WebhookEventType[] }>('/webhooks/event-types'),
      session.api().get<ListPage<Webhook>>('/webhooks?limit=100'),
    ]);
    settings.value = state;
    webhooks.value = all.data;
    types.value = events.data;
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = t(problemKey(e.problem));
  }
}
onMounted(load);

function row(item: Record<string, unknown>): Webhook {
  return item as unknown as Webhook;
}
</script>

<template>
  <PageHeader :title="t('webhooks.title')" :subtitle="t('webhooks.intro')">
    <template #actions>
      <v-btn v-if="session.can('webhooks', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'webhook-new' }">{{ t('webhooks.create') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="error" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ error }}
    <v-btn size="small" variant="text" @click="load">{{ t('webhooks.retry') }}</v-btn>
  </v-alert>

  <v-tabs :model-value="tab" class="mb-4" show-arrows :aria-label="t('webhooks.title')" @update:model-value="select">
    <v-tab v-for="name in TABS" :key="name" :value="name">{{ t(`webhooks.tab.${name}`) }}</v-tab>
  </v-tabs>

  <template v-if="tab === 'webhooks'">
    <WebhookSwitch v-if="settings" :settings="settings" @saved="settings = $event" @reload="load" />
    <ResourceList
      resource="/webhooks"
      item-key="id"
      :columns="[
        { key: 'name', title: t('webhooks.column.name') },
        { key: 'host', title: t('webhooks.column.host') },
        { key: 'events', title: t('webhooks.column.events') },
        { key: 'active', title: t('webhooks.column.state'), exportColumns: [{ key: 'active', title: t('webhooks.column.state') }, { key: 'disabledReason', title: t('webhooks.column.reason') }] },
        { key: 'open', title: t('webhooks.column.open'), format: 'number' },
        { key: 'changedAt', title: t('webhooks.column.changedAt'), format: 'datetime' },
      ]"
      :boolean-filters="[{ key: 'active', title: t('webhooks.column.active') }]"
      url-state=""
      :search-label="t('webhooks.search')"
      :empty-text="t('webhooks.empty')"
      exportable
      clickable
      @select="(item) => router.push({ name: 'webhook', params: { id: String(row(item).id) } })"
    >
      <template #item.name="{ item }">
        <router-link :to="{ name: 'webhook', params: { id: String(row(item).id) } }" @click.stop>{{ row(item).name }}</router-link>
      </template>
      <template #item.events="{ item }">{{ t('webhooks.eventCount', { n: formatNumber(row(item).events.length, 0, locale) }, row(item).events.length) }}</template>
      <template #item.active="{ item }"><WebhookState :webhook="row(item)" /></template>
    </ResourceList>
  </template>
  <!-- the filters of the address need their choices -->
  <DeliveryList v-else-if="tab === 'log' && types" :types="types" :webhooks="webhooks" />
  <v-card v-else-if="tab === 'incoming'" tag="section">
    <v-card-title tag="h2">{{ t('webhooks.incoming.title') }}</v-card-title>
    <v-card-text class="incoming">
      <p>{{ t('webhooks.incoming.text') }}</p>
      <p>{{ t('webhooks.incoming.setup') }}</p>
      <p>{{ t('webhooks.incoming.safety') }}</p>
      <v-btn v-if="session.can('pluginmanager', 'read')" variant="tonal" :to="{ name: 'plugins' }">{{ t('webhooks.incoming.plugins') }}</v-btn>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.incoming {
  max-width: 80ch;
}
</style>
