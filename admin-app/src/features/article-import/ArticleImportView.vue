<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Import of articles from CSV or XLSX (docs/ROADMAP.md, "Import und Export von Artikeln"): file, assignment of the
// columns with templates and example file, options, test run with the result of every row, import after
// confirmation in steps with progress, undo. Checking and saving happen on the server like the article page and the
// mass editing; every field has a short help text behind an info icon.
import { mdiDelete, mdiDownload, mdiOpenInNew } from '@mdi/js';
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { formatValue } from '../articles/articleMassEdit';
import {
  delimiterTitle,
  duplicateFields,
  fieldHelp,
  fieldLabel,
  GROUP_ORDER,
  hasWork,
  importProgress,
  mappingFromApi,
  mappingToApi,
  megabytes,
  proposeMapping,
  type ImportExportField,
  type ImportExportFieldsResponse,
  type ImportFile,
  type ImportOptions,
  type ImportRow,
  type ImportRowChange,
  type ImportRun,
  type ImportTemplate,
} from './articleImportExport';
import ImportExportHint from './ImportExportHint.vue';
import { apiUrl, type AdminConfig } from '../../config';
import { formatDate } from '../customers/customers';
import ShellLayout from '../../layouts/ShellLayout.vue';
import { useSessionStore } from '../../stores/session';
import { watchRun } from '../../backgroundRuns';
import BackgroundRunsHint from '../../components/BackgroundRunsHint.vue';

const { t, te, locale } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const meta = ref<ImportExportFieldsResponse | null>(null);
const loadError = ref<string | null>(null);
const error = ref<string | null>(null);
const notice = ref<string | null>(null);
const templates = ref<ImportTemplate[]>([]);
const templateId = ref<number | null>(null);
const runs = ref<ImportRun[]>([]);

const chosenFile = ref<File | File[] | null>(null);
const file = ref<ImportFile | null>(null);
/** Column of the file => field name (null: not imported) */
const columns = ref<Record<string, string | null>>({});
const options = ref<ImportOptions>({ delimiter: ';', encoding: 'UTF-8', decimal: ',', emptyCells: 'keep', create: true, update: true, backup: true });

const run = ref<ImportRun | null>(null);
const working = ref<'upload' | 'check' | 'step' | 'restore' | null>(null);
/** Stop watching the run (page left); the run goes on on the server */
const watchStopped = ref(false);
const confirmImport = ref(false);
const confirmRestore = ref(false);
const deleteRunId = ref<number | null>(null);
const templateName = ref('');

const rows = ref<ImportRow[]>([]);
const rowsTotal = ref(0);
const rowsPage = ref(1);
const rowsFilter = ref<string>('all');
const ROW_PAGE = 50;

const fields = computed(() => meta.value?.fields ?? []);
const fieldsByName = computed(() => new Map(fields.value.map((field) => [field.name, field])));
const label = (field: ImportExportField): string => fieldLabel(field, t);

onMounted(load);
onBeforeUnmount(() => {
  watchStopped.value = true;
});

async function load(): Promise<void> {
  try {
    meta.value = await session.api().get<ImportExportFieldsResponse>('/articles/import-export/fields');
    options.value = { ...meta.value.importOptions };
  } catch (e) {
    loadError.value = problemText(e, t('importExport.loadFailed'));
    return;
  }
  if (!meta.value.canImport) {
    loadError.value = t('importExport.forbidden');
    return;
  }
  await Promise.all([loadTemplates(), loadRuns()]);
}
async function loadTemplates(): Promise<void> {
  try {
    templates.value = (await session.api().get<{ items: ImportTemplate[] }>('/articles/import-templates')).items;
  } catch {
    templates.value = [];
  }
}
async function loadRuns(): Promise<void> {
  try {
    runs.value = (await session.api().get<{ items: ImportRun[] }>('/articles/import/runs')).items;
  } catch {
    runs.value = [];
  }
}

// ---- 1. File ----

const exampleUrl = (format: 'csv' | 'xlsx'): string => apiUrl(config, `/articles/import/example?format=${format}${templateId.value !== null ? `&template=${templateId.value}` : ''}`);
const fileHelp = computed(() => t('importExport.file.inputHelp', {
  size: megabytes(meta.value?.limits.maxFileSize ?? 0),
  rows: new Intl.NumberFormat(locale.value).format(meta.value?.limits.maxImportRows ?? 0),
}));

function selectedFile(): File | null {
  const value = chosenFile.value;
  return Array.isArray(value) ? (value[0] ?? null) : value;
}

