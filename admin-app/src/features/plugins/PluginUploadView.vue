<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Upload of a plugin in three steps: choose the file, read the result of the checks, put it in place. After that the
// plugin can be installed or updated from here.
import { mdiAlertCircleOutline, mdiCheckCircleOutline, mdiCloseCircleOutline } from '@mdi/js';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { PluginActionResult, PluginCheck, PluginDetails, PluginUpload } from '../../api/types/plugins';
import PageHeader from '../../components/PageHeader.vue';
import { formatFileSize } from '../../format';
import { useSessionStore } from '../../stores/session';
import { actionPath, isAborted, nextStep, usePluginActions, usePluginTrial } from './management';
import PluginMessageAlert from './PluginMessageAlert.vue';

const ICONS = { ok: mdiCheckCircleOutline, warning: mdiAlertCircleOutline, error: mdiCloseCircleOutline } as const;

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const { busy, message, run, fail, finish, reloadIfNeeded, switchOff } = usePluginActions();
const { warning: trialWarning, check: checkTrial } = usePluginTrial();

const file = ref<File | null>(null);
const info = ref<{ enabled: boolean; maxBytes: number } | null>(null);
const upload = ref<PluginUpload | null>(null);
/** The files are in place; the plugin as the shop knows it now */
const placed = ref<PluginDetails | null>(null);

const allowed = computed(() => session.can('pluginmanager', 'upload'));
const tooLarge = computed(() => file.value !== null && info.value !== null && file.value.size > info.value.maxBytes);
const label = computed(() => (upload.value === null ? '' : (locale.value === 'de' ? upload.value.label.de ?? upload.value.label.en : upload.value.label.en) ?? upload.value.plugin));
const next = computed(() => (upload.value !== null && placed.value !== null ? nextStep(upload.value, placed.value) : null));
/** Mistakes first */
const checks = computed(() => {
  const order: Record<PluginCheck['level'], number> = { error: 0, warning: 1, ok: 2 };
  return [...(upload.value?.checks ?? [])].sort((a, b) => order[a.level] - order[b.level]);
});

onMounted(async () => {
  void checkTrial();
  try {
    info.value = await session.api().get('/plugin-uploads');
    const id = route.query.upload;
    if (typeof id === 'string' && allowed.value) {
      upload.value = await session.api().get<PluginUpload>(`/plugin-uploads/${encodeURIComponent(id)}`);
    }
  } catch (error) {
    fail(error);
  }
});
// Leaving the page discards what was not put in place; the server removes it after an hour anyway
onBeforeUnmount(() => {
  if (upload.value !== null && placed.value === null && busy.value === null) {
    void discard();
  }
});

async function discard(): Promise<void> {
  const id = upload.value?.id;
  upload.value = null;
  if (id !== undefined) {
    await session.api().delete(`/plugin-uploads/${id}`).catch(() => undefined);
  }
}

async function check(): Promise<void> {
  const selected = file.value;
  if (selected === null) {
    return;
  }
  await discard();
  upload.value = await run('check', () => {
    const body = new FormData();
    body.append('plugin', selected);
    return session.api().post<PluginUpload>('/plugin-uploads', body);
  });
}

async function apply(): Promise<void> {
  const value = upload.value;
  if (value === null) {
    return;
  }
  const details = await run('apply', async () => {
    await session.api().post(`/plugin-uploads/${value.id}/apply`, { force: value.result === 'warning' });
    try {
      await session.api().post('/plugins/refresh');
      return await session.api().get<PluginDetails>(`/plugins/${encodeURIComponent(value.plugin)}/details`);
    } catch (error) {
      // The files are in place. If the shop cannot read them, only taking them back helps: the shop loads the main file
      // of every plugin, also of those that are switched off
      const unreadable = error instanceof ApiError && (isAborted(error.problem) || error.problem.code === 'plugin_failed');
      fail(error, value.plugin);
      upload.value = null;
      message.value = unreadable
        ? { type: 'error', text: t('pluginUpload.unreadable'), detail: message.value?.detail, rescuePage: true }
        : { type: 'warning', text: t('pluginUpload.notRead') };
      return null;
    }
  });
  if (details !== null) {
    // Putting the files in place was a trial start, too, and may have shown something new
    void checkTrial();
    placed.value = details;
  }
}

async function goOn(): Promise<void> {
  const value = placed.value;
  const action = next.value;
  if (value === null || action === null) {
    return;
  }
  const result = await run('next', () => session.api().post<PluginActionResult>(actionPath(value.name, action)));
  if (result !== null) {
    await finish([result], t(`pluginManage.done.${action}`), false);
    await router.push({ name: 'plugin', params: { name: value.name } });
    await reloadIfNeeded();
  }
}
</script>

