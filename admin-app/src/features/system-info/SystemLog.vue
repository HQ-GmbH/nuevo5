<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Technical messages of one log file, newest first, read in parts. The search text stays out of the address.
import { mdiDownload } from '@mdi/js';
import { computed, inject, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { LogLevel, SystemLogEntry, SystemLogFile, SystemLogPage } from '../../api/types/system-info';
import { type AdminConfig, apiUrl } from '../../config';
import { formatDate, formatDateTime, formatFileSize } from '../../format';
import { useSessionStore } from '../../stores/session';
import LoadState from './LoadState.vue';
import { collectEntries, levelColor } from './logs';
import { useLoad } from './useLoad';

const PAGE = 50;
/** Answers one click waits for at most; every answer reads up to 8 MB */
const ROUNDS = 4;

const { t, te } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config');
const { data: files, error: filesError, busy: filesBusy, load: loadFiles } = useLoad<{ data: SystemLogFile[] }>(() => '/logs/system');

const name = ref<string | null>(null);
const level = ref<LogLevel | 'all'>('all');
const search = ref('');
const entries = ref<SystemLogEntry[]>([]);
const next = ref<number | null>(null);
const busy = ref(false);
const error = ref<string | null>(null);
const loaded = ref(false);
let request = 0;

const file = computed(() => files.value?.data.find((item) => item.name === name.value) ?? null);
const fileChoices = computed(() => (files.value?.data ?? []).map((item) => ({
  value: item.name,
  title: `${formatDate(item.date)}: ${channel(item.channel)}`,
  props: { subtitle: `${item.name}, ${formatFileSize(item.size)}` },
})));
const levelChoices = computed(() => (['all', 'warning', 'error', 'critical'] as const).map((value) => ({ value, title: t(`sysLogs.levelFrom.${value}`) })));
const download = computed(() => (config === undefined || name.value === null ? '' : apiUrl(config, `/logs/system/${encodeURIComponent(name.value)}/download`)));

function channel(value: string): string {
  return te(`sysLogs.channel.${value}`) ? t(`sysLogs.channel.${value}`) : value;
}

async function load(more: boolean): Promise<void> {
  const selected = name.value;
  if (selected === null) {
    return;
  }
  request += 1;
  const current = request;
  if (!more) {
    entries.value = [];
    next.value = null;
    loaded.value = false;
  }
  busy.value = true;
  error.value = null;
  try {
    const query = (position: number | null): string => String(new URLSearchParams({
      limit: String(PAGE),
      ...(level.value !== 'all' ? { level: level.value } : {}),
      ...((search.value ?? '').trim() !== '' ? { q: search.value.trim() } : {}),
      ...(position !== null ? { position: String(position) } : {}),
    }));
    const found = await collectEntries(
      (position) => session.api().get<SystemLogPage>(`/logs/system/${encodeURIComponent(selected)}?${query(position)}`),
      more ? next.value : null,
      1,
      ROUNDS,
    );
    if (current === request) {
      entries.value = [...entries.value, ...found.entries];
      next.value = found.next;
      loaded.value = true;
    }
  } catch (e) {
    if (current === request) {
      error.value = t(e instanceof ApiError && e.status === 404 ? 'sysLogs.fileGone' : 'systemInfo.loadFailed');
    }
  } finally {
    if (current === request) {
      busy.value = false;
    }
  }
}

watch([name, level], () => void load(false));
onMounted(async () => {
  await loadFiles();
  name.value = files.value?.data[0]?.name ?? null;
});
</script>

<template>
  <p class="mb-3">{{ t('sysLogs.messagesText') }}</p>
  <LoadState :busy="filesBusy" :error="filesError" @retry="loadFiles" />
  <v-alert v-if="files && files.data.length === 0" type="info" color="primary" variant="tonal">{{ t('sysLogs.noFiles') }}</v-alert>
  <template v-else-if="files">
    <v-alert type="info" color="primary" variant="tonal" density="compact" class="mb-4">{{ t('sysLogs.masked') }}</v-alert>
    <form class="d-flex flex-wrap align-center ga-3 mb-2" @submit.prevent="load(false)">
      <v-select v-model="name" :items="fileChoices" :label="t('sysLogs.file')" density="compact" hide-details class="file" />
      <v-select v-model="level" :items="levelChoices" :label="t('sysLogs.level')" density="compact" hide-details class="level" />
      <v-text-field v-model="search" :label="t('sysLogs.search')" density="compact" hide-details class="file" />
      <v-btn type="submit" variant="tonal" color="primary" :loading="busy">{{ t('sysLogs.find') }}</v-btn>
      <v-btn variant="text" :href="download" :disabled="download === ''" :prepend-icon="mdiDownload">{{ t('sysLogs.download') }}</v-btn>
    </form>
    <p v-if="file" class="text-body-2 text-medium-emphasis mb-4">{{ t('sysLogs.fileInfo', { name: file.name, size: formatFileSize(file.size), time: formatDateTime(file.modifiedAt) }) }}</p>
    <LoadState :busy="busy && entries.length === 0" :error="error" @retry="load(false)" />

    <ul v-if="entries.length > 0" class="entries" :aria-label="t('sysLogs.tab.messages')">
      <li v-for="entry in entries" :key="entry.position">
        <div class="d-flex flex-wrap align-center ga-2">
          <v-chip v-if="entry.level" size="small" variant="tonal" :color="levelColor(entry.level)">{{ t(`sysLogs.levels.${entry.level}`) }}</v-chip>
          <span v-if="entry.date" class="text-body-2">{{ formatDateTime(entry.date, undefined, 'medium') }}</span>
        </div>
        <div class="message">{{ entry.message }}</div>
        <details v-if="entry.context.length > 0">
          <summary>{{ t('sysLogs.details') }}</summary>
          <dl>
            <template v-for="(item, index) in entry.context" :key="index">
              <dt>{{ item.name }}</dt>
              <dd class="message">{{ item.value }}</dd>
            </template>
          </dl>
        </details>
      </li>
    </ul>
    <p v-else-if="loaded && !busy" role="status">{{ t(next === null ? 'sysLogs.noMessages' : 'sysLogs.noneYet') }}</p>
    <v-btn v-if="next !== null" variant="tonal" class="mt-3" :loading="busy" @click="load(true)">{{ t(entries.length > 0 ? 'sysLogs.more' : 'sysLogs.goOn') }}</v-btn>
    <p v-else-if="entries.length > 0" class="mt-3 text-medium-emphasis">{{ t('sysLogs.end') }}</p>
  </template>
</template>

<style scoped>
.file {
  flex: 1 1 260px;
  max-width: 420px;
}
.level {
  flex: 1 1 180px;
  max-width: 260px;
}
.entries {
  padding: 0;
  list-style: none;
}
.entries li {
  padding: 10px 0;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.message {
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
details {
  margin-top: 4px;
}
summary {
  cursor: pointer;
  color: rgb(var(--v-theme-primary));
}
dt {
  margin-top: 6px;
  font-weight: 500;
}
dd {
  margin: 0;
}
</style>
