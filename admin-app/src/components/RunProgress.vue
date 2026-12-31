<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Progress of a run in the background (GET /v1/background-runs/{type}/{id}). Asks only while the tab is visible; the run
// goes on on the server in any case. Start and end are announced, not every step. Texts: i18n/shared.ts.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { Run } from '../api/types/common';
import { sleep, watchRun } from '../backgroundRuns';
import { formatNumber } from '../format';
import { useSessionStore } from '../stores/session';
import BackgroundRunsHint from './BackgroundRunsHint.vue';

const props = defineProps<{
  /** Type of the run, e.g. "import" */
  runType: string;
  /** null: no run, nothing is shown */
  runId: number | null;
  title?: string;
  /** Shows "stop"; the page stops the run with the route of its module */
  stoppable?: boolean;
  /** How the page lets the user go on after the worker stopped the run because of an error */
  stoppedHint?: string;
}>();
defineSlots<{ default?: (props: { run: Run }) => unknown }>();
const emit = defineEmits<{ finished: [run: Run]; stop: []; /** The run no longer exists, e.g. cancelled in another tab */ gone: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const run = ref<Run | null>(null);
const failed = ref(false);
const gone = ref(false);
const stopping = ref(false);
/** Counts the watched runs: an older one stops asking */
let turn = 0;

/** Waits, and longer while the tab is in the background. */
async function waitVisible(ms: number): Promise<void> {
  await sleep(ms);
  if (document.hidden) {
    await new Promise<void>((resolve) => {
      const check = (): void => {
        if (!document.hidden) {
          document.removeEventListener('visibilitychange', check);
          resolve();
        }
      };
      document.addEventListener('visibilitychange', check);
    });
  }
}

async function start(): Promise<void> {
  const current = ++turn;
  failed.value = false;
  gone.value = false;
  stopping.value = false;
  if (props.runId === null) {
    run.value = null;
    return;
  }
  const path = `/background-runs/${props.runType}/${props.runId}`;
  const load = (): Promise<Run> => session.api().get<Run>(path);
  const stopped = (): boolean => current !== turn;
  try {
    const first = await load();
    if (stopped()) {
      return;
    }
    run.value = first;
    const last = await watchRun(first, load, (next) => {
      if (!stopped()) {
        run.value = next;
      }
    }, (item) => item.finished, stopped, waitVisible);
    if (!stopped() && last.finished) {
      emit('finished', last);
    }
  } catch (error) {
    if (stopped()) {
      return;
    }
    if (error instanceof ApiError && error.problem.status === 404) {
      run.value = null;
      gone.value = true;
      emit('gone');
    } else {
      failed.value = true;
    }
  }
}
watch(() => [props.runType, props.runId], () => void start(), { immediate: true });
onBeforeUnmount(() => {
  turn += 1;
});
/** reload: asks again, e.g. after the page continued a paused run. run: latest state, e.g. stopped by an error. */
defineExpose({ reload: start, run });

const percent = computed(() => {
  const current = run.value;
  if (current === null || current.total === null) {
    return null;
  }
  return current.total === 0 ? 100 : Math.min(100, Math.floor((current.done * 100) / current.total));
});
const state = computed<'running' | 'paused' | 'finished'>(() => (run.value?.finished ? 'finished' : run.value?.background ? 'running' : 'paused'));
const countText = computed(() => {
  const current = run.value;
  if (current === null) {
    return '';
  }
  const done = formatNumber(current.done, undefined, locale.value);
  return current.total === null ? t('run.done', { done }) : t('run.doneOf', { done, total: formatNumber(current.total, undefined, locale.value), percent: percent.value });
});

function stop(): void {
  stopping.value = true;
  emit('stop');
}
</script>

<template>
  <section v-if="runId !== null" class="run-progress" :aria-label="title ?? t('run.title')">
    <div class="d-flex align-center ga-2 mb-1">
      <h3 class="flex-grow-1">{{ title ?? t('run.title') }}</h3>
      <v-btn v-if="stoppable && state === 'running'" size="small" variant="text" :disabled="stopping" @click="stop">{{ t(stopping ? 'run.stopping' : 'run.stop') }}</v-btn>
    </div>
    <template v-if="run">
      <v-progress-linear
        v-if="state !== 'finished'"
        :model-value="percent ?? 0"
        :indeterminate="percent === null && state === 'running'"
        :aria-label="title ?? t('run.title')"
        :aria-valuetext="countText"
        color="primary"
        height="8"
        rounded
      />
      <p class="text-body-2 mt-1">{{ countText }}</p>
      <!-- further details of the module, e.g. what the run works on -->
      <slot :run="run" />
    </template>
    <!-- only the state, so screen readers are not told every step -->
    <p v-if="run" class="text-body-2" role="status">{{ t(`run.state.${state}`) }}</p>
    <v-progress-linear v-else-if="!failed && !gone" indeterminate :aria-label="t('run.loading')" />
    <p v-if="gone" class="text-body-2" role="status">{{ t('run.gone') }}</p>
    <v-alert v-if="failed" type="warning" variant="tonal" density="compact" role="alert" class="mt-2">
      {{ t('run.loadFailed') }}
      <v-btn size="small" variant="text" @click="start">{{ t('run.retry') }}</v-btn>
    </v-alert>
    <BackgroundRunsHint :run="run" />
    <p v-if="stoppedHint && run?.backgroundError" class="text-body-2 mt-2">{{ stoppedHint }}</p>
  </section>
</template>
