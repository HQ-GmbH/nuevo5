<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Plugins (C2b): first use of the generic list. Installing and updating stay in the plugin manager of the
// classic backend for now.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { PluginListItem } from '../../api/types/plugins';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import ShellLayout from '../../layouts/ShellLayout.vue';
import { formatDateTime } from '../integration-tokens/integrationTokens';
import { useSessionStore } from '../../stores/session';

const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();

const columns = computed(() => [
  { key: 'label', title: t('plugins.label') },
  { key: 'name', title: t('plugins.name') },
  { key: 'version', title: t('plugins.version') },
  { key: 'author', title: t('plugins.author') },
  { key: 'active', title: t('plugins.status') },
  { key: 'installedAt', title: t('plugins.installedAt') },
  { key: 'hasConfig', title: t('plugins.config') },
]);
const booleanFilters = computed(() => [
  { key: 'active', title: t('plugins.active') },
  { key: 'installed', title: t('plugins.installed') },
  { key: 'hasConfig', title: t('plugins.config') },
]);
const pluginManagerEntry = computed(() => findMenuItemByController(session.menu, 'PluginManager'));

/** Rows of the generic list are plain records; this list shows plugins. */
function plugin(row: Record<string, unknown>): PluginListItem {
  return row as unknown as PluginListItem;
}

function openConfig(row: Record<string, unknown>): void {
  const item = plugin(row);
  if (item.hasConfig && item.installed) {
    void router.push({ name: 'plugin-config', params: { name: item.name } });
  }
}
</script>

<template>
  <ShellLayout>
    <PageHeader
      :title="t('plugins.title')"
      :subtitle="t('plugins.intro')"
      :classic-to="pluginManagerEntry ? { name: 'legacy', params: { id: String(pluginManagerEntry.id) } } : null"
      :classic-label="t('plugins.manager')"
    />
    <ResourceList resource="/plugins" item-key="name" :columns="columns" :boolean-filters="booleanFilters" clickable @select="openConfig">
      <template #item.active="{ item }">
        <v-chip size="small" :color="plugin(item).active ? 'success' : undefined" variant="tonal">
          {{ !plugin(item).installed ? t('plugins.notInstalled') : plugin(item).active ? t('plugins.active') : t('plugins.inactive') }}
        </v-chip>
      </template>
      <template #item.installedAt="{ item }">{{ formatDateTime(plugin(item).installedAt, locale) }}</template>
      <template #item.hasConfig="{ item }">
        <router-link v-if="plugin(item).hasConfig && plugin(item).installed" :to="{ name: 'plugin-config', params: { name: plugin(item).name } }" @click.stop>
          {{ t('plugins.configure') }}
        </router-link>
      </template>
    </ResourceList>
  </ShellLayout>
</template>
