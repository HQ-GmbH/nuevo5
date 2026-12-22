<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// E-mail warning if the cron jobs stop, off by default. Saving sends a mail first when it is switched on or an address
// changes: the server stores nothing if the mail server refuses it.
import { mdiContentCopy } from '@mdi/js';
import { computed, inject, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CronAlert } from '../../api/types/system-check';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { type AdminConfig, apiUrl } from '../../config';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';

const THRESHOLDS = [15, 30, 60, 120, 240, 720, 1440];
const WAYS = ['cron', 'command', 'outside'] as const;
const FAILURES = ['job', 'line', 'server'] as const;
/** What each way notices */
const NOTICES: Record<(typeof WAYS)[number], readonly (typeof FAILURES)[number][]> = { cron: ['job'], command: ['job', 'line'], outside: ['job', 'line', 'server'] };

const { t } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;
const ask = useConfirm();
const canUpdate = computed(() => session.can('config', 'update'));

const stored = ref<CronAlert | null>(null);
const active = ref(false);
const recipients = ref<string[]>([]);
const threshold = ref(60);
const loadFailed = ref(false);
const testing = ref(false);
const testMessage = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const copied = ref(false);

const heartbeat = computed(() => new URL(apiUrl(config, '/system-checks/heartbeat'), window.location.href).href);
const thresholds = computed(() => [...new Set([...THRESHOLDS, threshold.value])].sort((a, b) => a - b).map((value) => ({
  value,
  title: value < 120 ? t('systemChecks.alert.minutes', { count: value }) : t('systemChecks.alert.hours', { count: value / 60 }),
})));
const dirty = computed(() => stored.value !== null && (active.value !== stored.value.active || threshold.value !== stored.value.thresholdMinutes || recipients.value.join('\n') !== stored.value.recipients.join('\n')));
useUnsavedChanges(() => dirty.value);

function show(state: CronAlert): void {
  stored.value = state;
  active.value = state.active;
  recipients.value = [...state.recipients];
  threshold.value = state.thresholdMinutes;
}

async function load(): Promise<void> {
  loadFailed.value = false;
  try {
    show(await session.api().get<CronAlert>('/system-checks/cron-alert'));
  } catch {
    loadFailed.value = true;
  }
}
onMounted(load);

const { saving, conflict, message, errors, save, clear } = useSave<object, CronAlert>({
  path: () => '/system-checks/cron-alert',
  changed: () => stored.value?.changed ?? null,
  done: show,
  problemKey: (problem) => ({ send_failed: 'systemChecks.alert.sendFailed', rate_limit: 'systemChecks.alert.rateLimit', no_host: 'systemChecks.alert.noHost' }[String(problem.code)] ?? null),
});
const recipientErrors = computed(() => {
  const codes = errors.value.filter((item) => item.field.startsWith('recipients')).map((item) => item.code);

  return codes.length === 0 ? [] : [t(codes.includes('required') ? 'systemChecks.alert.recipientsRequired' : codes.includes('too_many') ? 'systemChecks.alert.recipientsMany' : 'systemChecks.alert.recipientsInvalid')];
});

async function store(force = false): Promise<void> {
  testMessage.value = null;
  const state = stored.value;
  if (state === null) {
    return;
  }
  const sends = active.value && recipients.value.length > 0 && (!state.active || state.copied || recipients.value.join('\n') !== state.recipients.join('\n'));
  if (sends && !await ask({ title: t('systemChecks.alert.confirmTitle'), text: t('systemChecks.alert.confirmText', { recipients: recipients.value.join(', ') }), confirmLabel: t('systemChecks.alert.confirm') })) {
    return;
  }
  await save({ active: active.value, recipients: recipients.value, thresholdMinutes: threshold.value }, force);
}

async function reload(): Promise<void> {
  clear();
  await load();
}

async function test(): Promise<void> {
  testing.value = true;
  testMessage.value = null;
  try {
    await session.api().post('/system-checks/cron-alert/test', {});
    testMessage.value = { type: 'success', text: t('systemChecks.alert.testSent') };
  } catch (e) {
    testMessage.value = { type: 'error', text: t(e instanceof ApiError && e.status === 429 ? 'systemChecks.alert.rateLimit' : 'systemChecks.alert.testFailed') };
  } finally {
    testing.value = false;
  }
}

async function copy(): Promise<void> {
  await navigator.clipboard.writeText(stored.value?.command ?? '').then(() => { copied.value = true; }, () => undefined);
}

function seen(value: string | null): string {
  return value === null ? t('systemChecks.alert.neverSeen') : t('systemChecks.alert.seen', { time: formatDateTime(value) });
}
</script>

