<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Tasks the shop does by itself: whether the server calls them, and the list with their states.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CronjobListItem } from '../../api/types/system-info';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { formatDateTime } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import CronSetup from './CronSetup.vue';
import { stateColor } from './cronjobs';
import { useCronjobTexts } from './cronjobTexts';

const { t } = useI18n();
const session = useSessionStore();
const { intervalText } = useCronjobTexts();
const list = ref<{ reload: () => void } | null>(null);

const classicTo = computed(() => {
  const entry = findMenuItemByController(session.menu, 'Config');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});
const columns = computed(() => [
  { key: 'title', title: t('cronjobs.name'), link: (item: CronjobListItem) => ({ name: 'cronjob', params: { id: item.id } }) },
  { key: 'state', title: t('cronjobs.stateTitle') },
  { key: 'interval', title: t('cronjobs.interval') },
  { key: 'lastStartAt', title: t('cronjobs.lastStart'), format: 'datetime' as const },
  { key: 'nextRunAt', title: t('cronjobs.nextRun'), format: 'datetime' as const },
]);
const filters = computed(() => [{ key: 'active', title: t('cronjobs.active') }]);
</script>

<template>
  <PageHeader :title="t('cronjobs.title')" :subtitle="t('cronjobs.subtitle')" :classic-to="classicTo">
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'cronjob-new' }">{{ t('cronjobs.create') }}</v-btn>
    </template>
  </PageHeader>
  <CronSetup @refresh="list?.reload()" />
  <h2 class="mt-6 mb-2">{{ t('cronjobs.listTitle') }}</h2>
  <ResourceList
    ref="list"
    resource="/cronjobs"
    item-key="id"
    :columns="columns"
    :renamed-columns="{ name: 'title' }"
    :filters="filters"
    :search-label="t('cronjobs.search')"
    url-state=""
    exportable
    :empty-text="t('cronjobs.empty')"
  >
    <template #[`item.title`]="{ item }">
      <router-link :to="{ name: 'cronjob', params: { id: (item as CronjobListItem).id } }">{{ (item as CronjobListItem).title }}</router-link>
      <div v-if="(item as CronjobListItem).plugin && (item as CronjobListItem).origin === 'plugin'" class="text-body-2 text-medium-emphasis">{{ (item as CronjobListItem).plugin }}</div>
    </template>
    <template #[`item.state`]="{ item }">
      <v-chip size="small" variant="tonal" :color="stateColor((item as CronjobListItem).state)">{{ t(`cronjobs.state.${(item as CronjobListItem).state}`) }}</v-chip>
    </template>
    <template #[`item.interval`]="{ item }">{{ intervalText((item as CronjobListItem).interval) }}</template>
    <template #[`item.nextRunAt`]="{ item }">{{ (item as CronjobListItem).active ? formatDateTime((item as CronjobListItem).nextRunAt) : '–' }}</template>
  </ResourceList>
</template>