async function upload(): Promise<void> {
  const chosen = selectedFile();
  if (chosen === null || working.value !== null) {
    return;
  }
  if (meta.value !== null && chosen.size > meta.value.limits.maxFileSize) {
    error.value = t('importExport.file.tooLarge', { size: megabytes(meta.value.limits.maxFileSize) });
    return;
  }
  working.value = 'upload';
  error.value = null;
  notice.value = null;
  run.value = null;
  try {
    const form = new FormData();
    form.append('file', chosen, chosen.name);
    setFile(await session.api().post<ImportFile>('/articles/import/uploads', form));
  } catch (e) {
    error.value = fileProblem(e);
  } finally {
    working.value = null;
  }
}

async function reread(): Promise<void> {
  if (file.value === null || working.value !== null) {
    return;
  }
  working.value = 'upload';
  error.value = null;
  try {
    setFile(await session.api().post<ImportFile>(`/articles/import/uploads/${file.value.fileId}`, { delimiter: options.value.delimiter, encoding: options.value.encoding }), true);
  } catch (e) {
    error.value = fileProblem(e);
  } finally {
    working.value = null;
  }
}

function setFile(read: ImportFile, keepColumns = false): void {
  const previous = columns.value;
  file.value = read;
  options.value = { ...options.value, ...read.options };
  const template = templates.value.find((item) => item.id === templateId.value);
  let proposed: Record<string, string>;
  if (keepColumns) {
    proposed = Object.fromEntries(Object.entries(previous).filter((entry): entry is [string, string] => entry[1] !== null && read.headers.includes(entry[0])));
  } else if (template !== undefined) {
    proposed = mappingFromApi(template.mapping, read.headers);
  } else {
    proposed = proposeMapping(read.headers, fields.value, allLabels);
  }
  columns.value = Object.fromEntries(read.headers.filter((header) => header !== '').map((header) => [header, proposed[header] ?? null]));
  notice.value = t('importExport.file.read', { name: read.name, columns: read.headers.length });
}

/** Labels of a field in all languages, so that a file with German or English column names is recognised. */
function allLabels(field: ImportExportField): string[] {
  return ['de', 'en'].map((code) => fieldLabel(field, (key, values) => t(key, values ?? {}, { locale: code })));
}

function fileProblem(e: unknown): string {
  if (e instanceof ApiError) {
    const code = e.problem.code ?? '';
    const limit = (e.problem as { limit?: number }).limit;
    if (e.status === 413) {
      return t('importExport.file.tooLarge', { size: megabytes(meta.value?.limits.maxFileSize ?? 0) });
    }
    if (code === 'format') {
      return t('importExport.file.format');
    }
    const reason = code.startsWith('file_') ? code.slice(5) : '';
    if (['encoding', 'empty', 'columns'].includes(reason)) {
      return t(`importExport.file.${reason}`);
    }
    if (reason === 'rows') {
      return t('importExport.file.rows', { limit: limit ?? meta.value?.limits.maxImportRows ?? 0 });
    }
    if (reason !== '') {
      return t('importExport.file.invalid');
    }
  }
  return problemText(e, t('importExport.file.invalid'));
}

// ---- 2. Columns, templates, options ----

const sampleOf = (index: number): string => (file.value?.sample ?? []).map((row) => row[index] ?? '').filter((value) => value !== '').slice(0, 3).join(' · ');
const fieldChoices = computed(() => {
  const choices: Array<{ title: string; value: string | null; props?: Record<string, unknown> }> = [{ title: t('importExport.mapping.ignore'), value: null }];
  for (const group of GROUP_ORDER) {
    const inGroup = fields.value.filter((field) => field.group === group);
    if (inGroup.length === 0) {
      continue;
    }
    choices.push({ title: t(`importExport.groups.${group}`), value: `__group_${group}`, props: { disabled: true, class: 'font-weight-bold' } });
    for (const field of inGroup) {
      choices.push({ title: label(field), value: field.name });
    }
  }
  return choices;
});
const mapping = computed(() => mappingToApi(columns.value));
const duplicates = computed(() => duplicateFields(columns.value));
const mappingError = computed(() => {
  if (duplicates.value.length > 0) {
    return t('importExport.mapping.duplicate', { fields: duplicates.value.map((name) => fieldTitle(name)).join(', ') });
  }
  return mapping.value.number === undefined ? t('importExport.mapping.required') : null;
});
const isCsv = computed(() => file.value?.format === 'csv');
const delimiterChoices = computed(() => (meta.value?.delimiters ?? [';', ',', '\t', '|']).map((value) => ({ title: delimiterTitle(value, t), value })));
const decimalChoices = computed(() => [{ title: t('importExport.decimals.comma'), value: ',' }, { title: t('importExport.decimals.point'), value: '.' }]);
const emptyChoices = computed(() => [{ title: t('importExport.options.keep'), value: 'keep' }, { title: t('importExport.options.clear'), value: 'clear' }]);

