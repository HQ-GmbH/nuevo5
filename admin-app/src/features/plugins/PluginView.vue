<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One plugin: what it does, its state and everything that can be done with it, with the consequences before each step.
import { computed, inject, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { PluginActionResult, PluginConsequence, PluginDetails, PluginUpload } from '../../api/types/plugins';
import PageHeader from '../../components/PageHeader.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { type AdminConfig, apiUrl } from '../../config';
import ExtensionProblems from '../../extensions/ExtensionProblems.vue';
import { formatDate, formatDateTime } from '../../format';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { actionPath, oneAtATime, type PluginAction, reinstallSteps, usePluginActions, usePluginTrial } from './management';
import PluginMessageAlert from './PluginMessageAlert.vue';
import PluginMore from './PluginMore.vue';

const props = defineProps<{ name: string }>();
const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const config = inject<AdminConfig | null>('config', null);
const ask = useConfirm();
const { busy, message, run, finish, reloadIfNeeded, switchOff } = usePluginActions();
const trial = usePluginTrial();
const once = oneAtATime();

const plugin = ref<PluginDetails | null>(null);
const loadError = ref<string | null>(null);
const uninstallOpen = ref(false);
returnFocus(uninstallOpen);
const cancelButton = ref<{ $el: HTMLElement } | null>(null);
const keepData = ref(true);
const step = ref<string | null>(null);

const icon = computed(() => (config !== null && plugin.value?.hasIcon ? apiUrl(config, `/plugins/${encodeURIComponent(plugin.value.name)}/icon`) : null));
const canInstall = computed(() => session.can('pluginmanager', 'install'));
const canUpdate = computed(() => session.can('pluginmanager', 'update'));
const canUpload = computed(() => session.can('pluginmanager', 'upload'));
const canConfigure = computed(() => session.can('config', 'read'));
const state = computed(() => {
  const value = plugin.value;
  if (value === null || !value.installed) {
    return { text: t('plugins.notInstalled'), hint: t('pluginManage.hint.notInstalled'), color: undefined };
  }
  if (value.inSafeMode) {
    return { text: t('pluginManage.state.safeMode'), hint: t('pluginManage.hint.safeMode'), color: 'warning' };
  }

  return value.active
    ? { text: t('plugins.active'), hint: t('pluginManage.hint.active'), color: 'success' }
    : { text: t('plugins.inactive'), hint: t('pluginManage.hint.inactive'), color: undefined };
});
/** What an uninstallation removes in any case */
const removed = computed(() => (['cronJobs', 'menuEntries', 'themes'] as PluginConsequence[])
  .filter((key) => (plugin.value?.consequences[key] ?? 0) > 0)
  .map((key) => t(`pluginManage.consequence.${key}`, { count: plugin.value?.consequences[key] ?? 0 })));
/** Elements in shopping worlds belong to the data of the plugin */
const elements = computed(() => plugin.value?.consequences.shoppingWorldElements ?? 0);
const lostElements = computed(() => (elements.value > 0 ? t('pluginManage.loseElements', { count: elements.value }) : ''));

onMounted(load);
watch(() => props.name, load);

async function load(): Promise<void> {
  loadError.value = null;
  try {
    plugin.value = await session.api().get<PluginDetails>(`/plugins/${encodeURIComponent(props.name)}/details`);
  } catch (error) {
    noteMissing(error);
    plugin.value = null;
    loadError.value = error instanceof ApiError && error.status === 404 ? t('pluginManage.unknown') : t(problemKey(error instanceof ApiError ? error.problem : { type: '', title: '', status: 500 }));
  }
}

/** One or more requests, then the present state, the message and the caches. */
async function act(id: string, steps: Array<{ action: PluginAction; body?: Record<string, boolean> }>, text: string): Promise<boolean> {
  const results: PluginActionResult[] = [];
  const done = await run(id, async () => {
    for (const { action, body } of steps) {
      step.value = steps.length > 1 ? t(`pluginManage.step.${action}`) : null;
      results.push(await session.api().post<PluginActionResult>(actionPath(props.name, action), body));
    }
    return true;
  }, props.name);
  step.value = null;
  await load();
  if (done === null) {
    if (results.length > 0 && message.value !== null) {
      message.value.text = `${t('pluginManage.stopped')} ${message.value.text}`;
    }
    return false;
  }
  await finish(results, text);

  return true;
}

/** Question if other active plugins need this one; null: cancelled. */
async function confirmDependents(): Promise<{ force?: boolean } | null> {
  const names = plugin.value?.requiredBy ?? [];
  if (names.length === 0) {
    return {};
  }
  const confirmed = await ask({
    title: t('pluginManage.requiredByTitle'),
    text: t('pluginManage.requiredByText', { names: names.map((entry) => entry.label).join(', ') }),
    confirmLabel: t('pluginManage.continueAnyway'),
    danger: true,
  });

  return confirmed ? { force: true } : null;
}

async function install(): Promise<void> {
  if (await ask({ title: t('pluginManage.installTitle', { label: plugin.value?.label ?? '' }), text: t('pluginManage.installText'), confirmLabel: t('pluginManage.action.install') })) {
    await act('install', [{ action: 'install' }], t('pluginManage.done.install'));
  }
}

/** Plugins with Bootstrap.php are never tried, see docs/backend/plugin-management.md. */
async function trialWarning(): Promise<string | undefined> {
  return plugin.value?.format === 'plugin' ? trial.check() : undefined;
}

/** Only a question if the server cannot try the plugin beforehand. */
const activate = once(async () => {
  const warning = await trialWarning();
  if (warning === undefined || await ask({ title: t('pluginManage.activateTitle', { label: plugin.value?.label ?? '' }), text: t('pluginManage.activateText'), warning, confirmLabel: t('pluginManage.action.activate') })) {
    await act('activate', [{ action: 'activate' }], t('pluginManage.done.activate'));
  }
});

async function deactivate(): Promise<void> {
  const force = await confirmDependents();
  if (force !== null) {
    await act('deactivate', [{ action: 'deactivate', body: force }], t('pluginManage.done.deactivate'));
  }
}

const update = once(async () => {
  const value = plugin.value;
  if (value && await ask({
    title: t('pluginManage.updateTitle', { label: value.label, version: value.updateVersion ?? '' }),
    text: t('pluginManage.updateText'),
    warning: await trialWarning(),
    confirmLabel: t('pluginManage.action.update'),
  })) {
    await act('update', [{ action: 'update' }], t('pluginManage.done.update'));
  }
});

function openUninstall(): void {
  keepData.value = plugin.value?.can.keepData === true;
  uninstallOpen.value = true;
}

/** As in ConfirmDialog: Enter alone never uninstalls. */
function focusCancel(): void {
  cancelButton.value?.$el.focus();
}

async function uninstall(): Promise<void> {
  uninstallOpen.value = false;
  // The dialog names the plugins that need this one
  const body = { keepData: keepData.value, ...((plugin.value?.requiredBy.length ?? 0) > 0 ? { force: true } : {}) };
  await act('uninstall', [{ action: 'uninstall', body }], t(keepData.value ? 'pluginManage.done.uninstallKept' : 'pluginManage.done.uninstall'));
}

const reinstall = once(async () => {
  const value = plugin.value;
  if (value && await ask({
    title: t('pluginManage.reinstallTitle', { label: value.label }),
    text: [
      t(value.can.keepData ? 'pluginManage.reinstallKeep' : 'pluginManage.reinstallLose'),
      value.can.keepData ? '' : lostElements.value,
      removed.value.length > 0 ? t('pluginManage.alsoRemoved', { list: removed.value.join(', ') }) : '',
    ].filter(Boolean).join(' '),
    warning: value.active ? await trialWarning() : undefined,
    confirmLabel: t('pluginManage.action.reinstall'),
    danger: !value.can.keepData,
    requireText: value.can.keepData ? undefined : value.name,
  })) {
    await act('reinstall', reinstallSteps(value), t('pluginManage.done.reinstall'));
  }
});

async function remove(): Promise<void> {
  const value = plugin.value;
  if (!value || !await ask({ title: t('pluginManage.deleteTitle', { label: value.label }), text: `${t('pluginManage.deleteText')} ${lostElements.value}`.trim(), confirmLabel: t('pluginManage.action.delete'), danger: true })) {
    return;
  }
  const deleted = await run('delete', async () => {
    await session.api().delete(`/plugins/${encodeURIComponent(value.name)}`);
    return true;
  });
  if (deleted) {
    await router.push({ name: 'plugins' });
  }
}

/** Package of a source (extension point): the same check as an upload, on the page for uploads. */
async function fetchPackage(source: string, version: string): Promise<void> {
  const upload = await run(`package-${source}`, () => session.api().post<PluginUpload>('/plugin-uploads/source', { source, plugin: props.name, version }));
  if (upload) {
    await router.push({ name: 'plugin-upload', query: { upload: upload.id } });
  }
}

async function rescue(name: string): Promise<void> {
  await switchOff(name);
  await load();
  await reloadIfNeeded();
}
</script>

<template>
  <PageHeader :title="plugin?.label ?? name" :subtitle="plugin?.author ? t('pluginManage.by', { author: plugin.author }) : undefined" preview>
    <template v-if="plugin?.hasConfig && plugin.installed && canConfigure" #actions>
      <v-btn variant="tonal" color="primary" :to="{ name: 'plugin-config', params: { name } }">{{ t('plugins.configure') }}</v-btn>
    </template>
  </PageHeader>
  <p class="mb-4"><router-link :to="{ name: 'plugins' }">{{ t('pluginManage.back') }}</router-link></p>
  <v-alert v-if="loadError" type="error" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <PluginMessageAlert :message="message" :busy="busy === 'rescue'" @switch-off="rescue" />
  <ExtensionProblems v-if="plugin?.active" :plugin="name" />

  <div v-if="plugin" class="page">
    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('pluginManage.section.state') }}</v-card-title>
      <v-card-text>
        <p class="d-flex align-center flex-wrap ga-2 mb-2">
          <v-chip size="small" :color="state.color" variant="tonal">{{ state.text }}</v-chip>
          <span>{{ state.hint }}</span>
        </p>
        <v-alert v-if="!plugin.filesPresent" type="warning" variant="tonal" density="compact" class="mb-3">{{ t(plugin.installed ? 'pluginManage.filesMissingInstalled' : 'pluginManage.filesMissing') }}</v-alert>
        <v-alert v-if="plugin.can.update" type="info" variant="tonal" density="compact" class="mb-3">{{ t('pluginManage.updateReady', { installed: plugin.version, version: plugin.updateVersion }) }}</v-alert>
        <div class="d-flex flex-wrap ga-2">
          <v-btn v-if="plugin.can.install && canInstall" color="primary" variant="flat" :loading="busy === 'install'" :disabled="busy !== null" @click="install">{{ t('pluginManage.action.install') }}</v-btn>
          <v-btn v-if="plugin.can.update && canUpdate" color="primary" variant="flat" :loading="busy === 'update'" :disabled="busy !== null" @click="update">{{ t('pluginManage.action.update') }}</v-btn>
          <v-btn v-if="plugin.can.activate && canInstall" color="primary" :variant="plugin.can.update ? 'tonal' : 'flat'" :loading="busy === 'activate'" :disabled="busy !== null" @click="activate">{{ t('pluginManage.action.activate') }}</v-btn>
          <v-btn v-if="plugin.can.deactivate && canInstall" variant="tonal" :loading="busy === 'deactivate'" :disabled="busy !== null" @click="deactivate">{{ t('pluginManage.action.deactivate') }}</v-btn>
        </div>
        <p v-if="busy" class="mt-3" role="status">{{ step ?? t('pluginManage.running') }}</p>
        <p v-if="!canInstall && !canUpdate" class="mt-3">{{ t('pluginManage.readOnly') }}</p>
      </v-card-text>
    </v-card>

    <PluginMore v-if="plugin.active" :plugin="name" />

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('pluginManage.section.about') }}</v-card-title>
      <v-card-text>
        <img v-if="icon" :src="icon" alt="" width="32" height="32" class="mb-2">
        <p class="text mb-3">{{ plugin.description ?? t('pluginManage.noDescription') }}</p>
        <dl class="facts">
          <dt>{{ t('plugins.version') }}</dt><dd>{{ plugin.version ?? '–' }}</dd>
          <dt>{{ t('plugins.name') }}</dt><dd>{{ plugin.name }}</dd>
          <template v-if="plugin.installedAt"><dt>{{ t('plugins.installedAt') }}</dt><dd>{{ formatDateTime(plugin.installedAt, locale) }}</dd></template>
          <template v-if="plugin.updatedAt"><dt>{{ t('pluginManage.updatedAt') }}</dt><dd>{{ formatDateTime(plugin.updatedAt, locale) }}</dd></template>
          <template v-if="plugin.link"><dt>{{ t('pluginManage.website') }}</dt><dd><a :href="plugin.link" target="_blank" rel="noopener noreferrer">{{ plugin.link }}</a></dd></template>
          <template v-if="plugin.licence">
            <dt>{{ t('pluginManage.licence') }}</dt>
            <dd>{{ t(`pluginManage.licenceState.${plugin.licence.state}`) }}<template v-if="plugin.licence.validUntil">{{ ' ' }}({{ t('pluginManage.validUntil', { date: formatDate(plugin.licence.validUntil, locale) }) }})</template><template v-if="plugin.licence.note">{{ ' ' }}– {{ plugin.licence.note }}</template></dd>
          </template>
        </dl>
      </v-card-text>
    </v-card>

    <v-card v-if="plugin.requires.length > 0 || plugin.requiredBy.length > 0" tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('pluginManage.section.dependencies') }}</v-card-title>
      <v-card-text>
        <template v-if="plugin.requires.length > 0">
          <h3>{{ t('pluginManage.requires') }}</h3>
          <ul class="ms-5 mb-3">
            <li v-for="entry in plugin.requires" :key="entry.name">
              {{ entry.label ?? entry.name }}<template v-if="entry.minVersion">{{ ' ' }}{{ t('pluginManage.fromVersion', { version: entry.minVersion }) }}</template><template v-if="entry.maxVersion">{{ ' ' }}{{ t('pluginManage.toVersion', { version: entry.maxVersion }) }}</template>:
              <strong>{{ t(entry.active ? 'plugins.active' : entry.installed ? 'plugins.inactive' : 'plugins.notInstalled') }}</strong>
            </li>
          </ul>
        </template>
        <template v-if="plugin.requiredBy.length > 0">
          <h3>{{ t('pluginManage.requiredBy') }}</h3>
          <ul class="ms-5">
            <li v-for="entry in plugin.requiredBy" :key="entry.name"><router-link :to="{ name: 'plugin', params: { name: entry.name } }">{{ entry.label }}</router-link></li>
          </ul>
        </template>
      </v-card-text>
    </v-card>

    <v-card v-if="plugin.packages.length > 0" tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('pluginManage.section.packages') }}</v-card-title>
      <v-card-text>
        <div v-for="entry in plugin.packages" :key="entry.source" class="mb-3">
          <p>{{ t('pluginManage.offered', { version: entry.version, source: entry.label }) }}</p>
          <p v-if="entry.changes" class="text">{{ entry.changes }}</p>
          <v-btn v-if="entry.newer && canUpload" class="mt-2" size="small" variant="tonal" :loading="busy === `package-${entry.source}`" :disabled="busy !== null" @click="fetchPackage(entry.source, entry.version)">{{ t('pluginManage.fetch') }}</v-btn>
        </div>
      </v-card-text>
    </v-card>

    <v-card v-if="plugin.changelog.length > 0" tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('pluginManage.section.changelog') }}</v-card-title>
      <v-card-text>
        <details v-for="(entry, index) in plugin.changelog" :key="entry.version" :open="index === 0" class="mb-2">
          <summary class="font-weight-medium">{{ t('pluginManage.versionOf', { version: entry.version }) }}</summary>
          <p class="text ms-4 mt-1">{{ entry.changes }}</p>
        </details>
      </v-card-text>
    </v-card>

    <v-card v-if="canInstall && (plugin.can.uninstall || plugin.can.delete)" tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('pluginManage.section.remove') }}</v-card-title>
      <v-card-text>
        <template v-if="plugin.can.uninstall">
          <p>{{ t('pluginManage.reinstallHint') }}</p>
          <v-btn class="mt-2 mb-4" variant="tonal" :loading="busy === 'reinstall'" :disabled="busy !== null" @click="reinstall">{{ t('pluginManage.action.reinstall') }}</v-btn>
          <p>{{ t('pluginManage.uninstallHint') }}</p>
          <v-btn class="mt-2" variant="tonal" color="error" :loading="busy === 'uninstall'" :disabled="busy !== null" @click="openUninstall">{{ t('pluginManage.action.uninstall') }}</v-btn>
        </template>
        <template v-else>
          <p>{{ t(plugin.filesPresent && !plugin.filesWritable ? 'pluginManage.notWritable' : 'pluginManage.deleteHint') }}</p>
          <v-btn v-if="!plugin.filesPresent || plugin.filesWritable" class="mt-2" variant="tonal" color="error" :loading="busy === 'delete'" :disabled="busy !== null" @click="remove">{{ t('pluginManage.action.delete') }}</v-btn>
        </template>
      </v-card-text>
    </v-card>

    <v-dialog v-model="uninstallOpen" max-width="620" persistent scrollable aria-labelledby="uninstall-title" @after-enter="focusCancel">
      <v-card @keydown.esc.stop="uninstallOpen = false">
        <v-card-title id="uninstall-title" tag="h2" class="text-wrap">{{ t('pluginManage.uninstallTitle', { label: plugin.label }) }}</v-card-title>
        <v-card-text>
          <p id="uninstall-data">{{ t('pluginManage.dataQuestion') }}</p>
          <v-radio-group v-model="keepData" aria-labelledby="uninstall-data" hide-details>
            <v-radio :value="true" :disabled="!plugin.can.keepData">
              <template #label><span><strong>{{ t('pluginManage.keep') }}</strong><br>{{ t(plugin.can.keepData ? 'pluginManage.keepText' : 'pluginManage.keepImpossible') }}</span></template>
            </v-radio>
            <v-radio :value="false" class="mt-2">
              <template #label><span><strong>{{ t('pluginManage.lose') }}</strong><br>{{ t('pluginManage.loseText') }}</span></template>
            </v-radio>
          </v-radio-group>
          <template v-if="removed.length > 0">
            <p class="mt-4">{{ t('pluginManage.removedInAnyCase') }}</p>
            <ul class="ms-5"><li v-for="entry in removed" :key="entry">{{ entry }}</li></ul>
          </template>
          <p v-if="elements > 0" class="mt-3">{{ keepData ? t('pluginManage.keepElements', { count: elements }) : lostElements }}</p>
          <p v-if="plugin.consequences.paymentMethods > 0" class="mt-3">{{ t('pluginManage.paymentMethods', { count: plugin.consequences.paymentMethods }) }}</p>
          <v-alert v-if="plugin.requiredBy.length > 0" type="warning" variant="tonal" density="compact" class="mt-4">{{ t('pluginManage.requiredByText', { names: plugin.requiredBy.map((entry) => entry.label).join(', ') }) }}</v-alert>
          <v-alert v-if="!keepData" type="error" variant="tonal" density="compact" class="mt-4">{{ t('pluginManage.loseWarning') }}</v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn ref="cancelButton" @click="uninstallOpen = false">{{ t('confirm.cancel') }}</v-btn>
          <v-btn color="error" variant="flat" @click="uninstall">{{ t(keepData ? 'pluginManage.action.uninstall' : 'pluginManage.uninstallLose') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.page {
  max-width: 960px;
}
.text {
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
}
.facts dt {
  font-weight: 500;
}
.facts dd {
  overflow-wrap: anywhere;
}
</style>
