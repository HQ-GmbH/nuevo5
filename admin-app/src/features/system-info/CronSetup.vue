<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Whether the server calls the cron jobs, what is missing, and how to set it up.
import { mdiContentCopy } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CronStatus } from '../../api/types/system-info';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import LoadState from './LoadState.vue';
import { useLoad } from './useLoad';

const emit = defineEmits<{ refresh: [] }>();
const { t } = useI18n();
const session = useSessionStore();
const { data, error, busy, load } = useLoad<CronStatus>(() => '/cronjobs/status');
onMounted(load);

const working = computed(() => data.value !== null && data.value.lastStartAt !== null && data.value.overdue === 0);
/** Nothing has failed, only the setup is missing */
const isNew = computed(() => data.value !== null && data.value.lastStartAt === null);
const help = ref(false);
watch(isNew, (value) => { help.value = value; });
const copied = ref<'command' | 'url' | null>(null);

async function copy(what: 'command' | 'url', text: string): Promise<void> {
  await navigator.clipboard.writeText(text).then(() => { copied.value = what; }, () => undefined);
}

async function refresh(): Promise<void> {
  await load();
  emit('refresh');
}
</script>

<template>
  <LoadState :busy="busy && data === null" :error="error" @retry="load" />
  <template v-if="data">
    <v-alert :type="working ? 'success' : isNew ? 'info' : 'warning'" variant="tonal" class="mb-3" role="status" :title="t(working ? 'cronjobs.setup.working' : isNew ? 'cronjobs.setup.never' : 'cronjobs.setup.late')">
      <p v-if="data.lastStartAt" class="mb-1">{{ t('cronjobs.setup.last', { time: formatDateTime(data.lastStartAt) }) }}</p>
      <p v-if="isNew" class="mb-1">{{ t('cronjobs.setup.neverText') }}</p>
      <p v-else-if="data.overdue > 0" class="mb-1">{{ t('cronjobs.setup.overdue', { count: formatNumber(data.overdue, 0) }, data.overdue) }}</p>
      <v-btn size="small" variant="text" :aria-expanded="help ? 'true' : 'false'" @click="help = !help">{{ t(help ? 'cronjobs.setup.hide' : 'cronjobs.setup.show') }}</v-btn>
      <v-btn size="small" variant="text" :loading="busy" @click="refresh">{{ t('cronjobs.setup.refresh') }}</v-btn>
    </v-alert>
    <v-alert v-if="data.blocked > 0" type="error" variant="tonal" class="mb-3" :title="t('cronjobs.setup.blocked', { count: formatNumber(data.blocked, 0) }, data.blocked)">{{ t('cronjobs.setup.blockedText') }}</v-alert>
    <v-alert v-if="data.background.problem && !(isNew && data.background.problem === 'not_running')" type="error" variant="tonal" class="mb-3" role="alert" :title="t('cronjobs.background.title')">
      <p class="mb-1">{{ t(`cronjobs.background.${data.background.problem}`) }}</p>
      <p class="mb-1">{{ t('cronjobs.background.effect') }}</p>
      <p v-if="data.background.pending > 0" class="mb-1">{{ t('cronjobs.background.pending', { count: formatNumber(data.background.pending, 0) }, data.background.pending) }}</p>
      <router-link v-if="data.background.jobId !== null && data.background.problem !== 'not_running'" :to="{ name: 'cronjob', params: { id: data.background.jobId } }">{{ t('cronjobs.background.open') }}</router-link>
    </v-alert>

    <v-card v-if="help" variant="outlined" class="mb-3">
      <v-card-title tag="h2">{{ t('cronjobs.setup.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('cronjobs.setup.text') }}</p>
        <h3>{{ t('cronjobs.setup.commandTitle') }}</h3>
        <p class="mb-2">{{ t('cronjobs.setup.commandText') }}</p>
        <pre class="code" tabindex="0" role="region" :aria-label="t('cronjobs.setup.commandTitle')">{{ data.command }}</pre>
        <v-btn size="small" variant="tonal" :prepend-icon="mdiContentCopy" class="mb-2" @click="copy('command', data.command)">{{ t(copied === 'command' ? 'cronjobs.setup.copied' : 'cronjobs.setup.copy') }}</v-btn>
        <p class="mb-4">{{ t('cronjobs.setup.php', { version: data.phpVersion }) }}</p>
        <template v-if="data.url">
          <h3>{{ t('cronjobs.setup.urlTitle') }}</h3>
          <p class="mb-2">{{ t('cronjobs.setup.urlText') }}</p>
          <pre class="code" tabindex="0" role="region" :aria-label="t('cronjobs.setup.urlTitle')">{{ data.url }}</pre>
          <v-btn size="small" variant="tonal" :prepend-icon="mdiContentCopy" class="mb-2" @click="copy('url', data.url)">{{ t(copied === 'url' ? 'cronjobs.setup.copied' : 'cronjobs.setup.copy') }}</v-btn>
          <p class="mb-0">
            {{ t(data.urlProtected ? 'cronjobs.setup.urlProtected' : 'cronjobs.setup.urlOpen') }}
            <router-link v-if="session.can('config', 'read')" :to="{ name: 'settings-form', params: { name: 'CronSecurity' } }">{{ t('cronjobs.setup.security') }}</router-link>
          </p>
        </template>
      </v-card-text>
    </v-card>
  </template>
</template>

<style scoped>
.code {
  overflow-x: auto;
  margin-bottom: 8px;
  padding: 10px 12px;
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.06);
}
</style>
