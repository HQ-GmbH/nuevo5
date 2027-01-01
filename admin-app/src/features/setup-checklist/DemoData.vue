<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Sample data on request: nothing starts without the question, and a shop with own articles or orders gets a warning
// instead of an invitation. The work is a run in the background (docs/backend/setup-checklist.md).
import { computed, nextTick, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Run } from '../../api/types/common';
import type { DemoDataAction, DemoDataKept, DemoDataState } from '../../api/types/setup-checklist';
import RunProgress from '../../components/RunProgress.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { keptCounts, keptLines } from './demoKept';

const COMMAND = 'php bin/console nuevo5:demodata:install';

const emit = defineEmits<{ changed: [] }>();
const { t, te } = useI18n();
const session = useSessionStore();
const confirm = useConfirm();

const state = ref<DemoDataState | null>(null);
const busy = ref(false);
const loadFailed = ref(false);
const error = ref<string | null>(null);
const message = ref<string | null>(null);
const heading = ref<HTMLElement | null>(null);
const progress = ref<{ reload: () => Promise<void>; run: Run | null } | null>(null);

const running = computed(() => (state.value?.run?.status === 'open' ? state.value.run : null));
/** The server stopped the run because of an error; the progress knows it before the state does. */
const stopped = computed(() => {
  const current = running.value === null ? null : (progress.value?.run ?? running.value);

  return current !== null && !current.background;
});
const hasOwn = computed(() => state.value !== null && state.value.own.articles + state.value.own.orders > 0);
const complete = computed(() => state.value !== null && !state.value.incomplete);
const left = computed(() => keptLines(state.value?.run?.kept ?? [], { t, te }));
const count = computed(() => formatNumber(state.value?.articleCount ?? 0, 0));
/** Without a record of their origin nobody knows what the operator has changed. */
const canRemove = computed(() => state.value !== null && state.value.present && state.value.allowed.remove);
const ownText = computed(() => t('setupChecklist.demo.own', { articles: formatNumber(state.value?.own.articles ?? 0, 0), orders: formatNumber(state.value?.own.orders ?? 0, 0) }));

function stageText(run: Run): string {
  const stage = run.result?.stage;
  const name = `setupChecklist.demo.stage.${typeof stage === 'string' ? stage : 'demo-data'}`;

  return t(te(name) ? name : 'setupChecklist.demo.stage.seo');
}

async function load(): Promise<void> {
  try {
    state.value = await session.api().get<DemoDataState>('/setup-checklist/demo-data');
    loadFailed.value = false;
  } catch {
    loadFailed.value = true;
  }
}

async function start(action: DemoDataAction): Promise<void> {
  busy.value = true;
  error.value = null;
  message.value = null;
  const before = running.value?.id;
  try {
    // Whoever gets here with own data has read the warning
    state.value = await session.api().post<DemoDataState>(`/setup-checklist/demo-data/${action}`, action === 'install' && hasOwn.value ? { acceptOwnData: true } : {});
    if (state.value.run?.id === before) {
      await progress.value?.reload();
    }
    void nextTick(() => heading.value?.focus());
  } catch (e) {
    // The state has changed since the page was opened: the page shows the warning or the other run
    await load();
    const code = e instanceof ApiError ? e.problem.code : undefined;
    error.value = code === 'own_data' ? t('setupChecklist.demo.ownTitle') : code === 'running' ? null : code === 'busy' ? t('setupChecklist.demo.busy') : t(e instanceof ApiError ? problemKey(e.problem) : 'save.failed');
  } finally {
    busy.value = false;
  }
}

async function install(): Promise<void> {
  const current = state.value;
  if (current === null) {
    return;
  }
  const theme = current.themeChanges ? t('setupChecklist.demo.themeChanges', { name: current.themeName ?? '–' }) : t('setupChecklist.demo.themeStays');
  if (await confirm({
    title: t('setupChecklist.demo.installTitle'),
    text: t('setupChecklist.demo.installText', { count: count.value, theme }),
    warning: hasOwn.value ? ownText.value : undefined,
    confirmLabel: t(hasOwn.value ? 'setupChecklist.demo.installAnyway' : 'setupChecklist.demo.installConfirm'),
    danger: hasOwn.value,
    suggestCancel: hasOwn.value,
  })) {
    await start('install');
  }
}

async function remove(): Promise<void> {
  busy.value = true;
  error.value = null;
  let kept: DemoDataKept[];
  try {
    kept = (await session.api().get<{ kept: DemoDataKept[] }>('/setup-checklist/demo-data/removal')).kept;
  } catch {
    error.value = t('setupChecklist.demo.removalFailed');

    return;
  } finally {
    busy.value = false;
  }
  if (await confirm({
    title: t('setupChecklist.demo.removeTitle'),
    text: t('setupChecklist.demo.removeText'),
    warning: kept.length > 0 ? t('setupChecklist.demo.keeps', { what: keptCounts(kept, { t, te }) }) : undefined,
    confirmLabel: t('setupChecklist.demo.removeConfirm'),
    danger: true,
  })) {
    await start('remove');
  }
}

