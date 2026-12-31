<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Plugin migration (M1c2, docs/handbuch/plugin-anpassen.md): upload a Shopware 5 plugin, read the report, confirm
// the consent of the vendor, view the changes, create the adapted copy and download it. All texts from the plugin
// (findings, diffs, request template) are shown as text, never as HTML.
import { computed, inject, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { MigrationAnswer, MigrationChange, MigrationJob, MigrationJobSummary, MigrationReport, MigrationRun } from '../../api/types/plugins';
import { apiUrl, type AdminConfig } from '../../config';
import { formatDateTime } from '../integration-tokens/integrationTokens';
import { diffLines, isZipFile, licenceText, migrationProblem, OUTCOMES, outcomeColor, runErrorKey, sortFindings } from './migration';
import PageHeader from '../../components/PageHeader.vue';
import RunProgress from '../../components/RunProgress.vue';
import { useConfirm } from '../../composables/confirm';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ id?: string }>();
const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();
const config = inject<AdminConfig>('config')!;

const jobs = shallowRef<MigrationJobSummary[]>([]);
/** Checks and adaptations of large plugins in the background, and failed ones */
const runs = shallowRef<MigrationRun[]>([]);
const job = shallowRef<MigrationJob | null>(null);
const changes = shallowRef<MigrationChange[] | null>(null);
const unavailable = ref<string | null>(null);
const message = ref<{ type: 'success' | 'error' | 'warning' | 'info'; text: string } | null>(null);
const busy = ref<string | null>(null);
const file = ref<File | null>(null);
const consentConfirmed = ref(false);

const report = computed<MigrationReport | null>(() => job.value?.applied?.report ?? job.value?.report ?? null);
const findings = computed(() => sortFindings(report.value?.findings ?? []));
const skipped = computed(() => Object.entries(report.value?.skipped ?? {}));
const working = computed(() => new Set(runs.value.filter(({ status }) => status === 'running').map(({ jobId }) => jobId)));
const downloadUrl = computed(() => (job.value ? apiUrl(config, `/plugin-migration/jobs/${encodeURIComponent(job.value.id)}/download`) : ''));