watch(templateId, (id) => {
  const template = templates.value.find((item) => item.id === id);
  if (template === undefined) {
    return;
  }
  options.value = { ...options.value, ...template.options };
  templateName.value = template.name;
  if (file.value !== null) {
    const fromTemplate = mappingFromApi(template.mapping, file.value.headers);
    columns.value = Object.fromEntries(Object.keys(columns.value).map((header) => [header, fromTemplate[header] ?? null]));
  }
});

async function saveTemplate(): Promise<void> {
  const name = templateName.value.trim();
  if (name === '' || mappingError.value !== null) {
    return;
  }
  error.value = null;
  const existing = templates.value.find((item) => item.name === name);
  const body = { name, mapping: mapping.value, options: options.value };
  try {
    const saved = existing !== undefined
      ? await session.api().put<ImportTemplate>(`/articles/import-templates/${existing.id}`, body)
      : await session.api().post<ImportTemplate>('/articles/import-templates', body);
    await loadTemplates();
    templateId.value = saved.id;
    notice.value = t('importExport.mapping.templateSaved', { name: saved.name });
  } catch (e) {
    error.value = e instanceof ApiError && e.problem.errors?.some((item) => item.code === 'taken') ? t('importExport.mapping.templateTaken') : problemText(e, '');
  }
}

async function deleteTemplate(): Promise<void> {
  if (templateId.value === null) {
    return;
  }
  try {
    await session.api().delete(`/articles/import-templates/${templateId.value}`);
    templateId.value = null;
    templateName.value = '';
    await loadTemplates();
  } catch (e) {
    error.value = problemText(e, '');
  }
}

// ---- 3./4. Test run, import, undo ----

const progress = computed(() => (run.value === null ? 0 : importProgress(run.value)));
const statusText = computed(() => {
  const current = run.value;
  if (current === null) {
    return '';
  }
  const done = (count: number): string => new Intl.NumberFormat(locale.value).format(count);
  switch (current.status) {
    case 'checking':
      return t('importExport.check.running', { done: done(current.total - current.plans.pending), total: done(current.total) });
    case 'checked':
      return t('importExport.check.done', { total: done(current.total) });
    case 'open':
      return current.background
        ? t('importExport.run.running', { done: done(current.total - current.counts.open), total: done(current.total) })
        : t('importExport.run.paused');
    case 'done':
      return t('importExport.run.done');
    case 'restoring':
      return t('importExport.run.restoring', { open: done(current.counts.changed) });
    default:
      return t('importExport.run.restored');
  }
});

async function startCheck(): Promise<void> {
  if (file.value === null || mappingError.value !== null || working.value !== null) {
    return;
  }
  working.value = 'check';
  error.value = null;
  notice.value = null;
  try {
    const body = { fileId: file.value.fileId, mapping: mapping.value, options: options.value, background: true };
    run.value = await session.api().post<ImportRun>('/articles/import/runs', body);
    file.value = null;
    chosenFile.value = null;
  } catch (e) {
    working.value = null;
    error.value = e instanceof ApiError && e.problem.errors !== undefined ? mappingProblems(e) : fileProblem(e);
    return;
  }
  working.value = null;
  await follow('check');
}

/** Hands the test run, the import or the undo to the background and shows the progress. */
async function work(kind: 'check' | 'step' | 'restore'): Promise<void> {
  if (run.value === null || working.value !== null) {
    return;
  }
  error.value = null;
  try {
    run.value = await session.api().post<ImportRun>(`/articles/import/runs/${run.value.id}/${kind}`, { background: true });
  } catch (e) {
    error.value = e instanceof ApiError && e.status === 409 && e.problem.code === 'busy' ? t('importExport.busy') : problemText(e, '');
    return;
  }
  await follow(kind);
}
/** Shows the progress of the run in the background until it is finished, paused or the page is left. */
async function follow(kind: 'check' | 'step' | 'restore'): Promise<void> {
  if (run.value === null || working.value !== null) {
    return;
  }
  working.value = kind;
  watchStopped.value = false;
  try {
    await watchRun(
      run.value,
      (current) => session.api().get<ImportRun>(`/articles/import/runs/${current.id}`),
      (current) => {
        run.value = current;
      },
      (current) => finished(current, kind),
      () => watchStopped.value,
    );
  } catch (e) {
    error.value = problemText(e, '');
  } finally {
    working.value = null;
  }
  if (watchStopped.value) {
    return;
  }
  rowsPage.value = 1;
  await Promise.all([loadRows(), loadRuns()]);
}
function finished(current: ImportRun, kind: 'check' | 'step' | 'restore'): boolean {
  if (kind === 'check') {
    return current.status !== 'checking';
  }
  if (kind === 'step') {
    return current.status === 'done' || current.counts.open === 0;
  }
  return current.status === 'restored';
}
/** Pauses the run: the server finishes the current rows and stops. */
async function pause(): Promise<void> {
  if (run.value === null) {
    return;
  }
  try {
    run.value = await session.api().post<ImportRun>(`/articles/import/runs/${run.value.id}/pause`, {});
  } catch (e) {
    error.value = problemText(e, '');
  }
}
async function runImport(): Promise<void> {
  confirmImport.value = false;
  rowsFilter.value = 'all';
  await work('step');
}
async function restore(): Promise<void> {
  confirmRestore.value = false;
  await work('restore');
}
function reset(): void {
  run.value = null;
  file.value = null;
  chosenFile.value = null;
  rows.value = [];
  notice.value = null;
  error.value = null;
}

