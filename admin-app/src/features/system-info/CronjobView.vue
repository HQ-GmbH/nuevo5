<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A cron job: what it does, its state with the ways out of it, when it runs, and the result of the last run.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type Problem } from '../../api/client';
import type { Cronjob } from '../../api/types/system-info';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { actionKey, fromInput, type IntervalUnit, joinInterval, splitInterval, stateColor, toInput } from './cronjobs';
import { useCronjobTexts } from './cronjobTexts';
import LoadState from './LoadState.vue';

const props = defineProps<{ id?: string }>();
const { t, te } = useI18n();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const router = useRouter();
const ask = useConfirm();
const { explanation, intervalText } = useCronjobTexts();

const UNITS: readonly IntervalUnit[] = ['minutes', 'hours', 'days', 'seconds'];
/** Placeholder for the e-mail address of the shop */
const SHOP_MAIL = '{$sConfig.sMAIL}';

const job = ref<Cronjob | null>(null);
const actions = ref<Array<{ action: string; plugin: string | null }>>([]);
const loadError = ref<string | null>(null);
const loading = ref(false);
const actionError = ref<string | null>(null);
const actionDone = ref<string | null>(null);
const acting = ref(false);

const empty = { name: '', action: '', active: true, disableOnError: false, everyCall: false, amount: '1' as string | number, unit: 'days' as IntervalUnit, nextRunAt: '', informTemplate: '', informMail: '' };
const edit = ref({ ...empty });
const original = ref('');
const dirty = computed(() => JSON.stringify(edit.value) !== original.value);
let leaving = false;
useUnsavedChanges(() => dirty.value && !leaving);

const canSave = computed(() => session.can('config', props.id ? 'update' : 'create'));
const seconds = computed(() => (edit.value.everyCall ? 0 : joinInterval(edit.value.amount, edit.value.unit)));
const own = computed(() => job.value === null || job.value.origin === 'own');
const about = computed(() => explanation(edit.value.action));
const hasMail = computed(() => actionKey(edit.value.action) === 'articlestock' || edit.value.informTemplate !== '' || edit.value.informMail !== '');
const actionChoices = computed(() => {
  const current = job.value?.action;

  return [
    ...(current !== undefined ? [{ value: current, title: current, props: {} }] : []),
    ...actions.value.map((item) => ({ value: item.action, title: item.action, props: { subtitle: explanation(item.action) ?? item.plugin ?? '' } })),
  ];
});

function show(next: Cronjob | null): void {
  job.value = next;
  const interval = splitInterval(next?.interval ?? 86400);
  edit.value = next === null ? { ...empty } : {
    name: next.name,
    action: next.action,
    active: next.active,
    disableOnError: next.disableOnError,
    everyCall: next.interval === 0,
    amount: next.interval === 0 ? '1' : interval.amount,
    unit: interval.unit,
    nextRunAt: toInput(next.nextRunAt),
    informTemplate: next.informTemplate,
    informMail: next.informMail,
  };
  original.value = JSON.stringify(edit.value);
}

async function load(): Promise<void> {
  const id = props.id;
  leaving = false;
  loadError.value = null;
  loading.value = true;
  try {
    if (id === undefined) {
      show(null);
    } else {
      const answer = await session.api().get<Cronjob>(`/cronjobs/${id}`);
      if (props.id !== id) {
        return;
      }
      show(answer);
    }
    if (own.value) {
      actions.value = (await session.api().get<{ data: typeof actions.value }>('/cronjobs/actions')).data;
    }
  } catch (error) {
    noteMissing(error);
    loadError.value = t(error instanceof ApiError && error.status === 404 ? 'cronjobs.notFound' : 'systemInfo.loadFailed');
  } finally {
    loading.value = false;
  }
}
watch(() => props.id, (id) => {
  // Saving a new job leads to its page, which is filled already
  if (id === undefined || String(job.value?.id) !== id) {
    void load();
  }
}, { immediate: true });

function codeKey(problem: Problem): string | null {
  const key = `cronjobs.problem.${problem.code ?? ''}`;

  return te(key) ? key : null;
}

let refused: string | null = null;
const { saving, conflict, errors, message, save: send, clear } = useSave<object, Cronjob>({
  // read with every saving: after creating, the same component goes on as the page of the new job
  get method() { return props.id ? 'put' : 'post'; },
  path: () => (props.id ? `/cronjobs/${props.id}` : '/cronjobs'),
  changed: () => job.value?.changed ?? null,
  problemKey: (problem) => {
    refused = problem.code ?? null;

    return codeKey(problem);
  },
  done: (answer) => {
    show(answer);
    if (!props.id) {
      leaving = true;
      void router.replace({ name: 'cronjob', params: { id: answer.id } });
    }
  },
});

function body(): object {
  const { everyCall, amount, unit, nextRunAt, action, ...rest } = edit.value;
  // The hidden seconds of an unchanged time must not be lost
  const next = nextRunAt === toInput(job.value?.nextRunAt ?? null) ? null : fromInput(nextRunAt);

  return { ...rest, ...(own.value ? { action } : {}), interval: seconds.value ?? -1, ...(next !== null ? { nextRunAt: next } : {}) };
}