function problemText(error: unknown): string {
  const text = error instanceof ApiError ? migrationProblem(error.problem) : null;
  if (text !== null) {
    return t(...text);
  }
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

function pluginName(plugin: { name: string | null; label: string | null; version?: string | null } | null): string {
  if (!plugin) {
    return '–';
  }
  const name = plugin.label || plugin.name || '–';
  return plugin.version ? `${name} ${plugin.version}` : name;
}

async function loadJobs(): Promise<void> {
  try {
    const list = await session.api().get<{ items: MigrationJobSummary[]; runs: MigrationRun[] }>('/plugin-migration/jobs');
    jobs.value = list.items;
    runs.value = list.runs;
    unavailable.value = null;
  } catch (error) {
    if (error instanceof ApiError && [403, 404, 503].includes(error.problem.status)) {
      unavailable.value = t(`migration.unavailable.${error.problem.status}`);
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  }
}

async function loadJob(): Promise<void> {
  job.value = null;
  changes.value = null;
  consentConfirmed.value = false;
  if (!props.id) {
    return;
  }
  try {
    job.value = await session.api().get<MigrationJob>(`/plugin-migration/jobs/${encodeURIComponent(props.id)}`);
  } catch (error) {
    message.value = { type: 'warning', text: problemText(error) };
  }
}

async function run(action: string, work: () => Promise<void>): Promise<void> {
  busy.value = action;
  message.value = null;
  try {
    await work();
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    busy.value = null;
  }
}

function upload(): Promise<void> {
  const chosen = file.value;
  if (!chosen) {
    return Promise.resolve();
  }
  if (!isZipFile(chosen)) {
    message.value = { type: 'error', text: t('migration.onlyZip') };
    return Promise.resolve();
  }
  return run('upload', async () => {
    const form = new FormData();
    form.append('plugin', chosen, chosen.name);
    const created = await session.api().post<MigrationAnswer>('/plugin-migration/jobs', form);
    file.value = null;
    await loadJobs();
    if ('run' in created) {
      message.value = { type: 'info', text: t('migration.inBackground') };
      return;
    }
    await router.push({ name: 'plugin-migration', params: { id: created.id } });
  });
}

function giveConsent(): Promise<void> {
  const current = job.value;
  if (!current || !consentConfirmed.value) {
    return Promise.resolve();
  }
  return run('consent', async () => {
    job.value = await session.api().post<MigrationJob>(`/plugin-migration/jobs/${encodeURIComponent(current.id)}/consent`, { confirmed: true });
    await loadJobs();
  });
}

function loadChanges(): Promise<void> {
  const current = job.value;
  if (!current) {
    return Promise.resolve();
  }
  return run('changes', async () => {
    changes.value = (await session.api().get<{ files: MigrationChange[] }>(`/plugin-migration/jobs/${encodeURIComponent(current.id)}/changes`)).files;
  });
}

function applyChanges(): Promise<void> {
  const current = job.value;
  if (!current) {
    return Promise.resolve();
  }
  return run('apply', async () => {
    const applied = await session.api().post<MigrationAnswer>(`/plugin-migration/jobs/${encodeURIComponent(current.id)}/apply`);
    if ('run' in applied) {
      message.value = { type: 'info', text: t('migration.inBackground') };
    } else {
      job.value = applied;
      showApplied(applied);
    }
    await loadJobs();
  });
}

function showApplied(applied: MigrationJob): void {
  message.value = { type: 'success', text: t('migration.applied', { count: applied.applied?.changedFiles ?? 0 }) };
}

/** A run of the background has ended; the page shows its result if nothing else is open. */
async function runEnded(ended: MigrationRun): Promise<void> {
  message.value = null;
  await loadJobs();
  if (runs.value.some(({ id }) => id === ended.id)) {
    return;
  }
  if (ended.kind === 'check') {
    if (!props.id) {
      await router.push({ name: 'plugin-migration', params: { id: ended.jobId } });
    }
  } else if (props.id === ended.jobId) {
    await loadJob();
    if (job.value) {
      showApplied(job.value);
    }
  }
}

/** Cancelled or removed elsewhere, e.g. in another tab. */
async function runGone(entry: MigrationRun): Promise<void> {
  if (busy.value === 'cancel') {
    return;
  }
  await loadJobs();
  message.value = { type: 'info', text: t('migration.runGone', { name: t(`migration.run.${entry.kind}`, { name: entry.name }) }) };
}

function cancelRun(entry: MigrationRun): Promise<void> {
  return run('cancel', async () => {
    await session.api().delete(`/plugin-migration/runs/${entry.id}`);
    await loadJobs();
  });
}

// Two requests: the shop only knows a newly copied plugin from the next request on. After a failed activation the
// button tries the activation again; the copy is never copied twice.
const NAMESPACES = ['Frontend', 'Backend', 'Core'] as const;
const namespaceNeeded = ref(false);
const namespace = ref<(typeof NAMESPACES)[number] | null>(null);

async function installInShop(): Promise<void> {
  const current = job.value;
  if (!current || (namespaceNeeded.value && !namespace.value)) {
    return;
  }
  const blocked = report.value?.counts.blocked ?? 0;
  const confirmed = await ask({
    title: t('migration.confirmInstallTitle', { name: pluginName(current.plugin) }),
    text: t('migration.confirmInstall'),
    warning: blocked > 0 ? t('migration.confirmInstallBlocked', { count: blocked }) : undefined,
    confirmLabel: t('migration.confirmInstallButton'),
  });
  if (!confirmed) {
    return;
  }
  await run('install', async () => {
    const path = `/plugin-migration/jobs/${encodeURIComponent(current.id)}`;
    let updated = current;
    if (!updated.installed) {
      try {
        updated = await session.api().post<MigrationJob>(`${path}/install`, namespace.value ? { namespace: namespace.value } : undefined);
      } catch (error) {
        if (error instanceof ApiError && error.problem.code === 'namespace_required') {
          namespaceNeeded.value = true;
          message.value = { type: 'warning', text: problemText(error) };
          return;
        }
        throw error;
      }
      job.value = updated;
      namespaceNeeded.value = false;
    }
    if (!updated.installed?.activatedAt) {
      job.value = await session.api().post<MigrationJob>(`${path}/activate`);
    }
    message.value = { type: 'success', text: t('migration.installed', { name: job.value?.installed?.name ?? '' }) };
    await loadJobs();
  });
}

async function remove(entry: MigrationJobSummary): Promise<void> {
  const { id } = entry;
  const confirmed = await ask({
    title: t('migration.confirmDeleteTitle', { name: pluginName(entry.plugin) }),
    text: t('migration.confirmDelete'),
    confirmLabel: t('migration.delete'),
    danger: true,
  });
  if (!confirmed) {
    return;
  }
  await run('delete', async () => {
    await session.api().delete(`/plugin-migration/jobs/${encodeURIComponent(id)}`);
    await loadJobs();
    if (props.id === id) {
      await router.push({ name: 'plugin-migration' });
    }
  });
}

async function copyRequest(): Promise<void> {
  if (!job.value?.consentRequest) {
    return;
  }
  try {
    await navigator.clipboard.writeText(job.value.consentRequest);
    message.value = { type: 'success', text: t('migration.copied') };
  } catch {
    message.value = { type: 'info', text: t('migration.copyManually') };
  }
}

watch(
  () => props.id,
  () => {
    namespaceNeeded.value = false;
    namespace.value = null;
    return loadJob();
  },
);
onMounted(async () => {
  await loadJobs();
  if (!unavailable.value) {
    await loadJob();
  }
});
</script>

<template>
  <PageHeader :title="job ? t('migration.titleOf', { name: pluginName(job.plugin) }) : t('migration.title')" :subtitle="t('migration.intro')" />
  <v-alert type="warning" variant="tonal" class="mb-4">{{ t('migration.testOnly') }}</v-alert>

  <v-alert v-if="unavailable" type="info" variant="tonal" class="mb-4" role="status">{{ unavailable }}</v-alert>
  <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" role="status">{{ message.text }}</v-alert>

  <template v-if="!unavailable">
    <v-card class="mb-6" variant="outlined">
      <v-card-title tag="h2">{{ t('migration.upload') }}</v-card-title>
      <v-card-text>
        <p class="mb-4 text-body-2">{{ t('migration.uploadHint') }}</p>
        <div class="d-flex flex-wrap ga-4 align-center">
          <v-file-input
            v-model="file"
            accept=".zip,application/zip"
            :label="t('migration.file')"
            prepend-icon=""
            class="file"
            hide-details
          />
          <v-btn color="primary" variant="flat" :loading="busy === 'upload'" :disabled="!file" @click="upload">
            {{ t('migration.check') }}
          </v-btn>
        </div>
      </v-card-text>
    </v-card>

    <template v-for="entry in runs" :key="entry.id">
      <v-card v-if="entry.status === 'running'" class="mb-6" variant="outlined">
        <v-card-text>
          <RunProgress
            run-type="plugin_migration"
            :run-id="entry.id"
            :title="t(`migration.run.${entry.kind}`, { name: entry.name })"
            @finished="runEnded(entry)"
            @gone="runGone(entry)"
          />
          <!-- Not "stop" of the progress: nothing can be continued afterwards -->
          <v-btn variant="text" size="small" class="px-0" :disabled="busy !== null" @click="cancelRun(entry)">{{ t('migration.cancelRun') }}</v-btn>
        </v-card-text>
      </v-card>
      <v-alert v-else type="error" variant="tonal" class="mb-6">
        <p>{{ t(`migration.runFailed.${entry.kind}`, { name: entry.name }) }} {{ t(runErrorKey(entry.error)) }}</p>
        <v-btn variant="text" size="small" class="px-0" :disabled="busy !== null" @click="cancelRun(entry)">{{ t('migration.dismiss') }}</v-btn>
      </v-alert>
    </template>

    <h2 class="mb-2">{{ t('migration.uploads') }}</h2>
    <p v-if="jobs.length === 0" class="mb-6 text-body-2">{{ t('migration.noUploads') }}</p>
    <v-table v-else class="mb-6" density="compact">
      <thead>
        <tr>
          <th>{{ t('migration.plugin') }}</th>
          <th>{{ t('migration.result') }}</th>
          <th>{{ t('migration.uploadedAt') }}</th>
          <th class="position-relative"><span class="d-sr-only">{{ t('migration.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="entry in jobs" :key="entry.id" :class="{ current: entry.id === props.id }">
          <td>
            <router-link :to="{ name: 'plugin-migration', params: { id: entry.id } }">{{ pluginName(entry.plugin) }}</router-link>
          </td>
          <td>
            <v-chip v-if="entry.outcome" :color="outcomeColor(entry.outcome)" size="small" label>{{ t(`migration.outcome.${entry.outcome}`) }}</v-chip>
            <span v-else-if="entry.consentRequired && !entry.consentGiven">{{ t('migration.consentPending') }}</span>
            <span v-if="entry.activated" class="ml-2 text-body-2">{{ t('migration.inShop') }}</span>
            <span v-else-if="entry.applied" class="ml-2 text-body-2">{{ t('migration.adaptedCopy') }}</span>
          </td>
          <td>{{ formatDateTime(entry.createdAt, locale) }}</td>
          <td class="text-right">
            <v-btn variant="text" size="small" :disabled="busy !== null || working.has(entry.id)" @click="remove(entry)">{{ t('migration.delete') }}</v-btn>
          </td>
        </tr>
      </tbody>
    </v-table>

    <template v-if="job">
      <v-divider class="mb-4" />
      <h2 class="mb-1">{{ pluginName(job.plugin) }}</h2>
      <p class="text-body-2 mb-4">
        {{ t('migration.licence') }}: {{ licenceText(job.plugin?.licenses) ?? t('migration.noLicence') }}
        · {{ t('migration.expiresAt', { date: formatDateTime(job.expiresAt, locale) }) }}
      </p>

      <v-card v-if="job.consentRequest" class="mb-6" variant="outlined">
        <v-card-title tag="h2">{{ t('migration.consentTitle') }}</v-card-title>
        <v-card-text>
          <p class="mb-2">{{ t('migration.consentText') }}</p>
          <p v-if="job.plugin?.licenseFile === false" class="mb-2">{{ t('migration.noLicenceFile') }}</p>
          <v-textarea :model-value="job.consentRequest" :label="t('migration.requestTemplate')" readonly auto-grow rows="6" class="mb-2" />
          <v-btn variant="text" class="mb-4 px-0" @click="copyRequest">{{ t('migration.copy') }}</v-btn>
          <v-checkbox v-model="consentConfirmed" :label="t('migration.consentConfirm')" hide-details class="mb-2" />
          <v-btn color="primary" variant="flat" :disabled="!consentConfirmed" :loading="busy === 'consent'" @click="giveConsent">
            {{ t('migration.consentSave') }}
          </v-btn>
        </v-card-text>
      </v-card>

      <template v-if="report">
        <h3 class="mb-2">{{ job.applied ? t('migration.reportAfter') : t('migration.report') }}</h3>
        <div class="d-flex flex-wrap ga-2 mb-2">
          <v-chip :color="outcomeColor(report.outcome)" label>{{ t(`migration.outcome.${report.outcome}`) }}</v-chip>
          <v-chip v-for="outcome in OUTCOMES" :key="outcome" variant="outlined" label>
            {{ t(`migration.outcome.${outcome}`) }}: {{ report.counts[outcome] ?? 0 }}
          </v-chip>
        </div>
        <p class="text-body-2 mb-2">{{ t('migration.filesScanned', { count: report.filesScanned }) }}</p>
        <v-alert v-if="!report.complete" type="error" variant="tonal" class="mb-2">{{ t('migration.incomplete') }}</v-alert>

        <div class="d-flex flex-wrap ga-2 mb-4">
          <v-btn variant="tonal" :loading="busy === 'changes'" @click="loadChanges">{{ t('migration.showChanges') }}</v-btn>
          <v-btn color="primary" variant="flat" :loading="busy === 'apply'" :disabled="job.installed !== null || working.has(job.id)" @click="applyChanges">{{ t('migration.apply') }}</v-btn>
          <v-btn v-if="job.applied" :href="downloadUrl" variant="tonal" color="primary">{{ t('migration.download') }}</v-btn>
          <v-select
            v-if="namespaceNeeded && !job.installed"
            v-model="namespace"
            :items="[...NAMESPACES]"
            :label="t('migration.namespace')"
            density="compact"
            hide-details
            style="max-width: 14rem"
          />
          <v-btn
            v-if="job.applied && !job.installed?.activatedAt"
            variant="tonal"
            color="warning"
            :loading="busy === 'install'"
            :disabled="busy !== null || working.has(job.id) || (namespaceNeeded && !namespace)"
            @click="installInShop"
          >{{ job.installed ? t('migration.finishInstall') : t('migration.install') }}</v-btn>
        </div>
        <p v-if="job.applied && !job.installed" class="text-body-2 mb-4">{{ t('migration.installHint') }}</p>
        <v-alert v-if="job.installed" :type="job.installed.activatedAt ? 'success' : 'warning'" variant="tonal" class="mb-4">
          {{ t('migration.installedTo', { directory: job.installed.directory, date: formatDateTime(job.installed.at, locale) }) }}
          <template v-if="job.installed.activatedAt">{{ t('migration.activatedAt', { date: formatDateTime(job.installed.activatedAt, locale) }) }}</template>
          <template v-else>{{ t('migration.notActivated') }}</template>
        </v-alert>

        <v-table v-if="findings.length > 0" density="compact" class="mb-4 findings">
          <thead>
            <tr>
              <th>{{ t('migration.result') }}</th>
              <th>{{ t('migration.location') }}</th>
              <th>{{ t('migration.finding') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(finding, index) in findings" :key="index">
              <td><v-chip :color="outcomeColor(finding.outcome)" size="small" label>{{ t(`migration.outcome.${finding.outcome}`) }}</v-chip></td>
              <td class="location">{{ finding.file }}:{{ finding.line }}</td>
              <td>
                <div class="font-weight-medium">{{ finding.title }} <span class="text-medium-emphasis">({{ finding.rule }}, {{ finding.step }})</span></div>
                <div>{{ finding.message }}</div>
                <div v-if="finding.hint" class="text-body-2 text-medium-emphasis">{{ finding.hint }}</div>
                <div v-if="finding.documentation" class="text-body-2 text-medium-emphasis">{{ t('migration.documentation') }}: {{ finding.documentation }}</div>
              </td>
            </tr>
          </tbody>
        </v-table>
        <p v-else class="mb-4">{{ t('migration.noFindings') }}</p>

        <template v-if="skipped.length > 0">
          <h4 class="mb-1">{{ t('migration.skipped') }}</h4>
          <ul class="mb-4 text-body-2">
            <li v-for="[path, reason] in skipped" :key="path">{{ path }}: {{ reason }}</li>
          </ul>
        </template>

        <template v-if="changes">
          <h3 class="mb-2">{{ t('migration.changes', { count: changes.length }) }}</h3>
          <p v-if="changes.length === 0" class="mb-4">{{ t('migration.noChanges') }}</p>
          <section v-for="change in changes" :key="change.file" class="mb-4">
            <h4>{{ change.file }} <span class="text-body-2 text-medium-emphasis">({{ change.rules.join(', ') }})</span></h4>
            <pre class="diff" :aria-label="t('migration.diffOf', { file: change.file })"><span
              v-for="(line, index) in diffLines(change.diff)"
              :key="index"
              :class="`diff-${line.type}`"
            >{{ line.text }}
</span></pre>
          </section>
        </template>
      </template>
    </template>
  </template>
</template>

<style scoped>
.file {
  flex: 1 1 280px;
  min-width: 0;
  max-width: 480px;
}
.current {
  background: rgba(31, 78, 121, 0.08);
}
.location {
  font-family: monospace;
  overflow-wrap: anywhere;
}
@media (min-width: 960px) {
  .location {
    white-space: nowrap;
  }
}
/* On a phone every finding is a block of its own: three columns would leave no room for the text */
@media (max-width: 759px) {
  .findings thead {
    position: absolute;
    clip-path: inset(50%);
  }
  .findings tr,
  .findings td {
    display: block;
    height: auto !important;
  }
  .findings td {
    border-bottom: 0 !important;
    padding-block: 4px !important;
    overflow-wrap: anywhere;
  }
  .findings tr + tr {
    border-top: 1px solid rgb(var(--v-border-color));
  }
}
.diff {
  font-family: monospace;
  font-size: 0.85rem;
  overflow-x: auto;
  border: 1px solid rgb(var(--v-border-color));
  padding: 8px;
}
.diff-add {
  background: rgba(var(--v-theme-success), 0.12);
  color: rgb(var(--v-theme-success));
}
.diff-remove {
  background: rgba(var(--v-theme-error), 0.1);
  color: rgb(var(--v-theme-error));
}
.diff-hunk,
.diff-meta {
  color: rgb(var(--v-theme-primary));
}
</style>