async function openRun(item: ImportRun): Promise<void> {
  file.value = null;
  run.value = item;
  rowsFilter.value = 'all';
  rowsPage.value = 1;
  await loadRows();
  if (item.background) {
    await follow(item.status === 'checking' ? 'check' : item.status === 'restoring' ? 'restore' : 'step');
  }
}
async function deleteRun(): Promise<void> {
  const id = deleteRunId.value;
  deleteRunId.value = null;
  if (id === null) {
    return;
  }
  try {
    await session.api().delete(`/articles/import/runs/${id}`);
    if (run.value?.id === id) {
      reset();
    }
    await loadRuns();
  } catch (e) {
    error.value = problemText(e, '');
  }
}

// ---- Rows ----

const filterChoices = computed(() => {
  const current = run.value;
  if (current === null) {
    return [];
  }
  const afterImport = ['open', 'done', 'restoring', 'restored'].includes(current.status);
  const choices: Array<{ value: string; title: string; count: number | null }> = [{ value: 'all', title: t('importExport.rows.all'), count: current.total }];
  if (afterImport) {
    for (const state of ['created', 'changed', 'unchanged', 'failed', 'skipped', 'restored', 'restoreFailed'] as const) {
      if (current.counts[state] > 0) {
        choices.push({ value: state, title: t(`importExport.states.${state}`), count: current.counts[state] });
      }
    }
  } else {
    for (const plan of ['new', 'change', 'unchanged', 'error', 'skip'] as const) {
      choices.push({ value: plan, title: t(`importExport.plans.${plan}`), count: current.plans[plan] });
    }
  }
  if (current.warnings > 0) {
    choices.push({ value: 'warning', title: t('importExport.rows.warning'), count: current.warnings });
  }
  return choices;
});
const rowPages = computed(() => Math.max(1, Math.ceil(rowsTotal.value / ROW_PAGE)));

async function loadRows(): Promise<void> {
  if (run.value === null) {
    return;
  }
  const filter = rowsFilter.value === 'all' ? '' : `&filter=${encodeURIComponent(rowsFilter.value)}`;
  try {
    const page = await session.api().get<{ items: ImportRow[]; total: number }>(`/articles/import/runs/${run.value.id}/rows?page=${rowsPage.value}${filter}`);
    rows.value = page.items;
    rowsTotal.value = page.total;
  } catch (e) {
    error.value = problemText(e, '');
  }
}
watch(rowsFilter, () => {
  rowsPage.value = 1;
  void loadRows();
});
watch(rowsPage, () => void loadRows());

function rowResult(row: ImportRow): { text: string; color: string } {
  const afterImport = run.value !== null && ['open', 'done', 'restoring', 'restored'].includes(run.value.status) && row.state !== 'open';
  if (afterImport || row.plan === null) {
    const colors: Record<string, string> = { created: 'success', changed: 'success', failed: 'error', restoreFailed: 'error', restored: 'info' };
    const color = colors[row.state] ?? 'default';
    return { text: te(`importExport.states.${row.state}`) ? t(`importExport.states.${row.state}`) : row.state, color };
  }
  const colors: Record<string, string> = { new: 'success', change: 'primary', error: 'error' };
  const color = colors[row.plan] ?? 'default';
  return { text: t(`importExport.plans.${row.plan}`), color };
}

