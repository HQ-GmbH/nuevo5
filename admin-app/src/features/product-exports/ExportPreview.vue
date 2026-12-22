<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Start of the file with a few articles, also of changes that are not saved (POST /v1/product-exports/{id}/preview).
// It saves nothing and does not touch the file of the portals.
import { mdiEyeOutline } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type FieldError, type TemplateError } from '../../api/client';
import type { ProductExportPreview } from '../../api/types/product-exports';
import { problemKey } from '../../composables/useSave';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import ExportProblem from './ExportProblem.vue';
import { type ExportBody, previewRows, unevenRows, visibleSpaces } from './productExports';

const props = defineProps<{
  /** null: not saved yet */
  id: number | null;
  /** Changes that are not saved */
  body: ExportBody;
  formatId: number;
}>();
const emit = defineEmits<{ show: [error: TemplateError]; invalid: [errors: FieldError[]] }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const busy = ref(false);
const preview = ref<ProductExportPreview | null>(null);
const failure = ref<string | null>(null);
const view = ref<'table' | 'text'>('table');
const signs = ref(false);
/** The input has changed since */
const outdated = ref(false);
watch(() => JSON.stringify(props.body), () => {
  outdated.value = preview.value !== null;
});
watch(() => props.id, (id, before) => {
  if (before !== null) {
    preview.value = null;
  }
});

const rows = computed(() => (preview.value?.output ? previewRows(preview.value.output, props.formatId) : null));
const uneven = computed(() => {
  const found = unevenRows(rows.value ?? []);

  // the last row can be cut off
  return preview.value?.truncated ? found.filter((row) => row !== rows.value?.length) : found;
});

async function run(): Promise<void> {
  const { id } = props;
  busy.value = true;
  failure.value = null;
  try {
    const answer = await session.api().post<ProductExportPreview>(id === null ? '/product-exports/preview' : `/product-exports/${id}/preview`, props.body);
    if (id === props.id) {
      preview.value = answer;
      outdated.value = false;
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    preview.value = null;
    emit('invalid', error.problem.errors ?? []);
    failure.value = t(error.problem.status === 422 ? 'productExports.preview.invalid' : problemKey(error.problem));
  } finally {
    busy.value = false;
  }
}
defineExpose({ run });
</script>

<template>
  <p class="mb-3">{{ t('productExports.preview.intro') }}</p>
  <v-btn variant="tonal" :prepend-icon="mdiEyeOutline" :loading="busy" @click="run">{{ t(preview ? 'productExports.preview.again' : 'productExports.preview.run') }}</v-btn>
  <v-alert v-if="failure" type="error" variant="tonal" density="compact" role="alert" class="mt-3">{{ failure }}</v-alert>
  <template v-if="preview">
    <ExportProblem v-if="preview.reason" :reason="preview.reason" :template-error="preview.templateError" :sql-problem="preview.sqlProblem" @show="emit('show', $event)" />
    <template v-else-if="preview.output !== null">
      <p role="status" class="mt-3">
        {{ preview.articles === 0 ? t('productExports.preview.none') : t('productExports.preview.articles', { n: formatNumber(preview.articles, 0, locale) }, preview.articles) }}
        <template v-if="preview.limited">{{ t('productExports.preview.limited') }}</template>
      </p>
      <v-alert v-if="outdated" type="info" variant="tonal" density="compact" class="mt-2">{{ t('productExports.preview.outdated') }}</v-alert>
      <v-alert v-if="preview.truncated" type="info" variant="tonal" density="compact" class="mt-2">{{ t('productExports.preview.truncated') }}</v-alert>
      <v-alert v-if="uneven.length > 0" type="warning" variant="tonal" density="compact" class="mt-2">{{ t('productExports.preview.uneven', { rows: uneven.slice(0, 10).join(', ') }) }}</v-alert>
      <v-alert v-if="preview.hiddenSettings.length > 0" type="info" variant="tonal" density="compact" class="mt-2">{{ t('productExports.preview.hidden', { names: preview.hiddenSettings.join(', ') }) }}</v-alert>
      <div class="d-flex flex-wrap align-center ga-4 my-3">
        <v-btn-toggle v-if="rows" v-model="view" mandatory density="compact" variant="outlined" :aria-label="t('productExports.preview.view')">
          <v-btn value="table">{{ t('productExports.preview.table') }}</v-btn>
          <v-btn value="text">{{ t('productExports.preview.text') }}</v-btn>
        </v-btn-toggle>
        <v-checkbox v-if="!rows || view === 'text'" v-model="signs" density="compact" hide-details :label="t('productExports.preview.signs')" />
      </div>
      <div v-if="rows && view === 'table'" class="output" tabindex="0" role="region" :aria-label="t('productExports.preview.title')">
        <table>
          <thead v-if="rows[0]"><tr><th v-for="(cell, index) in rows[0]" :key="index" scope="col">{{ cell }}</th></tr></thead>
          <tbody><tr v-for="(row, index) in rows.slice(1)" :key="index"><td v-for="(cell, column) in row" :key="column">{{ cell }}</td></tr></tbody>
        </table>
      </div>
      <pre v-else class="output" tabindex="0" role="region" :aria-label="t('productExports.preview.title')">{{ signs ? visibleSpaces(preview.output) : preview.output }}</pre>
    </template>
  </template>
</template>

<style scoped>
.output {
  max-height: 480px;
  margin: 0;
  overflow: auto;
  border: 1px solid rgb(var(--v-border-color));
  border-radius: 4px;
  font-size: 0.875rem;
}
pre.output {
  padding: 12px;
  font-family: monospace;
}
.output table {
  border-collapse: collapse;
}
.output th,
.output td {
  max-width: 320px;
  padding: 6px 10px;
  overflow-wrap: anywhere;
  border-bottom: 1px solid rgb(var(--v-border-color));
  text-align: left;
  vertical-align: top;
}
</style>
