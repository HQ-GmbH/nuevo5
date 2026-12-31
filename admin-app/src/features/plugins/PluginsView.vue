<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Plugins of the shop with their state, safe mode and the way to upload a plugin. Opening the page reads the plugin
// directories again, as the plugin manager of the classic backend does.
import { mdiShieldAlertOutline, mdiUpload } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PluginListItem, PluginSafeMode } from '../../api/types/plugins';
import { askToClearCaches } from '../../clearCaches';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { pagesOf } from '../../extensions/registry';
import { extensions } from '../../extensions/state';
import { formatDateTime } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { oneAtATime, usePluginActions, usePluginTrial } from './management';
import PluginMessageAlert from './PluginMessageAlert.vue';
import PluginPageLinks from './PluginPageLinks.vue';
import PluginSdkNote from './PluginSdkNote.vue';

type View = 'all' | 'active' | 'inactive' | 'notInstalled' | 'updates' | 'system';

const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const { busy, message, run, fail, finish, reloadIfNeeded, switchOff } = usePluginActions();
const trial = usePluginTrial();
const once = oneAtATime();

/** As in the classic plugin manager */
const SAFE_MODE_CACHES = ['config', 'router', 'template', 'theme', 'http', 'proxy'] as const;

const list = ref<{ reload: () => Promise<void> } | null>(null);
const view = ref<View>('all');
const safeMode = ref<PluginSafeMode | null>(null);
const uploads = ref(false);
const reading = ref(true);

/** Every view hides the parts the shop itself needs, except the last one. */
const VIEWS: Record<View, Record<string, string>> = {
  all: { 'filter[managed]': '1' },
  active: { 'filter[managed]': '1', 'filter[active]': '1' },
  inactive: { 'filter[managed]': '1', 'filter[installed]': '1', 'filter[active]': '0' },
  notInstalled: { 'filter[managed]': '1', 'filter[installed]': '0' },
  updates: { 'filter[managed]': '1', 'filter[updateAvailable]': '1' },
  system: { 'filter[managed]': '0' },
};
const columns = computed(() => [
  view.value === 'system'
    ? { key: 'label', title: t('plugins.label') }
    : { key: 'label', title: t('plugins.label'), link: (item: Record<string, unknown>) => ({ name: 'plugin', params: { name: plugin(item).name } }) },
  { key: 'name', title: t('plugins.name') },
  { key: 'version', title: t('plugins.version') },
  { key: 'author', title: t('plugins.author') },
  { key: 'active', title: t('plugins.status') },
  { key: 'installedAt', title: t('plugins.installedAt') },
  { key: 'hasConfig', title: t('plugins.config') },
]);
const canInstall = computed(() => session.can('pluginmanager', 'install'));
const canUpload = computed(() => uploads.value && session.can('pluginmanager', 'upload'));
const classicEntry = computed(() => findMenuItemByController(session.menu, 'PluginManager'));

onMounted(async () => {
  void loadSafeMode();
  session.api().get<{ enabled: boolean }>('/plugin-uploads').then((info) => { uploads.value = info.enabled; }).catch(() => undefined);
  try {
    await session.api().post('/plugins/refresh');
    await list.value?.reload();
  } catch (error) {
    fail(error);
  } finally {
    reading.value = false;
  }
});

/** Rows of the generic list are plain records; this list shows plugins. */
function plugin(row: Record<string, unknown>): PluginListItem {
  return row as unknown as PluginListItem;
}

function state(item: PluginListItem): { text: string; color?: string } {
  if (!item.installed) {
    return { text: t('plugins.notInstalled') };
  }
  if (item.inSafeMode) {
    return { text: t('pluginManage.state.safeMode'), color: 'warning' };
  }

  return item.active ? { text: t('plugins.active'), color: 'success' } : { text: t('plugins.inactive') };
}

async function loadSafeMode(): Promise<void> {
  safeMode.value = await session.api().get<PluginSafeMode>('/plugin-safe-mode').catch(() => null);
}

const switchSafeMode = once(async () => {
  const enabled = safeMode.value?.enabled !== true;
  const names = (enabled ? safeMode.value?.active : safeMode.value?.switchedOff) ?? [];
  const confirmed = await ask({
    title: t(enabled ? 'pluginSafeMode.onTitle' : 'pluginSafeMode.offTitle'),
    text: t(enabled ? 'pluginSafeMode.onText' : 'pluginSafeMode.offText', { names: names.map((entry) => entry.label).join(', ') }),
    warning: enabled ? undefined : await trial.check(),
    confirmLabel: t(enabled ? 'pluginSafeMode.on' : 'pluginSafeMode.off'),
  });
  if (!confirmed) {
    return;
  }
  const result = await run('safeMode', () => session.api().put<PluginSafeMode>('/plugin-safe-mode', { enabled }));
  await list.value?.reload();
  if (result === null) {
    await loadSafeMode();
    return;
  }
  safeMode.value = result;
  await finish([], t(enabled ? 'pluginSafeMode.isOn' : 'pluginSafeMode.isOff'), false);
  const failed = result.failed ?? [];
  if (failed.length > 0) {
    message.value = {
      type: 'warning',
      text: t(enabled ? 'pluginSafeMode.onFailed' : 'pluginSafeMode.offFailed'),
      detail: failed.map((entry) => `${entry.label}${entry.reason ? `: ${entry.reason}` : ''}`).join('\n'),
    };
    if (!enabled && result.enabled) {
      message.value.text = `${t('pluginSafeMode.offPartly')} ${message.value.text}`;
    }
  }
  // Also the theme and the addresses: plugins add styles, scripts and routes
  await askToClearCaches(SAFE_MODE_CACHES);
  await reloadIfNeeded();
});