<template>
  <PageHeader :title="t('pluginUpload.title')" :subtitle="t('pluginUpload.intro')" preview />
  <p class="mb-4"><router-link :to="{ name: 'plugins' }">{{ t('pluginManage.back') }}</router-link></p>
  <PluginMessageAlert :message="message" :busy="busy === 'rescue'" @switch-off="switchOff" />
  <div class="page">
    <v-alert v-if="!allowed || info?.enabled === false" type="info" variant="tonal">{{ t(allowed ? 'pluginProblem.upload_disabled' : 'pluginUpload.forbidden') }}</v-alert>
    <template v-else-if="placed === null">
      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2" class="text-wrap">{{ t('pluginUpload.choose') }}</v-card-title>
        <v-card-text>
          <v-alert type="warning" variant="tonal" density="compact" class="mb-4">{{ t('pluginUpload.trust') }}</v-alert>
          <v-file-input
            v-model="file"
            :label="t('pluginUpload.file')"
            accept=".zip,application/zip"
            :hint="info ? t('pluginUpload.fileHint', { size: formatFileSize(info.maxBytes) }) : ''"
            persistent-hint
            prepend-icon=""
            :error-messages="tooLarge ? [t('pluginProblem.size')] : []"
          />
          <v-btn class="mt-4" color="primary" :variant="upload ? 'tonal' : 'flat'" :disabled="file === null || tooLarge || busy !== null" :loading="busy === 'check'" @click="check">{{ t('pluginUpload.check') }}</v-btn>
          <p class="mt-2 text-body-2">{{ t('pluginUpload.checkHint') }}</p>
        </v-card-text>
      </v-card>

      <v-card v-if="upload" tag="section" class="mb-4">
        <v-card-title tag="h2" class="text-wrap">{{ t('pluginUpload.result') }}</v-card-title>
        <v-card-text>
          <p class="mb-1"><strong>{{ label }}</strong><template v-if="upload.version">{{ ' ' }}{{ upload.version }}</template><template v-if="upload.author">{{ ' ' }}· {{ upload.author }}</template></p>
          <p class="mb-3">{{ t('pluginUpload.facts', { name: upload.plugin, count: upload.files }) }}</p>
          <v-alert :type="upload.result === 'ok' ? 'success' : upload.result" variant="tonal" density="compact" class="mb-3" role="status">{{ t(`pluginUpload.verdict.${upload.result}`) }}</v-alert>
          <ul class="checks">
            <li v-for="entry in checks" :key="entry.code" class="d-flex ga-3 mb-2">
              <v-icon :icon="ICONS[entry.level]" :color="entry.level" :aria-label="t(`pluginUpload.level.${entry.level}`)" role="img" />
              <div>
                <p>{{ t(`pluginUpload.checks.${entry.code}_${entry.level}`, { detail: entry.detail ?? '' }) }}</p>
                <p v-if="entry.detail && entry.code === 'requirements'" class="text-body-2">{{ entry.detail }}</p>
              </div>
            </li>
          </ul>
          <p v-if="upload.exists && upload.result !== 'error'" class="mt-3">{{ t(upload.active ? 'pluginUpload.replaceActive' : 'pluginUpload.replace') }}</p>
          <!-- The shop loads the main file of every plugin, also of those that are switched off -->
          <v-alert v-if="trialWarning && upload.result !== 'error' && upload.format === 'plugin'" type="warning" variant="tonal" density="compact" class="mt-3">{{ trialWarning }}</v-alert>
          <div class="d-flex flex-wrap ga-2 mt-4">
            <v-btn v-if="upload.result !== 'error'" :color="upload.result === 'warning' ? 'warning' : 'primary'" variant="flat" :disabled="busy !== null" :loading="busy === 'apply'" @click="apply">{{ t(upload.result === 'warning' ? 'pluginUpload.applyAnyway' : 'pluginUpload.apply') }}</v-btn>
            <v-btn variant="text" :disabled="busy !== null" @click="discard">{{ t('pluginUpload.discard') }}</v-btn>
          </div>
        </v-card-text>
      </v-card>
    </template>

    <v-card v-else tag="section">
      <v-card-title tag="h2" class="text-wrap">{{ t('pluginUpload.placed') }}</v-card-title>
      <v-card-text>
        <p>{{ t(next === null ? 'pluginUpload.nothingToDo' : `pluginUpload.${next}Hint`, { label: placed.label }) }}</p>
        <v-alert v-if="trialWarning && next === 'update' && placed.format === 'plugin'" type="warning" variant="tonal" density="compact" class="mt-3">{{ trialWarning }}</v-alert>
        <div class="d-flex flex-wrap ga-2 mt-4">
          <v-btn v-if="next && session.can('pluginmanager', next)" color="primary" variant="flat" :loading="busy === 'next'" @click="goOn">{{ t(`pluginManage.action.${next}`) }}</v-btn>
          <v-btn variant="text" :to="{ name: 'plugin', params: { name: placed.name } }">{{ t('pluginUpload.toPlugin') }}</v-btn>
        </div>
      </v-card-text>
    </v-card>
  </div>
</template>

<style scoped>
.page {
  max-width: 960px;
}
.checks {
  list-style: none;
  padding: 0;
}
.checks p {
  margin: 0;
}
</style>