async function cancel(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    state.value = await session.api().post<DemoDataState>('/setup-checklist/demo-data/cancel', {});
    message.value = t('setupChecklist.demo.cancelled');
    emit('changed');
    void nextTick(() => heading.value?.focus());
  } catch (e) {
    error.value = t(e instanceof ApiError ? problemKey(e.problem) : 'save.failed');
  } finally {
    busy.value = false;
  }
}

async function finished(): Promise<void> {
  const action = running.value?.action;
  await load();
  const run = state.value?.run;
  if (action !== undefined && run?.status === 'done') {
    message.value = t(action === 'install' ? 'setupChecklist.demo.installed' : 'setupChecklist.demo.removed');
    error.value = run.failed > 0 ? t('setupChecklist.demo.themeFailed') : null;
  }
  emit('changed');
}

onMounted(load);
</script>

<template>
  <section aria-labelledby="setup-demo">
    <h2 id="setup-demo" ref="heading" tabindex="-1" class="demo-title mb-3">{{ t('setupChecklist.demo.title') }}</h2>
    <v-alert v-if="loadFailed" type="error" variant="tonal" density="compact" role="alert" class="mb-3">
      {{ t('setupChecklist.demo.loadFailed') }}
      <v-btn size="small" variant="text" @click="load">{{ t('setupChecklist.demo.retry') }}</v-btn>
    </v-alert>
    <v-alert v-if="error" type="error" variant="tonal" density="compact" role="alert" class="mb-3">{{ error }}</v-alert>
    <v-alert v-if="message" type="success" variant="tonal" density="compact" role="status" class="mb-3">{{ message }}</v-alert>

    <template v-if="state">
      <p class="mb-3">{{ t('setupChecklist.demo.text', { count }) }}</p>
      <template v-if="running">
        <RunProgress ref="progress" run-type="maintenance" :run-id="running.id" :title="t(running.action === 'install' ? 'setupChecklist.demo.runInstall' : 'setupChecklist.demo.runRemove')" :stopped-hint="t('setupChecklist.demo.stopped')" @finished="finished">
          <template #default="{ run }">
            <p v-if="!run.finished" class="text-body-2">{{ stageText(run) }}</p>
          </template>
        </RunProgress>
        <div class="d-flex flex-wrap ga-2 mt-3">
          <v-btn v-if="stopped && state.allowed[running.action]" variant="tonal" :loading="busy" @click="start(running.action)">{{ t('setupChecklist.demo.resume') }}</v-btn>
          <v-btn v-if="state.allowed[running.action]" variant="text" :disabled="busy" @click="cancel">{{ t('setupChecklist.demo.cancel') }}</v-btn>
        </div>
      </template>
      <template v-else>
        <v-alert v-if="left.length > 0" type="info" variant="tonal" class="mb-3" :title="t('setupChecklist.demo.leftTitle')">
          <ul class="left">
            <li v-for="line in left" :key="line.title">{{ line.title }}: {{ line.names }}</li>
          </ul>
        </v-alert>
        <v-alert v-if="hasOwn && !complete" type="warning" variant="tonal" class="mb-3" :title="t('setupChecklist.demo.ownTitle')">{{ ownText }}</v-alert>
        <p v-if="state.present || state.unrecorded" class="mb-3">{{ t('setupChecklist.demo.present', { articles: formatNumber(state.articles, 0), count }) }}</p>
        <p v-if="state.unrecorded" class="mb-3">{{ t('setupChecklist.demo.unrecorded') }}</p>
        <div class="d-flex flex-wrap ga-2">
          <v-btn v-if="!complete && state.allowed.install" :variant="hasOwn ? 'text' : 'tonal'" :loading="busy" @click="install">{{ t(state.present || state.unrecorded ? 'setupChecklist.demo.complete' : 'setupChecklist.demo.install') }}</v-btn>
          <v-btn v-if="canRemove" variant="tonal" :disabled="busy" @click="remove">{{ t('setupChecklist.demo.remove') }}</v-btn>
        </div>
        <p v-if="!(state.present ? state.allowed.remove : state.allowed.install)" class="mb-0 mt-3 text-body-2">{{ t('setupChecklist.demo.noRight') }}</p>
      </template>
      <p class="mb-0 mt-3 text-body-2">{{ t('setupChecklist.demo.console') }} <code class="command">{{ COMMAND }}</code></p>
    </template>
  </section>
</template>

<style scoped>
.demo-title:focus {
  outline: none;
}
.demo-title:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: 2px;
}
.left {
  padding-inline-start: 1.25rem;
  overflow-wrap: anywhere;
}
.command {
  overflow-wrap: anywhere;
}
</style>
