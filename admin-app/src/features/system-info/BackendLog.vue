<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Who changed what in the backend. The Admin API writes the entries itself (docs/backend/system-info.md).
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { BackendLogEntry } from '../../api/types/system-info';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { areaLabel, routeParts } from './logs';

/** The most entries the API deletes at once */
const MAX_DELETE = 500;

const { t, te } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const list = ref<{ reload: () => void } | null>(null);
const selected = ref<unknown[]>([]);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const busy = ref(false);
const shown = ref<BackendLogEntry | null>(null);
const open = computed({ get: () => shown.value !== null, set: (value) => { if (!value) { shown.value = null; } } });
returnFocus(open);

const columns = computed(() => [
  { key: 'date', title: t('sysLogs.date'), format: 'datetime' as const },
  { key: 'user', title: t('sysLogs.user') },
  { key: 'module', title: t('sysLogs.area') },
  { key: 'text', title: t('sysLogs.what') },
  { key: 'details', title: t('sysLogs.details'), exportColumns: [{ key: 'ipAddress', title: t('sysLogs.ip') }, { key: 'userAgent', title: t('sysLogs.browser') }] },
]);
const filters = computed(() => [
  { key: 'date', title: t('sysLogs.date') },
  { key: 'user', title: t('sysLogs.user') },
]);

function area(entry: BackendLogEntry): string {
  return areaLabel(entry, (key) => (te(`sysLogs.areas.${key}`) ? t(`sysLogs.areas.${key}`) : null));
}

function action(entry: BackendLogEntry): string {
  return entry.route === null ? entry.text : t(`sysLogs.action.${routeParts(entry.route).action}`);
}

async function remove(): Promise<void> {
  const ids = selected.value.slice(0, MAX_DELETE);
  if (busy.value || !(await ask({ title: t('sysLogs.deleteTitle', { count: ids.length }, ids.length), text: t('sysLogs.deleteText'), confirmLabel: t('confirm.delete'), danger: true }))) {
    return;
  }
  busy.value = true;
  message.value = null;
  try {
    const answer = await session.api().post<{ deleted: number; kept: number }>('/logs/backend/delete', { ids });
    message.value = { type: 'success', text: t('sysLogs.deleted', { count: answer.deleted }, answer.deleted) + (answer.kept > 0 ? ` ${t('sysLogs.kept')}` : '') };
    selected.value = [];
    list.value?.reload();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <p class="mb-3">
    {{ t('sysLogs.changesText') }}
    <router-link v-if="session.can('config', 'read')" :to="{ name: 'settings-form', params: { name: 'Log' } }">{{ t('sysLogs.retention') }}</router-link>
  </p>
  <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-3" :role="message.type === 'error' ? 'alert' : 'status'">{{ message.text }}</v-alert>
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/logs/backend"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('sysLogs.searchChanges')"
    :selectable="session.can('log', 'delete')"
    exportable
    :empty-text="t('sysLogs.noChanges')"
  >
    <template #[`item.module`]="{ item }">{{ area(item as BackendLogEntry) }}</template>
    <template #[`item.text`]="{ item }"><span class="text">{{ action(item as BackendLogEntry) }}</span></template>
    <template #[`item.details`]="{ item }">
      <v-btn size="small" variant="text" :aria-label="t('sysLogs.showEntry', { area: area(item as BackendLogEntry), date: formatDateTime((item as BackendLogEntry).date) })" @click="shown = item as BackendLogEntry">{{ t('sysLogs.show') }}</v-btn>
    </template>
    <template #bulk>
      <v-btn color="error" variant="text" :loading="busy" @click="remove">{{ t('confirm.delete') }}</v-btn>
    </template>
  </ResourceList>

  <v-dialog v-model="open" max-width="640" scrollable aria-labelledby="log-entry-title">
    <v-card v-if="shown">
      <v-card-title id="log-entry-title" tag="h2" class="text-wrap">{{ area(shown) }}: {{ shown.route === null ? t('sysLogs.entry') : action(shown) }}</v-card-title>
      <v-card-text>
        <dl class="values">
          <dt>{{ t('sysLogs.date') }}</dt>
          <dd>{{ formatDateTime(shown.date, undefined, 'medium') }}</dd>
          <dt>{{ t('sysLogs.user') }}</dt>
          <dd>{{ shown.user === '' ? '–' : shown.user }}</dd>
          <dt>{{ t('sysLogs.message') }}</dt>
          <dd class="pre">{{ shown.text }}</dd>
          <dt>{{ t('sysLogs.technicalName') }}</dt>
          <dd>{{ shown.module }}</dd>
          <dt>{{ t('sysLogs.ip') }}</dt>
          <dd>{{ shown.ipAddress === '' ? '–' : shown.ipAddress }}</dd>
          <dt>{{ t('sysLogs.browser') }}</dt>
          <dd>{{ shown.userAgent === '' ? '–' : shown.userAgent }}</dd>
        </dl>
        <p v-if="shown.route !== null" class="mt-4 mb-0 text-medium-emphasis">{{ t('sysLogs.noValues') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('confirm.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.text {
  display: -webkit-box;
  overflow: hidden;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
.values {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 6px 20px;
}
.values dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.pre {
  white-space: pre-wrap;
}
</style>