<template>
  <v-alert v-if="loadFailed" type="error" variant="tonal" role="alert" class="mb-3">
    {{ t('systemChecks.loadFailed') }}
    <v-btn size="small" variant="text" @click="load">{{ t('systemChecks.retry') }}</v-btn>
  </v-alert>
  <v-card v-if="stored" variant="outlined" class="mb-3">
    <v-card-title tag="h2" class="text-subtitle-1 text-wrap">{{ t('systemChecks.alert.title') }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t('systemChecks.alert.text') }}</p>
      <v-alert v-if="stored.copied" type="warning" variant="tonal" class="mb-3" :title="t('systemChecks.alert.copiedTitle')">{{ t('systemChecks.alert.copiedText') }}</v-alert>
      <v-alert v-if="stored.lastErrorAt" type="error" variant="tonal" class="mb-3" :title="t('systemChecks.alert.errorTitle')">{{ t('systemChecks.alert.errorText', { time: formatDateTime(stored.lastErrorAt) }) }}</v-alert>
      <SaveMessages :message="message" :conflict="conflict" @reload="reload" @force="store(true)" />
      <form novalidate @submit.prevent="store()">
        <v-switch v-model="active" :label="t('systemChecks.alert.active')" color="primary" :disabled="!canUpdate" hide-details class="mb-2" />
        <v-combobox v-model="recipients" multiple chips closable-chips :label="t('systemChecks.alert.recipients')" :hint="t('systemChecks.alert.recipientsHint')" persistent-hint :delimiters="[',', ';', ' ']" :disabled="!canUpdate" :error-messages="recipientErrors" class="field mb-2" />
        <v-btn v-if="canUpdate && stored.suggestion && recipients.length === 0" size="small" variant="text" class="mb-2" @click="recipients = [stored.suggestion]">{{ t('systemChecks.alert.suggestion', { address: stored.suggestion }) }}</v-btn>
        <v-select v-model="threshold" :items="thresholds" :label="t('systemChecks.alert.threshold')" :hint="t('systemChecks.alert.thresholdHint')" persistent-hint :disabled="!canUpdate" class="field mb-3" />
        <div v-if="canUpdate" class="d-flex flex-wrap ga-2 mb-3">
          <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty && !stored.copied">{{ t('systemChecks.alert.save') }}</v-btn>
          <v-btn v-if="stored.recipients.length > 0" variant="tonal" :loading="testing" :disabled="dirty" @click="test">{{ t('systemChecks.alert.test') }}</v-btn>
        </div>
      </form>
      <v-alert v-if="testMessage" :type="testMessage.type" variant="tonal" density="compact" class="mb-3" :role="testMessage.type === 'error' ? 'alert' : 'status'">{{ testMessage.text }}</v-alert>
      <p v-if="stored.lastMailAt" class="mb-0">{{ t('systemChecks.alert.lastMail', { time: formatDateTime(stored.lastMailAt) }) }}</p>
    </v-card-text>
  </v-card>

  <v-card v-if="stored" variant="outlined">
    <v-card-title tag="h2" class="text-subtitle-1 text-wrap">{{ t('systemChecks.ways.title') }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t('systemChecks.ways.text') }}</p>
      <v-table density="comfortable" class="mb-4">
        <caption class="d-sr-only">{{ t('systemChecks.ways.title') }}</caption>
        <thead>
          <tr>
            <th scope="col">{{ t('systemChecks.ways.way') }}</th>
            <th v-for="failure in FAILURES" :key="failure" scope="col">{{ t(`systemChecks.ways.failure.${failure}`) }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="way in WAYS" :key="way">
            <th scope="row" class="py-2">{{ t(`systemChecks.ways.name.${way}`) }}<div v-if="way !== 'outside'" class="text-body-2 text-medium-emphasis font-weight-regular">{{ seen(way === 'cron' ? stored.seenByCronAt : stored.seenByCommandAt) }}</div></th>
            <td v-for="failure in FAILURES" :key="failure">{{ t(NOTICES[way].includes(failure) ? 'systemChecks.ways.yes' : 'systemChecks.ways.no') }}</td>
          </tr>
        </tbody>
      </v-table>
      <h3 class="text-subtitle-2">{{ t('systemChecks.ways.name.command') }}</h3>
      <p class="mb-2">{{ t('systemChecks.ways.command') }}</p>
      <pre class="code" tabindex="0" role="region" :aria-label="t('systemChecks.ways.name.command')">{{ stored.command }}</pre>
      <v-btn size="small" variant="tonal" :prepend-icon="mdiContentCopy" class="mb-4" @click="copy">{{ t(copied ? 'systemChecks.ways.copied' : 'systemChecks.ways.copy') }}</v-btn>
      <h3 class="text-subtitle-2">{{ t('systemChecks.ways.name.outside') }}</h3>
      <p class="mb-2">{{ t('systemChecks.ways.outside') }}</p>
      <pre class="code" tabindex="0" role="region" :aria-label="t('systemChecks.ways.name.outside')">{{ heartbeat }}</pre>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.field {
  max-width: 560px;
}
.code {
  overflow-x: auto;
  margin-bottom: 8px;
  padding: 10px 12px;
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.06);
}
</style>