/** Name of a field in changes and errors: fields of the file, fields of the mass editing, otherwise the name. */
function fieldTitle(name: string, customerGroup?: string): string {
  if (name === '') {
    return t('importExport.rows.line');
  }
  const direct = fieldsByName.value.get(name) ?? (customerGroup !== undefined ? fieldsByName.value.get(`${name}.${customerGroup}`) : undefined);
  if (direct !== undefined) {
    return label(direct);
  }
  if (name === 'supplierId') {
    return t('importExport.fields.supplier.label');
  }
  if (name.startsWith('prices.') || name.startsWith('mainVariant.')) {
    return t('importExport.fields.price.label', { group: '' }).trim();
  }
  return te(`massEdit.fields.${name}`) ? t(`massEdit.fields.${name}`) : name;
}
function reasonText(code: string): string {
  if (te(`importExport.codes.${code}`)) {
    return t(`importExport.codes.${code}`);
  }
  return te(`massEdit.errors.${code}`) ? t(`massEdit.errors.${code}`) : code;
}
function changeText(change: ImportRowChange): string {
  return t('importExport.rows.change', {
    field: fieldTitle(change.field, change.customerGroup),
    before: formatValue(change.before, locale.value, t('importExport.yes'), t('importExport.no')),
    after: formatValue(change.after, locale.value, t('importExport.yes'), t('importExport.no')),
  });
}

function mappingProblems(e: ApiError): string {
  return (e.problem.errors ?? []).map((item) => {
    const field = item.field.startsWith('mapping.') ? item.field.slice(8) : item.field;
    return t('importExport.rows.error', { field: fieldTitle(field), reason: reasonText(item.code) });
  }).join(' ');
}

function problemText(e: unknown, fallback: string): string {
  if (e instanceof ApiError) {
    if (e.status === 403) {
      return t('importExport.forbidden');
    }
    return t('importExport.failed', { reason: e.problem.detail ?? e.problem.title });
  }
  return fallback;
}
</script>

