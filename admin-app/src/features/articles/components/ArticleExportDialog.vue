<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Export of the chosen rows or all hits of the article overview as CSV or XLSX (docs/ROADMAP.md, "Import und
// Export von Artikeln"): format, columns, then the server collects the rows in steps and writes the file.
import { mdiDownload } from '@mdi/js';
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import type { MassEditSource } from '../articleMassEdit';
import {
  delimiterTitle,
  exportProgress,
  fieldHelp,
  fieldLabel,
  GROUP_ORDER,
  type ExportOptions,
  type ExportRun,
  type ImportExportField,
  type ImportExportFieldsResponse,
} from '../../article-import/articleImportExport';
import { apiUrl, type AdminConfig } from '../../../config';
import { useSessionStore } from '../../../stores/session';
import ImportExportHint from '../../article-import/ImportExportHint.vue';
import BackgroundRunsHint from '../../../components/BackgroundRunsHint.vue';
import { sleep, watchRun } from '../../../backgroundRuns';

const props = defineProps<{
  /** Rows to export; null while the dialog is closed */
  source: MassEditSource | null;
  /** E.g. "3 chosen rows" or "all 120 hits" */
  sourceLabel: string;
}>();
const open = defineModel<boolean>({ default: false });

const { t, locale } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const meta = ref<ImportExportFieldsResponse | null>(null);
const options = ref<ExportOptions>({ format: 'xlsx', delimiter: ';', encoding: 'UTF-8', decimal: ',' });
const chosen = ref<string[]>([]);
const run = ref<ExportRun | null>(null);
const working = ref(false);
const stopRequested = ref(false);
const error = ref<string | null>(null);

const fields = computed(() => (meta.value?.fields ?? []).filter((field) => field.group !== 'key'));
const groups = computed(() => GROUP_ORDER.map((group) => ({ group, fields: fields.value.filter((field) => field.group === group) })).filter((entry) => entry.fields.length > 0));
const standard = computed(() => fields.value.filter((field) => field.group !== 'attribute').map((field) => field.name));
const progress = computed(() => (run.value === null ? 0 : exportProgress(run.value)));
const downloadUrl = computed(() => (run.value?.fileReady ? apiUrl(config, `/articles/export/runs/${run.value.id}/download`) : ''));
const delimiterChoices = computed(() => (meta.value?.delimiters ?? [';', ',', '\t', '|']).map((value) => ({ title: delimiterTitle(value, t), value })));
const decimalChoices = computed(() => [{ title: t('importExport.decimals.comma'), value: ',' }, { title: t('importExport.decimals.point'), value: '.' }]);
const label = (field: ImportExportField): string => fieldLabel(field, t);

watch(open, async (value) => {
  if (!value) {
    stopRequested.value = true;
    void cancelUnfinished();
    return;
  }
  run.value = null;
  error.value = null;
  if (meta.value === null) {
    try {
      meta.value = await session.api().get<ImportExportFieldsResponse>('/articles/import-export/fields');
      options.value = { ...meta.value.exportOptions, format: 'xlsx' };
      chosen.value = [...standard.value];
    } catch (e) {
      error.value = problemText(e);
    }
  }
});
onBeforeUnmount(() => {
  stopRequested.value = true;
});

async function start(): Promise<void> {
  if (props.source === null || working.value) {
    return;
  }
  working.value = true;
  stopRequested.value = false;
  error.value = null;
  try {
    // Without a chosen column the file has the article numbers only
    const body = { ...props.source, fields: chosen.value.length > 0 ? chosen.value : ['number'], options: options.value };
    run.value = await session.api().post<ExportRun>('/articles/export/runs', { ...body, background: true });
    // The server writes the file in the background; the dialog shows the progress
    run.value = await watchRun(
      run.value,
      (current) => session.api().get<ExportRun>(`/articles/export/runs/${current.id}`),
      (current) => {
        run.value = current;
      },
      (current) => current.status !== 'open',
      () => stopRequested.value,
    );
  } catch (e) {
    error.value = problemText(e);
  } finally {
    working.value = false;
  }
}

/** Closing the dialog before the file is ready cancels the export (deletes the run). */
async function cancelUnfinished(): Promise<void> {
  const current = run.value;
  if (current === null || current.status !== 'open') {
    return;
  }
  for (let attempt = 0; attempt < 3; attempt++) {
    try {
      await session.api().delete(`/articles/export/runs/${current.id}`);
      return;
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 409)) {
        return;
      }
      // The worker is writing a step: take the run out of the background and try again
      await session.api().post(`/articles/export/runs/${current.id}/pause`, {}).catch(() => undefined);
      await sleep(1000);
    }
  }
}

