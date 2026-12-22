<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Changes made in the backend, and the technical messages of the shop. Both have a right of their own.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByModule } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import BackendLog from './BackendLog.vue';
import SystemLog from './SystemLog.vue';
import { useTabs } from './tabs';

type Tab = 'changes' | 'messages';

const { t } = useI18n();
const session = useSessionStore();
const tabs = computed<Tab[]>(() => [
  ...(session.can('log', 'read') ? ['changes' as const] : []),
  ...(session.can('log', 'system') ? ['messages' as const] : []),
]);
const { tab, select } = useTabs(() => tabs.value);

const classicTo = computed(() => {
  const entry = findMenuItemByModule(session.menu, 'Log', 'Index');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});
</script>

<template>
  <PageHeader :title="t('sysLogs.title')" :subtitle="t('sysLogs.subtitle')" :classic-to="classicTo" />
  <v-alert v-if="tabs.length === 0" type="warning" variant="tonal">{{ t('sysLogs.forbidden') }}</v-alert>
  <template v-else>
    <v-tabs :model-value="tab" class="mb-4" show-arrows :aria-label="t('sysLogs.title')" @update:model-value="select">
      <v-tab v-for="name in tabs" :key="name" :value="name">{{ t(`sysLogs.tab.${name}`) }}</v-tab>
    </v-tabs>
    <BackendLog v-if="tab === 'changes'" />
    <SystemLog v-else />
  </template>
</template>
