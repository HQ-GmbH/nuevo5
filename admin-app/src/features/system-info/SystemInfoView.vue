<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// System information in tabs; every tab loads its own data when it is opened (docs/backend/system-info.md).
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByModule } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import FilesTab from './FilesTab.vue';
import LibrariesTab from './LibrariesTab.vue';
import PathsTab from './PathsTab.vue';
import PhpTab from './PhpTab.vue';
import ServerTab from './ServerTab.vue';
import { useTabs } from './tabs';
import VersionsTab from './VersionsTab.vue';

const TABS = ['server', 'paths', 'files', 'versions', 'libraries', 'php'] as const;

const { t } = useI18n();
const session = useSessionStore();
const { tab, select } = useTabs(() => TABS);

const classicTo = computed(() => {
  const entry = findMenuItemByModule(session.menu, 'Systeminfo', 'Index');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});
</script>

<template>
  <PageHeader :title="t('systemInfo.title')" :subtitle="t('systemInfo.subtitle')" :classic-to="classicTo" />
  <v-tabs :model-value="tab" class="mb-4" show-arrows :aria-label="t('systemInfo.title')" @update:model-value="select">
    <v-tab v-for="name in TABS" :key="name" :value="name">{{ t(`systemInfo.tab.${name}`) }}</v-tab>
  </v-tabs>
  <div class="page">
    <ServerTab v-if="tab === 'server'" />
    <PathsTab v-else-if="tab === 'paths'" />
    <FilesTab v-else-if="tab === 'files'" />
    <VersionsTab v-else-if="tab === 'versions'" />
    <LibrariesTab v-else-if="tab === 'libraries'" />
    <PhpTab v-else />
  </div>
</template>

<style scoped>
.page {
  max-width: 1080px;
}
</style>