async function save(force = false): Promise<void> {
  actionDone.value = null;
  actionError.value = null;
  refused = null;
  if (await send(body(), force) || refused !== 'background_runs') {
    return;
  }
  clear();
  if (await ask({ title: t('cronjobs.background.confirmTitle'), text: t('cronjobs.background.confirmText'), confirmLabel: t('cronjobs.save'), danger: true })) {
    await send({ ...body(), confirmed: true }, force);
  }
}

function fieldErrors(field: string): string[] {
  return errors.value.filter((error) => error.field === field).map(({ code }) => t(te(`cronjobs.error.${code}`) ? `cronjobs.error.${code}` : 'cronjobs.error.invalid'));
}

/** Runs an action of the job; its answer is the current state. */
async function act(path: string, send: object, done: string): Promise<string | null> {
  if (job.value === null || acting.value) {
    return null;
  }
  acting.value = true;
  actionError.value = null;
  actionDone.value = null;
  clear();
  try {
    show(await session.api().post<Cronjob>(`/cronjobs/${job.value.id}/${path}`, send));
    actionDone.value = t(done);

    return null;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    const { problem } = error;
    if (problem.code !== 'unclear') {
      actionError.value = t(codeKey(problem) ?? problemKey(problem));
    }

    return problem.code ?? null;
  } finally {
    acting.value = false;
  }
}

async function release(): Promise<void> {
  if (job.value === null) {
    return;
  }
  let uncertain = !job.value.safeToRelease;
  for (;;) {
    const agreed = await ask(uncertain
      ? { title: t('cronjobs.release.unclearTitle'), text: t('cronjobs.release.unclearText'), confirmLabel: t('cronjobs.release.anyway'), danger: true }
      : { title: t('cronjobs.release.title'), text: t('cronjobs.release.text'), confirmLabel: t('cronjobs.release.button') });
    if (!agreed) {
      return;
    }
    // The state may have become uncertain since the page was loaded
    if (await act('release', uncertain ? { confirmed: true } : {}, 'cronjobs.release.done') !== 'unclear' || uncertain) {
      return;
    }
    uncertain = true;
  }
}

async function runNext(): Promise<void> {
  if (await ask({ title: t('cronjobs.run.title'), text: t('cronjobs.run.text'), confirmLabel: t('cronjobs.run.button') })) {
    await act('run', {}, 'cronjobs.run.done');
  }
}

const { remove, busy: deleting, error: deleteError } = useDelete({
  type: 'cron-job',
  path: (id) => `/cronjobs/${id}`,
  text: () => t('cronjobs.deleteText'),
  problemKey: codeKey,
  done: () => {
    leaving = true;
    void router.push({ name: 'cronjobs' });
  },
});
</script>