<template>
  <ShellLayout>
    <h1 class="text-h4 mb-2">{{ t('importExport.heading') }}</h1>
    <p class="mb-4">{{ t('importExport.intro') }}</p>

    <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4">{{ loadError }}</v-alert>
    <template v-else-if="meta">
      <v-alert v-if="error" type="error" variant="tonal" class="mb-4" closable role="alert" @click:close="error = null">{{ error }}</v-alert>
      <v-alert v-if="notice" type="success" variant="tonal" class="mb-4" closable @click:close="notice = null">
        <span role="status">{{ notice }}</span>
      </v-alert>

      <!-- 1. File -->
      <v-card v-if="run === null" class="mb-4">
        <v-card-title><h2 class="text-h6">{{ t('importExport.file.title') }}</h2></v-card-title>
        <v-card-text>
          <div class="d-flex flex-wrap align-center ga-2">
            <v-file-input
              v-model="chosenFile"
              accept=".csv,.txt,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
              :label="t('importExport.file.input')"
              prepend-icon=""
              class="file-input"
              hide-details
            >
              <template #append>
                <ImportExportHint :label="t('importExport.file.input')" :text="fileHelp" />
              </template>
            </v-file-input>
            <v-btn color="primary" variant="flat" :loading="working === 'upload'" :disabled="selectedFile() === null" @click="upload">{{ t('importExport.file.upload') }}</v-btn>
            <v-spacer />
            <span class="text-body-2">{{ t('importExport.file.example') }}:</span>
            <v-btn :href="exampleUrl('xlsx')" variant="text" :prepend-icon="mdiDownload">XLSX</v-btn>
            <v-btn :href="exampleUrl('csv')" variant="text" :prepend-icon="mdiDownload">CSV</v-btn>
            <ImportExportHint :label="t('importExport.file.example')" :text="t('importExport.file.exampleHelp')" />
          </div>
          <div class="d-flex flex-wrap align-center ga-2 mt-4">
            <v-select
              v-model="templateId"
              :items="templates.map((item) => ({ title: item.name, value: item.id }))"
              :label="t('importExport.mapping.template')"
              :no-data-text="t('importExport.mapping.noTemplates')"
              clearable
              hide-details
              class="field-wide"
            >
              <template #append>
                <ImportExportHint :label="t('importExport.mapping.template')" :text="t('importExport.mapping.templateHelp')" />
              </template>
            </v-select>
            <v-btn v-if="templateId !== null" variant="text" color="error" :prepend-icon="mdiDelete" @click="deleteTemplate">{{ t('importExport.mapping.deleteTemplate') }}</v-btn>
          </div>
        </v-card-text>
      </v-card>

      <!-- 2. Columns and options -->
      <v-card v-if="file && run === null" class="mb-4">
        <v-card-title><h2 class="text-h6">{{ t('importExport.mapping.title') }}</h2></v-card-title>
        <v-card-text>
          <div v-if="isCsv" class="d-flex flex-wrap align-center ga-2 mb-4">
            <v-select v-model="options.delimiter" :items="delimiterChoices" :label="t('importExport.csv.delimiter')" hide-details class="field">
              <template #append><ImportExportHint :label="t('importExport.csv.delimiter')" :text="t('importExport.csv.delimiterHelp')" /></template>
            </v-select>
            <v-select v-model="options.encoding" :items="meta.encodings" :label="t('importExport.csv.encoding')" hide-details class="field">
              <template #append><ImportExportHint :label="t('importExport.csv.encoding')" :text="t('importExport.csv.encodingHelp')" /></template>
            </v-select>
            <v-btn variant="tonal" :loading="working === 'upload'" @click="reread">{{ t('importExport.csv.reread') }}</v-btn>
          </div>

          <p class="mb-2">{{ t('importExport.mapping.intro') }}</p>
          <v-table density="compact" class="mb-2">
            <thead>
              <tr>
                <th scope="col">{{ t('importExport.mapping.column') }}</th>
                <th scope="col">{{ t('importExport.mapping.sample') }}</th>
                <th scope="col">{{ t('importExport.mapping.field') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(header, index) in file.headers" :key="`${index}-${header}`">
                <th scope="row" class="font-weight-medium">{{ header || '–' }}</th>
                <td class="text-medium-emphasis sample">{{ sampleOf(index) }}</td>
                <td class="py-1">
                  <v-select
                    v-if="header !== ''"
                    v-model="columns[header]"
                    :items="fieldChoices"
                    :aria-label="`${t('importExport.mapping.field')}: ${header}`"
                    density="compact"
                    hide-details
                    class="field-wide"
                  >
                    <template #append>
                      <ImportExportHint
                        v-if="columns[header] && fieldsByName.get(columns[header] ?? '')"
                        :label="fieldTitle(columns[header] ?? '')"
                        :text="fieldHelp(fieldsByName.get(columns[header] ?? '')!, t)"
                      />
                    </template>
                  </v-select>
                </td>
              </tr>
            </tbody>
          </v-table>
          <v-alert v-if="mappingError" type="info" variant="tonal" density="compact" class="mb-4">{{ mappingError }}</v-alert>

          <h3 class="text-subtitle-1 mb-2">{{ t('importExport.options.title') }}</h3>
          <div class="d-flex flex-wrap align-center ga-4">
            <v-checkbox v-model="options.create" :label="t('importExport.options.create')" hide-details density="compact">
              <template #append><ImportExportHint :label="t('importExport.options.create')" :text="t('importExport.options.createHelp')" /></template>
            </v-checkbox>
            <v-checkbox v-model="options.update" :label="t('importExport.options.update')" hide-details density="compact">
              <template #append><ImportExportHint :label="t('importExport.options.update')" :text="t('importExport.options.updateHelp')" /></template>
            </v-checkbox>
            <v-checkbox v-model="options.backup" :label="t('importExport.options.backup')" hide-details density="compact">
              <template #append><ImportExportHint :label="t('importExport.options.backup')" :text="t('importExport.options.backupHelp')" /></template>
            </v-checkbox>
          </div>
          <div class="d-flex flex-wrap align-center ga-2 mt-2">
            <v-select v-model="options.emptyCells" :items="emptyChoices" :label="t('importExport.options.emptyCells')" hide-details class="field">
              <template #append><ImportExportHint :label="t('importExport.options.emptyCells')" :text="t('importExport.options.emptyCellsHelp')" /></template>
            </v-select>
            <v-select v-model="options.decimal" :items="decimalChoices" :label="t('importExport.csv.decimal')" hide-details class="field">
              <template #append><ImportExportHint :label="t('importExport.csv.decimal')" :text="t('importExport.csv.decimalHelp')" /></template>
            </v-select>
          </div>

          <div class="d-flex flex-wrap align-center ga-2 mt-4">
            <v-text-field v-model="templateName" :label="t('importExport.mapping.templateName')" hide-details density="compact" maxlength="100" class="field" />
            <v-btn variant="tonal" :disabled="templateName.trim() === '' || mappingError !== null" @click="saveTemplate">
              {{ templates.some((item) => item.name === templateName.trim()) ? t('importExport.mapping.overwrite', { name: templateName.trim() }) : t('importExport.mapping.saveTemplate') }}
            </v-btn>
          </div>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn color="primary" variant="flat" :disabled="mappingError !== null" :loading="working === 'check'" @click="startCheck">{{ t('importExport.check.start') }}</v-btn>
        </v-card-actions>
      </v-card>

      <!-- 3./4. Test run, import, undo -->
      <v-card v-if="run" class="mb-4">
        <v-card-title>
          <h2 class="text-h6">{{ ['checking', 'checked'].includes(run.status) ? t('importExport.check.title') : t('importExport.run.title') }}</h2>
        </v-card-title>
        <v-card-subtitle>{{ run.file }} · {{ formatDate(run.createdAt, locale) }} · {{ run.userName }}</v-card-subtitle>
        <v-card-text>
          <p v-if="run.status === 'checking' && working === null" class="mb-2">{{ t('importExport.check.intro') }}</p>
          <p class="mb-2" role="status" aria-live="polite">{{ statusText }}</p>
          <p v-if="run.background" class="text-body-2 mb-2">{{ t('backgroundRuns.running') }}</p>
          <BackgroundRunsHint :run="run" />
          <v-progress-linear :model-value="progress" height="10" rounded color="primary" :aria-label="t('importExport.run.progress')" :indeterminate="working !== null && progress === 0" class="mb-4 mt-2" />

          <div class="d-flex flex-wrap ga-2 mb-4">
            <template v-if="['checking', 'checked'].includes(run.status)">
              <v-chip v-for="plan in (['new', 'change', 'unchanged', 'error', 'skip'] as const)" :key="plan" :color="plan === 'error' && run.plans.error > 0 ? 'error' : plan === 'new' || plan === 'change' ? 'primary' : undefined" variant="tonal">
                {{ t(`importExport.plans.${plan}`) }}: {{ run.plans[plan] }}
              </v-chip>
            </template>
            <template v-else>
              <v-chip v-for="state in (['created', 'changed', 'unchanged', 'skipped', 'failed', 'restored', 'restoreFailed'] as const)" v-show="run.counts[state] > 0" :key="state" :color="['failed', 'restoreFailed'].includes(state) ? 'error' : undefined" variant="tonal">
                {{ t(`importExport.states.${state}`) }}: {{ run.counts[state] }}
              </v-chip>
            </template>
          </div>

          <v-alert v-if="run.status === 'checked' && !hasWork(run)" type="info" variant="tonal" density="compact" class="mb-4">{{ t('importExport.run.nothing') }}</v-alert>

          <!-- Rows -->
          <h3 class="text-subtitle-1 mb-2">{{ t('importExport.rows.title') }}</h3>
          <v-chip-group v-model="rowsFilter" mandatory selected-class="text-primary" :aria-label="t('importExport.rows.filter')" class="mb-2">
            <v-chip v-for="choice in filterChoices" :key="choice.value" :value="choice.value" filter variant="outlined">
              {{ choice.title }}<template v-if="choice.count !== null"> ({{ choice.count }})</template>
            </v-chip>
          </v-chip-group>
          <v-table density="compact">
            <thead>
              <tr>
                <th scope="col">{{ t('importExport.rows.line') }}</th>
                <th scope="col">{{ t('importExport.rows.number') }}</th>
                <th scope="col">{{ t('importExport.rows.name') }}</th>
                <th scope="col">{{ t('importExport.rows.result') }}</th>
                <th scope="col">{{ t('importExport.rows.details') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="rows.length === 0"><td colspan="5">{{ t('importExport.rows.none') }}</td></tr>
              <tr v-for="row in rows" :key="row.line">
                <td>{{ row.line }}</td>
                <td>
                  {{ row.number ?? '' }}
                  <v-btn
                    v-if="row.articleId"
                    :to="{ name: 'article', params: { id: String(row.articleId) } }"
                    :icon="mdiOpenInNew"
                    :aria-label="`${t('importExport.rows.open')}: ${row.number ?? ''}`"
                    size="x-small"
                    variant="text"
                  />
                </td>
                <td>{{ row.name ?? '' }}</td>
                <td><v-chip size="small" :color="rowResult(row).color" variant="tonal">{{ rowResult(row).text }}</v-chip></td>
                <td class="py-1">
                  <div v-for="(change, index) in row.changes" :key="`c${index}`">{{ changeText(change) }}</div>
                  <div v-for="(item, index) in row.errors" :key="`e${index}`" class="text-error">{{ t('importExport.rows.error', { field: fieldTitle(item.field), reason: reasonText(item.code) }) }}</div>
                  <div v-for="(item, index) in row.warnings" :key="`w${index}`" class="text-warning">
                    {{ t('importExport.rows.error', { field: fieldTitle(item.field ?? (item.customerGroupKey ? `price.${item.customerGroupKey}` : '')), reason: reasonText(item.code) }) }}
                  </div>
                </td>
              </tr>
            </tbody>
          </v-table>
          <v-pagination v-if="rowPages > 1" v-model="rowsPage" :length="rowPages" :total-visible="7" density="compact" class="mt-2" />
        </v-card-text>
        <v-card-actions class="flex-wrap">
          <v-btn variant="text" :disabled="working !== null" @click="reset">{{ t('importExport.run.again') }}</v-btn>
          <v-spacer />
          <v-btn v-if="run.background" variant="tonal" @click="pause">{{ t('importExport.run.pause') }}</v-btn>
          <template v-else>
            <v-btn v-if="run.canCheck" color="primary" variant="tonal" @click="work('check')">{{ t('importExport.run.continue') }}</v-btn>
            <v-btn v-if="run.status === 'open' && run.canRun" color="primary" variant="tonal" @click="work('step')">{{ t('importExport.run.continue') }}</v-btn>
            <span v-if="run.canRestore" class="d-inline-flex align-center">
              <v-btn variant="tonal" @click="run.status === 'restoring' ? work('restore') : (confirmRestore = true)">{{ t('importExport.run.restore') }}</v-btn>
              <ImportExportHint :label="t('importExport.run.restore')" :text="t('importExport.run.restoreHelp')" />
            </span>
            <v-btn v-if="run.status === 'checked' && run.canRun && hasWork(run)" color="primary" variant="flat" @click="confirmImport = true">{{ t('importExport.run.start') }}</v-btn>
          </template>
        </v-card-actions>
      </v-card>

      <!-- Recent imports -->
      <v-card>
        <v-card-title><h2 class="text-h6">{{ t('importExport.runs.title') }}</h2></v-card-title>
        <v-card-text>
          <p v-if="runs.length === 0">{{ t('importExport.runs.none') }}</p>
          <v-table v-else density="compact">
            <thead>
              <tr>
                <th scope="col">{{ t('importExport.runs.date') }}</th>
                <th scope="col">{{ t('importExport.runs.file') }}</th>
                <th scope="col">{{ t('importExport.runs.user') }}</th>
                <th scope="col">{{ t('importExport.runs.status') }}</th>
                <th scope="col"><span class="d-sr-only">{{ t('importExport.runs.show') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in runs" :key="item.id">
                <td>{{ formatDate(item.createdAt, locale) }}</td>
                <td>{{ item.file }}</td>
                <td>{{ item.userName }}</td>
                <td>{{ t(`importExport.runs.statuses.${item.status}`) }}</td>
                <td class="text-right">
                  <v-btn size="small" variant="text" :disabled="working !== null" @click="openRun(item)">{{ t('importExport.runs.show') }}</v-btn>
                  <v-btn size="small" variant="text" color="error" :icon="mdiDelete" :aria-label="`${t('importExport.runs.delete')}: ${item.file}`" :disabled="working !== null" @click="deleteRunId = item.id" />
                </td>
              </tr>
            </tbody>
          </v-table>
        </v-card-text>
      </v-card>
    </template>

    <v-dialog v-model="confirmImport" max-width="520">
      <v-card v-if="run" :title="t('importExport.run.confirmTitle')">
        <v-card-text>
          <p class="mb-2">{{ t('importExport.run.confirmText', { new: run.plans.new, change: run.plans.change }) }}</p>
          <p>{{ run.options.backup === false ? t('importExport.run.confirmNoBackup') : t('importExport.run.confirmBackup') }}</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="confirmImport = false">{{ t('importExport.cancel') }}</v-btn>
          <v-btn color="primary" variant="flat" @click="runImport">{{ t('importExport.run.start') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="confirmRestore" max-width="520">
      <v-card :title="t('importExport.run.restore')">
        <v-card-text>
          <p class="mb-2">{{ t('importExport.run.restoreConfirm') }}</p>
          <p>{{ t('importExport.run.restoreHelp') }}</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="confirmRestore = false">{{ t('importExport.cancel') }}</v-btn>
          <v-btn color="primary" variant="flat" @click="restore">{{ t('importExport.run.restore') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog :model-value="deleteRunId !== null" max-width="520" @update:model-value="(value: boolean) => { if (!value) deleteRunId = null; }">
      <v-card :title="t('importExport.runs.delete')">
        <v-card-text>{{ t('importExport.runs.deleteConfirm') }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="deleteRunId = null">{{ t('importExport.cancel') }}</v-btn>
          <v-btn color="error" variant="flat" @click="deleteRun">{{ t('importExport.runs.delete') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </ShellLayout>
</template>

<style scoped>
.file-input {
  min-width: 280px;
  max-width: 480px;
}
.field {
  min-width: 200px;
  max-width: 280px;
}
.field-wide {
  min-width: 240px;
  max-width: 360px;
}
.sample {
  max-width: 320px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