function problemText(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.status === 403) {
      return t('importExport.forbidden');
    }
    if (e.problem.code === 'too_many') {
      return t('importExport.export.tooMany', { limit: new Intl.NumberFormat(locale.value).format(meta.value?.limits.maxExportRows ?? 0) });
    }
    if (e.problem.code === 'no_rows') {
      return t('importExport.export.noRows');
    }
    return t('importExport.failed', { reason: e.problem.detail ?? e.problem.title });
  }
  return t('importExport.loadFailed');
}
</script>

<template>
  <v-dialog v-model="open" max-width="900" scrollable>
    <v-card :title="t('importExport.export.title')">
      <v-card-subtitle>{{ t('importExport.export.source', { label: sourceLabel }) }}</v-card-subtitle>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" class="mb-4" role="alert">{{ error }}</v-alert>
        <template v-if="meta && run === null">
          <div class="d-flex flex-wrap align-center ga-2 mb-4">
            <v-select
              v-model="options.format"
              :items="[{ title: 'Excel (XLSX)', value: 'xlsx' }, { title: 'CSV', value: 'csv' }]"
              :label="t('importExport.export.format')"
              hide-details
              class="field"
            >
              <template #append><ImportExportHint :label="t('importExport.export.format')" :text="t('importExport.export.formatHelp')" /></template>
            </v-select>
            <template v-if="options.format === 'csv'">
              <v-select v-model="options.delimiter" :items="delimiterChoices" :label="t('importExport.csv.delimiter')" hide-details class="field" />
              <v-select v-model="options.encoding" :items="meta.encodings" :label="t('importExport.csv.encoding')" hide-details class="field">
                <template #append><ImportExportHint :label="t('importExport.csv.encoding')" :text="t('importExport.csv.encodingHelp')" /></template>
              </v-select>
              <v-select v-model="options.decimal" :items="decimalChoices" :label="t('importExport.csv.decimal')" hide-details class="field" />
            </template>
          </div>

          <div class="d-flex flex-wrap align-center ga-2 mb-2">
            <h3 class="text-subtitle-1">{{ t('importExport.export.fields') }}</h3>
            <ImportExportHint :label="t('importExport.export.fields')" :text="t('importExport.export.fieldsHelp')" />
            <v-spacer />
            <v-btn size="small" variant="text" @click="chosen = [...standard]">{{ t('importExport.export.standard') }}</v-btn>
            <v-btn size="small" variant="text" @click="chosen = fields.map((field) => field.name)">{{ t('importExport.export.allFields') }}</v-btn>
            <v-btn size="small" variant="text" @click="chosen = []">{{ t('importExport.export.none') }}</v-btn>
          </div>
          <fieldset v-for="entry in groups" :key="entry.group" class="group mb-2">
            <legend class="text-subtitle-2">{{ t(`importExport.groups.${entry.group}`) }}</legend>
            <div class="field-grid">
              <div v-for="field in entry.fields" :key="field.name" class="d-flex align-center">
                <v-checkbox v-model="chosen" :value="field.name" :label="label(field)" density="compact" hide-details />
                <ImportExportHint :label="label(field)" :text="fieldHelp(field, t)" />
              </div>
            </div>
          </fieldset>
        </template>

        <template v-if="run">
          <p class="mb-2" role="status" aria-live="polite">
            {{ run.status === 'done' ? t('importExport.export.done', { total: run.total }) : t('importExport.export.running', { done: run.done, total: run.total }) }}
          </p>
          <v-progress-linear :model-value="progress" height="10" rounded color="primary" :aria-label="t('importExport.run.progress')" :indeterminate="working && progress === 0" class="mb-4" />
          <BackgroundRunsHint :run="run" />
          <template v-if="run.fileReady">
            <v-btn :href="downloadUrl" color="primary" variant="flat" :prepend-icon="mdiDownload">{{ t('importExport.export.download') }}</v-btn>
            <p class="text-body-2 mt-2">{{ t('importExport.export.kept') }}</p>
          </template>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="open = false">{{ run?.fileReady ? t('importExport.export.close') : t('importExport.cancel') }}</v-btn>
        <v-btn v-if="run === null" color="primary" variant="flat" :loading="working" :disabled="meta === null || source === null" @click="start">{{ t('importExport.export.start') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.field {
  min-width: 180px;
  max-width: 260px;
}
.group {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  padding: 4px 12px 8px;
}
.field-grid {
  display: grid;
  gap: 0 16px;
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
}
</style>