async function rescue(name: string): Promise<void> {
  await switchOff(name);
  await Promise.all([list.value?.reload(), loadSafeMode()]);
  await reloadIfNeeded();
}
</script>

<template>
  <PageHeader
    :title="t('plugins.title')"
    :subtitle="t('pluginManage.intro')"
    preview
    :classic-to="classicEntry ? { name: 'legacy', params: { id: String(classicEntry.id) } } : null"
  >
    <template v-if="canUpload" #actions>
      <v-btn color="primary" variant="flat" :prepend-icon="mdiUpload" :to="{ name: 'plugin-upload' }">{{ t('pluginUpload.open') }}</v-btn>
    </template>
  </PageHeader>
  <PluginMessageAlert :message="message" :busy="busy === 'rescue'" @switch-off="rescue" />
  <v-alert v-if="!extensions.enabled" type="info" variant="tonal" density="compact" class="mb-4">{{ t('extensions.disabled') }}</v-alert>
  <v-alert v-if="safeMode?.enabled" type="warning" variant="tonal" class="mb-4">
    <p>{{ t('pluginSafeMode.active', { names: safeMode.switchedOff.map((entry) => entry.label).join(', ') }) }}</p>
    <v-btn v-if="canInstall" class="mt-2" size="small" variant="flat" color="primary" :loading="busy === 'safeMode'" @click="switchSafeMode">{{ t('pluginSafeMode.off') }}</v-btn>
  </v-alert>

  <v-btn-toggle v-model="view" mandatory density="comfortable" variant="outlined" color="primary" class="views mb-3" :aria-label="t('pluginManage.show')">
    <v-btn v-for="(_filter, name) in VIEWS" :key="name" :value="name">{{ t(`pluginManage.view.${name}`) }}</v-btn>
  </v-btn-toggle>
  <p v-if="view === 'system'" class="text-body-2 mb-3">{{ t('pluginManage.systemHint') }}</p>
  <v-progress-linear v-if="reading" indeterminate color="primary" height="2" :aria-label="t('pluginManage.reading')" />
  <ResourceList ref="list" resource="/plugins" item-key="name" :columns="columns" :extra-query="VIEWS[view]" exportable :empty-text="t(`pluginManage.empty.${view}`)">
    <template #item.version="{ item }">
      {{ plugin(item).version }}
      <v-chip v-if="plugin(item).updateAvailable" size="x-small" color="primary" variant="tonal" class="ms-1">{{ t('pluginManage.updateTo', { version: plugin(item).updateVersion }) }}</v-chip>
    </template>
    <template #item.active="{ item }">
      <v-chip size="small" :color="state(plugin(item)).color" variant="tonal">{{ state(plugin(item)).text }}</v-chip>
      <PluginSdkNote v-if="plugin(item).active" :note="plugin(item).extension" />
    </template>
    <template #item.installedAt="{ item }">{{ formatDateTime(plugin(item).installedAt, locale) }}</template>
    <template #item.hasConfig="{ item }">
      <router-link v-if="plugin(item).hasConfig && plugin(item).installed" :to="{ name: 'plugin-config', params: { name: plugin(item).name } }">{{ t('plugins.configure') }}</router-link>
      <template v-else-if="pagesOf(plugin(item).name, session.canAny).length === 0">–</template>
      <PluginPageLinks :plugin="plugin(item).name" />
    </template>
  </ResourceList>

  <v-card v-if="canInstall && safeMode && !safeMode.enabled" tag="section" variant="outlined" class="mt-6">
    <v-card-title tag="h2" class="text-wrap"><v-icon :icon="mdiShieldAlertOutline" class="me-2" aria-hidden="true" />{{ t('pluginSafeMode.title') }}</v-card-title>
    <v-card-text>
      <p>{{ t('pluginSafeMode.text') }}</p>
      <v-btn v-if="safeMode.active.length > 0" class="mt-3" variant="tonal" :loading="busy === 'safeMode'" @click="switchSafeMode">{{ t('pluginSafeMode.on') }}</v-btn>
      <p v-else class="mt-3">{{ t('pluginSafeMode.nothing') }}</p>
      <p class="mt-3"><router-link :to="{ name: 'plugin-rescue' }">{{ t('pluginRescue.open') }}</router-link> – {{ t('pluginRescue.when') }}</p>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.views {
  flex-wrap: wrap;
  height: auto;
}
.views :deep(.v-btn) {
  min-height: 40px;
}
</style>
