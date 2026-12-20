<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Hints of the background processing for a run: why the worker stopped it, and a warning if runs wait while no
// cron job and no worker works (instead of a progress bar that seems to hang).
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { backgroundErrorKey, type BackgroundRunFields, type BackgroundWorkerStatus } from '../backgroundRuns';
import { useSessionStore } from '../stores/session';

const props = defineProps<{
  /** The run shown, or null */
  run: BackgroundRunFields | null;
}>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

const STATUS_MS = 15000;

const status = ref<BackgroundWorkerStatus | null>(null);
let timer: ReturnType<typeof setTimeout> | null = null;

const stoppedText = computed(() => {
  const key = backgroundErrorKey(props.run?.backgroundError ?? null, te);
  return key === null ? null : t('backgroundRuns.stopped', { reason: t(key) });
});
const lastText = computed(() => {
  const current = status.value;
  if (current === null || current.lastStartedAt === null) {
    return t('backgroundRuns.staleNever');
  }
  const time = new Intl.DateTimeFormat(locale.value, { dateStyle: 'short', timeStyle: 'short' }).format(new Date(current.lastStartedAt));
  return t('backgroundRuns.staleSince', { time, via: current.via !== null ? t(`backgroundRuns.via.${current.via}`) : '' });
});

async function loadStatus(): Promise<void> {
  timer = null;
  if (props.run?.background !== true) {
    status.value = null;
    return;
  }
  try {
    status.value = await session.api().get<BackgroundWorkerStatus>('/background-runs/status');
  } catch {
    status.value = null;
  }
  timer = setTimeout(loadStatus, STATUS_MS);
}
watch(() => props.run?.background === true, (active) => {
  if (timer !== null) {
    clearTimeout(timer);
    timer = null;
  }
  if (active) {
    void loadStatus();
  } else {
    status.value = null;
  }
}, { immediate: true });
onBeforeUnmount(() => {
  if (timer !== null) {
    clearTimeout(timer);
  }
});
</script>

<template>
  <v-alert v-if="stoppedText !== null" type="warning" variant="tonal" density="compact" class="mt-2" role="alert">{{ stoppedText }}</v-alert>
  <v-alert v-if="status !== null && status.stale" type="warning" variant="tonal" class="mt-2" role="alert" :title="t('backgroundRuns.staleTitle')">
    <p>{{ lastText }}</p>
    <p class="mt-1">{{ t('backgroundRuns.staleHelp') }}</p>
  </v-alert>
</template>
