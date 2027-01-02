<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The way to an update: download, check, confirm the backup, install. Every step can be repeated; after a break the
// server goes on where it stopped. The last step leaves the backend for the updater.
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { AvailableUpdate, DownloadStep, UnpackStep, UpdateCheck, UpdateCheckAnswer, UpdateStart } from '../../api/types/software-updates';
import InfoHint from '../../components/InfoHint.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import type { AdminConfig } from '../../config';
import { formatDate, formatFileSize, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import CheckList from './CheckList.vue';
import { missingStep, openUpdater, runSteps, worstStatus } from './updates';

const props = defineProps<{ update: AvailableUpdate; installedVersion: string | null }>();
const emit = defineEmits<{ reload: [] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;
const ask = useConfirm();
const canUpdate = computed(() => session.can('swagupdate', 'update'));

const downloaded = ref(false);
const working = ref<'download' | 'checks' | 'install' | 'remove' | null>(null);
/** 0 to 100, null: no number yet */
const progress = ref<number | null>(null);
const progressText = ref('');
const error = ref<string | null>(null);
const checks = ref<UpdateCheck[] | null>(null);
const backupDone = ref(false);
const restoreKnown = ref(false);
const acceptWarnings = ref(false);
let left = false;
onBeforeUnmount(() => { left = true; });

watch(() => props.update, (update, before) => {
  downloaded.value = update.downloaded;
  if (update.version !== before?.version) {
    checks.value = null;
    backupDone.value = restoreKnown.value = acceptWarnings.value = false;
  }
}, { immediate: true });

const notes = computed(() => (locale.value.startsWith('de') ? props.update.notes.de : props.update.notes.en).trim());
const status = computed(() => (checks.value === null ? null : worstStatus(checks.value)));
const missing = computed(() => missingStep({
  update: { ...props.update, downloaded: downloaded.value },
  checks: checks.value,
  backupDone: backupDone.value,
  restoreKnown: restoreKnown.value,
  acceptWarnings: acceptWarnings.value,
}));

function problemText(e: unknown): string {
  if (!(e instanceof ApiError)) {
    return t('softwareUpdates.problem.interrupted');
  }
  const own = `softwareUpdates.problem.${e.problem.code}`;

  return t(e.problem.code !== undefined && te(own) ? own : e.status === 0 ? 'softwareUpdates.problem.interrupted' : problemKey(e.problem));
}

/** One thing at a time; true if it went through. */
async function work(kind: NonNullable<typeof working.value>, action: () => Promise<unknown>): Promise<boolean> {
  if (working.value !== null) {
    return false;
  }
  working.value = kind;
  progress.value = null;
  progressText.value = '';
  error.value = null;
  try {
    await action();

    return !left;
  } catch (e) {
    error.value = problemText(e);
    const code = e instanceof ApiError ? e.problem.code : undefined;
    if (code === 'package' || code === 'not_downloaded') {
      // The server has deleted a wrong package
      downloaded.value = false;
      checks.value = null;
    }
    if (code === 'no_update' || code === 'other_version' || code === 'disabled') {
      emit('reload');
    }

    return false;
  } finally {
    working.value = null;
  }
}

async function runChecks(): Promise<void> {
  checks.value = (await session.api().post<UpdateCheckAnswer>('/software-updates/check', {})).checks;
  acceptWarnings.value = false;
}

async function download(): Promise<void> {
  const version = props.update.version;
  const done = await work('download', () => runSteps(
    () => session.api().post<DownloadStep>('/software-updates/download', { version }),
    (answer) => answer.bytes,
    (answer) => {
      progress.value = Math.floor((answer.bytes / answer.size) * 100);
      progressText.value = t('softwareUpdates.download.progress', { done: formatFileSize(answer.bytes, locale.value), total: formatFileSize(answer.size, locale.value) });
      downloaded.value = answer.complete;
    },
    () => left,
  ));
  if (done) {
    await work('checks', runChecks);
  }
}

async function install(): Promise<void> {
  const version = props.update.version;
  if (missing.value !== null || !await ask({
    title: t('softwareUpdates.install.confirmTitle', { version }),
    text: t('softwareUpdates.install.confirmText'),
    warning: t('softwareUpdates.install.confirmWarning'),
    confirmLabel: t('softwareUpdates.install.confirm'),
  })) {
    return;
  }
  await work('install', async () => {
    const complete = await runSteps(
      () => session.api().post<UnpackStep>('/software-updates/unpack', { version }),
      (answer) => answer.done,
      (answer) => {
        progress.value = answer.total > 0 ? Math.floor((answer.done / answer.total) * 100) : null;
        progressText.value = t('softwareUpdates.install.progress', { done: formatNumber(answer.done, 0, locale.value), total: formatNumber(answer.total, 0, locale.value) });
      },
      () => left,
    );
    if (complete) {
      const start = await session.api().post<UpdateStart>('/software-updates/start', { version, backupDone: backupDone.value, restoreKnown: restoreKnown.value, acceptWarnings: acceptWarnings.value });
      openUpdater(config.baseUrl + start.path, start.accessCode);
    }
  });
}

async function remove(): Promise<void> {
  if (await work('remove', () => session.api().delete('/software-updates/package'))) {
    downloaded.value = false;
    checks.value = null;
    emit('reload');
  }
}
</script>

<template>
  <v-alert v-if="error" type="error" variant="tonal" role="alert" class="mb-4">{{ error }}</v-alert>
  <v-alert type="info" variant="tonal" class="mb-4" :title="t('softwareUpdates.copyFirst.title')">{{ t('softwareUpdates.copyFirst.text') }}</v-alert>

  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">
      {{ t('softwareUpdates.step.download', { version: update.version }) }}
      <v-chip v-if="update.preRelease" color="warning" size="small" label class="ms-2">{{ t('softwareUpdates.preRelease') }}</v-chip>
      <v-chip v-if="update.security" color="error" size="small" label class="ms-2">{{ t('softwareUpdates.security') }}</v-chip>
    </v-card-title>
    <v-card-text>
      <p>{{ t('softwareUpdates.download.facts', { installed: installedVersion ?? '–', released: formatDate(update.releasedAt), size: formatFileSize(update.size) }) }}</p>
      <p v-if="update.preRelease">{{ t('softwareUpdates.download.preRelease') }}</p>
      <p>{{ t('softwareUpdates.download.compared') }}</p>
      <template v-if="notes">
        <h3 class="mt-4 mb-1">{{ t('softwareUpdates.download.notes') }}</h3>
        <p class="notes">{{ notes }}</p>
      </template>
      <div v-if="working === 'download'" class="mb-3">
        <v-progress-linear :model-value="progress ?? 0" :indeterminate="progress === null" height="8" rounded color="primary" :aria-label="t('softwareUpdates.download.running')" />
        <p class="text-body-2 mt-1" role="status">{{ progressText || t('softwareUpdates.download.running') }}</p>
      </div>
      <p v-if="downloaded" role="status">{{ t('softwareUpdates.download.done') }}</p>
      <div v-if="canUpdate" class="save-row d-flex flex-wrap ga-2">
        <v-btn v-if="!downloaded" color="primary" variant="flat" :loading="working === 'download'" :disabled="working !== null" @click="download">{{ t(update.downloadedBytes > 0 ? 'softwareUpdates.download.continue' : 'softwareUpdates.download.start') }}</v-btn>
        <v-btn v-if="downloaded || update.downloadedBytes > 0" variant="text" :loading="working === 'remove'" :disabled="working !== null" @click="remove">{{ t('softwareUpdates.download.remove') }}</v-btn>
      </div>
    </v-card-text>
  </v-card>

  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('softwareUpdates.step.checks') }}</v-card-title>
    <v-card-text>
      <p>{{ t('softwareUpdates.checks.text') }}</p>
      <v-progress-linear v-if="working === 'checks'" indeterminate color="primary" class="mb-3" :aria-label="t('softwareUpdates.checks.running')" />
      <CheckList v-if="checks" :checks="checks" />
      <v-checkbox v-if="status === 'warning'" v-model="acceptWarnings" :label="t('softwareUpdates.checks.accept')" hide-details class="mb-2" />
      <v-btn variant="tonal" :loading="working === 'checks'" :disabled="working !== null" @click="work('checks', runChecks)">{{ t(checks ? 'softwareUpdates.checks.again' : 'softwareUpdates.checks.start') }}</v-btn>
    </v-card-text>
  </v-card>

  <template v-if="canUpdate">
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('softwareUpdates.step.backup') }}</v-card-title>
      <v-card-text>
        <p>{{ t('softwareUpdates.backup.text') }}</p>
        <div class="d-flex align-center">
          <v-checkbox v-model="backupDone" :label="t('softwareUpdates.backup.done')" hide-details class="flex-grow-0" aria-describedby="software-updates-backup" />
          <InfoHint id="software-updates-backup" :label="t('softwareUpdates.backup.done')" :text="t('softwareUpdates.backup.doneHint')" />
        </div>
        <div class="d-flex align-center">
          <v-checkbox v-model="restoreKnown" :label="t('softwareUpdates.backup.restore')" hide-details class="flex-grow-0" aria-describedby="software-updates-restore" />
          <InfoHint id="software-updates-restore" :label="t('softwareUpdates.backup.restore')" :text="t('softwareUpdates.backup.restoreHint')" />
        </div>
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('softwareUpdates.step.install') }}</v-card-title>
      <v-card-text>
        <p>{{ t('softwareUpdates.install.text') }}</p>
        <div v-if="working === 'install'" class="mb-3">
          <v-progress-linear :model-value="progress ?? 0" :indeterminate="progress === null" height="8" rounded color="primary" :aria-label="t('softwareUpdates.install.running')" />
          <p class="text-body-2 mt-1" role="status">{{ progressText || t('softwareUpdates.install.running') }}</p>
        </div>
        <p v-if="missing" id="software-updates-missing" class="text-medium-emphasis">{{ t(`softwareUpdates.missing.${missing}`) }}</p>
        <div class="save-row">
          <v-btn color="primary" variant="flat" :loading="working === 'install'" :disabled="missing !== null || working !== null" :aria-describedby="missing ? 'software-updates-missing' : undefined" @click="install">{{ t('softwareUpdates.install.start', { version: update.version }) }}</v-btn>
        </div>
      </v-card-text>
    </v-card>
  </template>
</template>

<style scoped>
.notes {
  white-space: pre-line;
  overflow-wrap: anywhere;
}
</style>