<template>
  <PageHeader :title="job ? job.title : t(id ? 'cronjobs.one' : 'cronjobs.create')" :subtitle="job ? (about ?? undefined) : id ? undefined : t('cronjobs.createText')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'cronjobs' }">{{ t('cronjobs.back') }}</v-btn>
      <v-btn v-if="job && job.deletable && session.can('config', 'delete')" variant="text" color="error" :loading="deleting" @click="remove(job.id, job.name)">{{ t('confirm.delete') }}</v-btn>
    </template>
  </PageHeader>
  <LoadState :busy="loading" :error="loadError" @retry="load" />
  <v-alert v-if="deleteError" type="error" variant="tonal" role="alert" class="mb-3">{{ deleteError }}</v-alert>

  <div v-if="!loading && loadError === null" class="page">
    <v-alert v-if="job && !job.handled" type="warning" variant="tonal" class="mb-4">{{ t('cronjobs.notHandled') }}</v-alert>

    <v-card v-if="job" variant="outlined" class="mb-4">
      <v-card-title tag="h2">{{ t('cronjobs.stateTitle') }}</v-card-title>
      <v-card-text>
        <p class="mb-2"><v-chip size="small" variant="tonal" :color="stateColor(job.state)" class="mr-2">{{ t(`cronjobs.state.${job.state}`) }}</v-chip>{{ t(`cronjobs.stateText.${job.state}`) }}</p>
        <p class="mb-2">{{ t('cronjobs.times', { start: formatDateTime(job.lastStartAt), end: formatDateTime(job.lastEndAt), next: job.active ? formatDateTime(job.nextRunAt) : '–' }) }}</p>
        <v-alert v-if="job.error" type="error" variant="tonal" class="mb-3" :title="t('cronjobs.lastError')"><span class="break">{{ job.error }}</span></v-alert>
        <v-alert v-if="actionError" type="error" variant="tonal" class="mb-3" role="alert">{{ actionError }}</v-alert>
        <v-alert v-if="actionDone" type="success" variant="tonal" class="mb-3" role="status">{{ actionDone }}</v-alert>
        <div v-if="session.can('config', 'update')" class="d-flex flex-wrap ga-2">
          <v-btn v-if="job.blocked" color="primary" variant="flat" :loading="acting" :disabled="dirty" @click="release">{{ t('cronjobs.release.button') }}</v-btn>
          <v-btn v-else-if="job.active && job.state !== 'running'" variant="tonal" :loading="acting" :disabled="dirty || job.state === 'due'" @click="runNext">{{ t('cronjobs.run.button') }}</v-btn>
          <v-btn variant="text" :disabled="dirty || acting" @click="load">{{ t('cronjobs.setup.refresh') }}</v-btn>
        </div>
        <details v-if="job.result.length > 0" class="mt-3">
          <summary>{{ t('cronjobs.result') }}</summary>
          <dl>
            <template v-for="(item, index) in job.result" :key="index">
              <dt v-if="item.name !== ''">{{ item.name }}</dt>
              <dd class="break">{{ item.value }}</dd>
            </template>
          </dl>
        </details>
      </v-card-text>
    </v-card>

    <form @submit.prevent="save()">
      <v-card variant="outlined" class="mb-4">
        <v-card-title tag="h2">{{ t('cronjobs.task') }}</v-card-title>
        <v-card-text>
          <v-combobox
            v-if="own"
            :model-value="edit.action"
            :items="actionChoices"
            :return-object="false"
            :label="`${t('cronjobs.action')} *`"
            :hint="t('cronjobs.actionHint')"
            persistent-hint
            :readonly="!canSave"
            :error-messages="fieldErrors('action')"
            class="mb-3"
            @update:model-value="edit.action = $event ?? ''"
          />
          <p v-if="own && about" class="mb-3" role="status">{{ about }}</p>
          <v-text-field v-model="edit.name" :label="`${t('cronjobs.name')} *`" :hint="t(own ? 'cronjobs.nameHint' : 'cronjobs.nameHintCore')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="fieldErrors('name')" />
          <p v-if="!own" class="mt-3 mb-0 text-body-2 text-medium-emphasis break">{{ t('cronjobs.technical', { action: edit.action }) }}</p>
        </v-card-text>
      </v-card>

      <v-card variant="outlined" class="mb-4">
        <v-card-title tag="h2">{{ t('cronjobs.when') }}</v-card-title>
        <v-card-text>
          <v-switch v-model="edit.active" :label="t('cronjobs.active')" color="primary" density="compact" :readonly="!canSave" hide-details />
          <p class="text-body-2 text-medium-emphasis mb-3">{{ t('cronjobs.activeHint') }}</p>
          <v-checkbox v-model="edit.everyCall" :label="t('cronjobs.everyCallLabel')" density="compact" :readonly="!canSave" hide-details />
          <div v-if="!edit.everyCall" class="d-flex flex-wrap ga-3 mt-2">
            <v-text-field v-model="edit.amount" type="number" min="1" step="1" class="amount" :label="`${t('cronjobs.amount')} *`" :readonly="!canSave" :error-messages="fieldErrors('interval')" />
            <v-select v-model="edit.unit" class="amount" :items="UNITS.map((unit) => ({ value: unit, title: t(`cronjobs.unit.${unit}`) }))" :label="t('cronjobs.unitTitle')" :readonly="!canSave" />
          </div>
          <p v-if="seconds !== null" class="mb-3" role="status">{{ t('cronjobs.preview', { interval: intervalText(seconds) }) }}</p>
          <v-text-field v-model="edit.nextRunAt" type="datetime-local" class="time" :label="t('cronjobs.nextRun')" :hint="t(id ? 'cronjobs.nextRunHint' : 'cronjobs.firstRunHint')" persistent-hint :readonly="!canSave" :error-messages="fieldErrors('nextRunAt')" />
        </v-card-text>
      </v-card>

      <v-card variant="outlined" class="mb-4">
        <v-card-title tag="h2">{{ t('cronjobs.onError') }}</v-card-title>
        <v-card-text>
          <v-switch v-model="edit.disableOnError" :label="t('cronjobs.disableOnError')" color="primary" density="compact" :readonly="!canSave" hide-details />
          <p class="text-body-2 text-medium-emphasis mb-0">{{ t('cronjobs.disableOnErrorHint') }}</p>
        </v-card-text>
      </v-card>

      <v-card v-if="hasMail" variant="outlined" class="mb-4">
        <v-card-title tag="h2">{{ t('cronjobs.mail') }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="edit.informMail" class="mb-3" :label="t('cronjobs.informMail')" :hint="t('cronjobs.informMailHint', { placeholder: SHOP_MAIL })" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="fieldErrors('informMail')" />
          <v-text-field v-model="edit.informTemplate" :label="t('cronjobs.informTemplate')" :hint="t('cronjobs.informTemplateHint')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="fieldErrors('informTemplate')" />
        </v-card-text>
      </v-card>

      <SaveMessages :message="message" :conflict="conflict" @reload="clear(); load()" @force="save(true)" />
      <div v-if="canSave" class="save-row">
        <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ t('cronjobs.save') }}</v-btn>
      </div>
    </form>
  </div>
</template>

<style scoped>
.page {
  max-width: 820px;
}
.amount {
  flex: 1 1 160px;
  max-width: 240px;
}
.time {
  max-width: 320px;
}
.break {
  overflow-wrap: anywhere;
  white-space: pre-wrap;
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
