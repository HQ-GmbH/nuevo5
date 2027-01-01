<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// DATEV export (docs/handbuch/datev-export.md): preview, trial export and final export of a period as runs of the
// common background processing (cron job or "nuevo5:runs:work"); the page only loads the run again and again to show
// the progress, with a hint if no worker runs. Cancelling, totals per account, documents with errors and hints,
// downloads, the protocol of the final exports and the OSS threshold.
import { mdiDelete, mdiDownload } from '@mdi/js';
import { computed, inject, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { POLL_MS, sleep } from '../../backgroundRuns';
import BackgroundRunsHint from '../../components/BackgroundRunsHint.vue';
import DatevLogTable from './DatevLogTable.vue';
import DatevOssPanel from './DatevOssPanel.vue';
import InfoHint from '../../components/InfoHint.vue';
import { apiUrl, type AdminConfig } from '../../config';
import { type DatevExport, type DatevLogEntry, type DatevRun, type DatevSettingsPayload, type DatevStatus, euro, fullSlotLabel, messageText, previousMonth, progress, type RunItem, type RunKind, userLabel } from './datev';
import { formatDate, formatDateRange, formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';

const { t, te, locale } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const status = ref<DatevStatus | null>(null);
const loadError = ref<string | null>(null);
const period = ref(previousMonth());
const pdfs = ref(true);
const debtors = ref(false);
const run = ref<DatevRun | null>(null);
const problems = ref<RunItem[]>([]);
const problemsTotal = ref(0);
const runs = ref<DatevRun[]>([]);
const exportsList = ref<DatevExport[]>([]);
const log = ref<DatevLogEntry[]>([]);
const logTotal = ref(0);
const error = ref<string | null>(null);
const busy = ref(false);
const stopRequested = ref(false);
const confirmFinal = ref(false);
const unlockDialog = ref<DatevExport | null>(null);
const unlockReason = ref('');
const notice = ref<string | null>(null);
let alive = true;
const LOG_STEP = 10;

const numberLocale = computed(() => (locale.value === 'en' ? 'en-GB' : 'de-DE'));
const percent = computed(() => (run.value ? progress(run.value) : 0));

function hintId(name: string): string {
  return `datev-export-hint-${name}`;
}

function problemText(problem: unknown): string {
  if (problem instanceof ApiError) {
    if (problem.problem.status === 403) {
      return t('datev.export.error.forbidden');
    }
    const code = typeof problem.problem.code === 'string' ? problem.problem.code : '';
    const key = `datev.export.error.${code}`;
    return code !== '' && t(key) !== key ? t(key) : (problem.problem.detail ?? t('datev.export.error.generic'));
  }
  return t('datev.export.error.generic');
}

/** More entries of the protocol; new ones shift the pages, so known entries are left out */
async function moreLog(): Promise<void> {
  try {
    const limit = 5 * LOG_STEP;
    const result = await session.api().get<{ data: DatevLogEntry[]; total: number }>(`/datev/log?limit=${limit}&page=${Math.floor(log.value.length / limit) + 1}`);
    const known = new Set(log.value.map((entry) => entry.id));
    log.value = [...log.value, ...result.data.filter((entry) => !known.has(entry.id))].sort((a, b) => b.id - a.id);
    logTotal.value = result.total;
  } catch (problem) {
    error.value = problemText(problem);
  }
}

async function loadLists(): Promise<void> {
  const api = session.api();
  const [runList, exportList, logList] = await Promise.all([
    api.get<{ data: DatevRun[] }>('/datev/runs?limit=10'),
    api.get<{ data: DatevExport[] }>('/datev/exports?limit=20'),
    api.get<{ data: DatevLogEntry[]; total: number }>(`/datev/log?limit=${LOG_STEP}`),
  ]);
  log.value = logList.data;
  logTotal.value = logList.total;
  runs.value = runList.data;
  exportsList.value = exportList.data;
}

async function loadProblems(runId: number): Promise<void> {
  const result = await session.api().get<{ data: RunItem[]; total: number }>(`/datev/runs/${runId}/items?state=error,warning&limit=100`);
  problems.value = result.data;
  problemsTotal.value = result.total;
}

async function start(kind: RunKind): Promise<void> {
  confirmFinal.value = false;
  error.value = null;
  notice.value = null;
  busy.value = true;
  stopRequested.value = false;
  problems.value = [];
  try {
    run.value = await session.api().post<DatevRun>('/datev/runs', { kind, from: period.value.from, to: period.value.to, pdfs: pdfs.value, debtors: debtors.value });
    await work();
  } catch (problem) {
    error.value = problemText(problem);
  } finally {
    busy.value = false;
  }
}

/**
 * Shows the progress of a run worked on in the background until it is finished, cancelled, stopped by the worker or
 * the page is left (the run goes on on the server).
 */
async function work(): Promise<void> {
  const api = session.api();
  while (alive && run.value && run.value.status === 'open') {
    if (stopRequested.value) {
      try {
        run.value = await api.post<DatevRun>(`/datev/runs/${run.value.id}/cancel`);
        break;
      } catch (problem) {
        // The worker is just working on a step; try again
        if (problem instanceof ApiError && problem.problem.code === 'busy') {
          await sleep(POLL_MS);
          continue;
        }
        throw problem;
      }
    }
    if (!run.value.background) {
      // Stopped by the worker (reason shown) or created before the background processing: "Fortsetzen" hands it back
      break;
    }
    await sleep(POLL_MS);
    if (!alive) {
      break;
    }
    run.value = await api.get<DatevRun>(`/datev/runs/${run.value.id}`);
  }
  if (run.value && run.value.status !== 'open') {
    await Promise.all([loadProblems(run.value.id), loadLists(), loadStatus()]);
  }
}

async function show(item: DatevRun): Promise<void> {
  run.value = item;
  error.value = null;
  stopRequested.value = false;
  if (item.status === 'open') {
    busy.value = true;
    try {
      await work();
    } catch (problem) {
      error.value = problemText(problem);
    } finally {
      busy.value = false;
    }
  } else {
    await loadProblems(item.id);
  }
}

/** Cancels the open run (also while it waits for the worker or was stopped by it). */
async function requestCancel(): Promise<void> {
  stopRequested.value = true;
  if (busy.value) {
    return;
  }
  busy.value = true;
  try {
    await work();
  } catch (problem) {
    error.value = problemText(problem);
  } finally {
    busy.value = false;
  }
}

/** Hands an open run (back) to the background processing. */
async function resume(): Promise<void> {
  if (!run.value) {
    return;
  }
  error.value = null;
  busy.value = true;
  try {
    run.value = await session.api().post<DatevRun>(`/datev/runs/${run.value.id}/step`, { background: true });
    await work();
  } catch (problem) {
    error.value = problemText(problem);
  } finally {
    busy.value = false;
  }
}

async function remove(item: DatevRun): Promise<void> {
  try {
    await session.api().delete(`/datev/runs/${item.id}`);
    if (run.value?.id === item.id) {
      run.value = null;
    }
    await loadLists();
  } catch (problem) {
    error.value = problemText(problem);
  }
}

async function unlock(): Promise<void> {
  const target = unlockDialog.value;
  if (!target || unlockReason.value.trim() === '') {
    return;
  }
  try {
    const result = await session.api().post<{ documents: number }>(`/datev/exports/${target.id}/unlock`, { reason: unlockReason.value.trim() });
    notice.value = t('datev.export.unlockDone', { count: result.documents });
    unlockDialog.value = null;
    unlockReason.value = '';
    await loadLists();
  } catch (problem) {
    error.value = problemText(problem);
    unlockDialog.value = null;
  }
}

function fileUrl(item: DatevRun, key: string): string {
  return apiUrl(config, `/datev/runs/${item.id}/download/${key}`);
}

function lastMonth(): void {
  period.value = previousMonth();
}

async function loadStatus(): Promise<void> {
  status.value = await session.api().get<DatevStatus>('/datev/status');
}

onMounted(async () => {
  try {
    const [settings] = await Promise.all([session.api().get<DatevSettingsPayload>('/datev/settings'), loadStatus(), loadLists()]);
    pdfs.value = settings.settings.includePdfs;
    debtors.value = settings.settings.includeDebtors;
  } catch (problem) {
    loadError.value = problem instanceof ApiError && problem.problem.status === 403 ? t('datev.forbidden') : t('datev.loadFailed');
  }
});

onBeforeUnmount(() => {
  // An open run stays open and can be continued from the list
  alive = false;
});
</script>

<template>
  <h1 class="mb-2">{{ t('datev.title') }}</h1>
  <p class="mb-2">{{ t('datev.intro') }}</p>
  <p class="text-body-2 mb-4">{{ t('datev.taxAdvice') }} <router-link :to="{ name: 'datev-settings' }">{{ t('datev.toSettings') }}</router-link></p>
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <template v-else-if="status">
    <v-alert v-if="!status.active" type="info" variant="tonal" class="mb-2">{{ t('datev.inactiveHint') }}</v-alert>
    <v-alert v-if="status.missingSettings.length" type="warning" variant="tonal" class="mb-2">
      {{ t('datev.missingSettings', { fields: status.missingSettings.map((field) => t(`datev.field.${field}`)).join(', ') }) }}
    </v-alert>
    <v-alert v-if="status.missingAccounts.length" type="warning" variant="tonal" class="mb-2">{{ t('datev.missingAccounts', { slots: status.missingAccounts.map((slot) => fullSlotLabel(slot, t)).join(', ') }) }}</v-alert>

    <v-card class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.export.period') }}</v-card-title>
      <v-card-text>
        <v-row dense>
          <v-col cols="12" sm="4"><v-text-field v-model="period.from" type="date" :label="t('datev.export.from')" /></v-col>
          <v-col cols="12" sm="4"><v-text-field v-model="period.to" type="date" :label="t('datev.export.to')" /></v-col>
          <v-col cols="12" sm="4" class="pt-4"><v-btn variant="text" @click="lastMonth">{{ t('datev.export.lastMonth') }}</v-btn></v-col>
        </v-row>
        <div class="d-flex flex-wrap ga-4">
          <div class="d-flex align-start ga-1">
            <v-checkbox v-model="pdfs" :label="t('datev.export.pdfs')" :aria-describedby="hintId('pdfs')" hide-details />
            <InfoHint :id="hintId('pdfs')" :label="t('datev.export.pdfs')" :text="t('datev.help.includePdfs')" />
          </div>
          <div class="d-flex align-start ga-1">
            <v-checkbox v-model="debtors" :label="t('datev.export.debtors')" :aria-describedby="hintId('debtors')" hide-details />
            <InfoHint :id="hintId('debtors')" :label="t('datev.export.debtors')" :text="t('datev.help.includeDebtors')" />
          </div>
        </div>
        <div class="d-flex flex-wrap ga-2 mt-2">
          <v-btn color="primary" variant="tonal" :disabled="busy" @click="start('preview')">{{ t('datev.export.preview') }}</v-btn>
          <v-btn variant="tonal" :disabled="busy" @click="start('trial')">{{ t('datev.export.trial') }}</v-btn>
          <v-btn color="warning" :disabled="busy" @click="confirmFinal = true">{{ t('datev.export.final') }}</v-btn>
        </div>
      </v-card-text>
    </v-card>

    <v-alert v-if="error" type="error" variant="tonal" class="mb-4" role="alert">{{ error }}</v-alert>
    <v-alert v-if="notice" type="success" variant="tonal" class="mb-4" role="status">{{ notice }}</v-alert>

    <v-card v-if="run" class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t(`datev.export.kind.${run.kind}`) }} {{ formatDateRange(run.from, run.to, locale) }}</v-card-title>
      <v-card-text>
        <div aria-live="polite">
          <template v-if="run.status === 'open'">
            <p class="mb-1">{{ t('datev.export.running', { processed: run.processed, total: run.total }) }}</p>
            <v-progress-linear :model-value="percent" color="primary" height="10" rounded :aria-label="t('datev.export.running', { processed: run.processed, total: run.total })" />
            <p v-if="run.background" class="text-body-2 mt-1 mb-0">{{ t('datev.export.background') }}</p>
            <BackgroundRunsHint :run="run" />
            <div class="d-flex ga-2 mt-2">
              <v-btn v-if="!run.background" color="primary" variant="tonal" :disabled="busy || stopRequested" @click="resume">{{ t('datev.export.resume') }}</v-btn>
              <v-btn variant="text" :disabled="stopRequested" @click="requestCancel">{{ t('datev.export.cancel') }}</v-btn>
            </div>
          </template>
          <v-alert v-else :type="run.status === 'done' ? 'success' : run.status === 'failed' ? 'error' : 'info'" variant="tonal" class="mb-2">
            {{ t(`datev.export.${run.status}`) }} {{ run.message ?? '' }}
          </v-alert>
        </div>
        <p class="mb-2">
          {{ t('datev.export.states', { ok: run.summary.states.ok ?? 0, warning: run.summary.states.warning ?? 0, error: run.summary.states.error ?? 0 }) }}
          <template v-if="run.kind === 'preview' && run.total - run.processed === 0 && (run.summary.states.ok ?? 0) + (run.summary.states.warning ?? 0) + (run.summary.states.error ?? 0) < run.total">
            · {{ t('datev.export.exported', { count: run.total - (run.summary.states.ok ?? 0) - (run.summary.states.warning ?? 0) - (run.summary.states.error ?? 0) }) }}
          </template>
        </p>

        <v-alert v-if="run.summary.gaps?.length" type="warning" variant="tonal" class="mb-2">
          {{ t('datev.export.gaps', { list: run.summary.gaps.map((gap) => `${t(`datev.export.type.${gap.type}`)} ${gap.from === gap.to ? gap.from : `${gap.from}–${gap.to}`}`).join(', ') }) }}
        </v-alert>
        <p v-if="run.summary.eInvoices?.files" class="mb-2">{{ t('datev.export.eInvoiceFiles', { count: run.summary.eInvoices.files }) }}</p>
        <v-alert v-if="run.summary.eInvoices?.missing" type="warning" variant="tonal" class="mb-2">
          {{ t('datev.export.eInvoicesMissing', { count: run.summary.eInvoices.missing }) }}
        </v-alert>
        <v-alert v-if="run.summary.zeroPositions?.count" type="info" variant="tonal" class="mb-2">
          <p class="mb-1">{{ t(run.kind === 'preview' ? 'datev.export.zeroPositions' : 'datev.export.zeroPositionsFile', { count: run.summary.zeroPositions.count }) }}</p>
          <ul class="ps-4">
            <li v-for="(item, index) in run.summary.zeroPositions.list" :key="index">
              {{ t('datev.export.zeroPosition', { document: `${t(`datev.export.type.${item.type}`)} ${item.number}`, position: item.position, article: `${item.code} ${item.name}`.trim() }) }}
            </li>
          </ul>
          <p v-if="run.summary.zeroPositions.count > run.summary.zeroPositions.list.length" class="mt-1 mb-0">{{ t('datev.export.zeroMore', { count: run.summary.zeroPositions.count - run.summary.zeroPositions.list.length }) }}</p>
        </v-alert>
        <template v-if="run.summary.accounts.length">
          <h3>{{ t('datev.export.totals') }}</h3>
          <p class="text-body-2">{{ t('datev.export.totalsHint', { count: run.summary.bookings }) }}</p>
          <v-table density="compact" class="mb-2">
            <thead>
              <tr>
                <th scope="col">{{ t('datev.export.account') }}</th>
                <th scope="col">{{ t('datev.export.taxKey') }}</th>
                <th scope="col">{{ t('datev.export.case') }}</th>
                <th scope="col" class="text-right">{{ t('datev.export.rate') }}</th>
                <th scope="col" class="text-right">{{ t('datev.export.debit') }}</th>
                <th scope="col" class="text-right">{{ t('datev.export.credit') }}</th>
                <th scope="col" class="text-right">{{ t('datev.export.count') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in run.summary.accounts" :key="`${row.account}|${row.taxKey}|${row.case}|${row.rate}`">
                <td>{{ row.account }}</td>
                <td>{{ row.taxKey }}</td>
                <td>{{ fullSlotLabel(row.slot, t) }}</td>
                <td class="text-right">{{ row.rate.toLocaleString(numberLocale) }} %</td>
                <td class="text-right">{{ euro(row.debitCents, numberLocale) }}</td>
                <td class="text-right">{{ euro(row.creditCents, numberLocale) }}</td>
                <td class="text-right">{{ row.count }}</td>
              </tr>
            </tbody>
          </v-table>
          <p class="text-body-2">{{ t('datev.export.sum', { debit: euro(run.summary.debitCents, numberLocale), credit: euro(run.summary.creditCents, numberLocale) }) }}</p>
        </template>

        <template v-if="run.status !== 'open'">
          <h3 class="mt-2">{{ t('datev.export.problems') }} ({{ problemsTotal }})</h3>
          <p v-if="problems.length === 0" class="text-body-2">{{ t('datev.export.noProblems') }}</p>
          <v-table v-else density="compact" class="mb-2">
            <thead>
              <tr>
                <th scope="col">{{ t('datev.export.document') }}</th>
                <th scope="col">{{ t('datev.export.date') }}</th>
                <th scope="col">{{ t('datev.export.order') }}</th>
                <th scope="col">{{ t('datev.export.messages') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in problems" :key="item.documentId">
                <td>{{ item.type ? t(`datev.export.type.${item.type}`) : '' }} {{ item.number }}</td>
                <td>{{ formatDate(item.date, locale) }}</td>
                <td>
                  <router-link v-if="item.orderId" :to="{ name: 'order', params: { id: item.orderId } }">{{ item.orderNumber }}</router-link>
                </td>
                <td>
                  <div v-for="(text, index) in item.errors" :key="`e${index}`" class="text-error">{{ text }}</div>
                  <div v-for="(text, index) in item.warnings" :key="`w${index}`">{{ messageText(item.warningCodes?.[index], text, locale, t, te) }}</div>
                </td>
              </tr>
            </tbody>
          </v-table>
          <template v-if="run.files.length">
            <h3 class="mt-2">{{ t('datev.export.files') }}</h3>
            <div class="d-flex flex-wrap ga-2">
              <v-btn v-for="file in run.files" :key="file.key" :href="fileUrl(run, file.key)" :prepend-icon="mdiDownload" variant="tonal" :aria-label="t('datev.export.download', { name: file.name })">{{ file.name }}</v-btn>
            </div>
            <p v-if="run.options.debtors && run.summary.debtors" class="text-body-2 mt-2">{{ t('datev.export.debtorCount', { written: run.summary.debtors.written, unchanged: run.summary.debtors.unchanged }) }}</p>
          </template>
        </template>
      </v-card-text>
    </v-card>

    <v-card class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.oss.title') }}</v-card-title>
      <v-card-text><DatevOssPanel :oss="status.oss" /></v-card-text>
    </v-card>

    <v-card class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.export.runs') }}</v-card-title>
      <v-card-text>
        <v-table density="compact">
          <tbody>
            <tr v-for="item in runs" :key="item.id">
              <td>{{ item.id }}</td>
              <td>{{ t(`datev.export.kind.${item.kind}`) }}</td>
              <td>{{ formatDateRange(item.from, item.to, locale) }}</td>
              <td>{{ t(`datev.export.status.${item.status}`) }}</td>
              <td>{{ userLabel(item.userName, t) }}</td>
              <td class="text-right">
                <v-btn variant="text" size="small" @click="show(item)">{{ t('datev.export.show') }}</v-btn>
                <v-btn v-if="item.kind !== 'final' || item.status !== 'done'" :icon="mdiDelete" variant="text" size="small" :aria-label="`${t('datev.export.delete')} ${item.id}`" @click="remove(item)" />
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <v-card class="mb-8" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.export.exports') }}</v-card-title>
      <v-card-text>
        <p v-if="exportsList.length === 0">{{ t('datev.export.noExports') }}</p>
        <v-table v-else density="compact">
          <thead>
            <tr>
              <th scope="col">#</th>
              <th scope="col">{{ t('datev.export.period') }}</th>
              <th scope="col">{{ t('datev.export.documents') }}</th>
              <th scope="col">{{ t('datev.export.files') }}</th>
              <th scope="col">{{ t('list.actions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in exportsList" :key="item.id">
              <td>{{ item.id }}</td>
              <td>{{ formatDateRange(item.from, item.to, locale) }}<br /><span class="text-caption">{{ formatDateTime(item.createdAt, locale) }} · {{ userLabel(item.userName, t) }}</span></td>
              <td>{{ item.documents }}</td>
              <td><span class="text-caption">{{ item.fileName }}<br />SHA-256 {{ item.sha256.slice(0, 16) }}…</span></td>
              <td class="text-right">
                <v-btn variant="text" size="small" :to="{ name: 'datev-export-detail', params: { id: item.id } }" :aria-label="t('datev.proof.title', { id: item.id })">{{ t('datev.proof.open') }}</v-btn>
                <span v-if="item.unlockedAt" class="text-caption">{{ t('datev.export.unlocked', { date: formatDateTime(item.unlockedAt, locale) }) }}</span>
                <v-btn v-else variant="text" size="small" color="warning" @click="unlockDialog = item">{{ t('datev.export.unlock') }}</v-btn>
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <v-card class="mb-8" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.proof.log') }}</v-card-title>
      <v-card-text>
        <DatevLogTable :entries="log" links />
        <v-btn v-if="log.length < logTotal" variant="text" @click="moreLog">{{ t('datev.proof.logMore') }}</v-btn>
      </v-card-text>
    </v-card>
  </template>

  <v-dialog v-model="confirmFinal" max-width="560">
    <v-card>
      <v-card-title tag="h2">{{ t('datev.export.finalConfirm.title') }}</v-card-title>
      <v-card-text>{{ t('datev.export.finalConfirm.text', { from: formatDate(period.from, locale), to: formatDate(period.to, locale) }) }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="confirmFinal = false">{{ t('datev.export.finalConfirm.cancel') }}</v-btn>
        <v-btn color="warning" variant="tonal" @click="start('final')">{{ t('datev.export.finalConfirm.confirm') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <v-dialog :model-value="unlockDialog !== null" max-width="560" @update:model-value="(open: boolean) => { if (!open) unlockDialog = null; }">
    <v-card v-if="unlockDialog">
      <v-card-title tag="h2">{{ t('datev.export.unlockTitle', { id: unlockDialog.id }) }}</v-card-title>
      <v-card-text>
        <p class="mb-2">{{ t('datev.export.unlockText') }}</p>
        <v-text-field v-model="unlockReason" :label="t('datev.export.unlockReason')" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="unlockDialog = null">{{ t('datev.chartSwitch.cancel') }}</v-btn>
        <v-btn color="warning" variant="tonal" :disabled="unlockReason.trim() === ''" @click="unlock">{{ t('datev.export.unlock') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
