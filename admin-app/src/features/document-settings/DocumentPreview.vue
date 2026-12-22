<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The document of a shop with invented data and with changes that are not saved yet. New input is shown after a short
// pause; the last preview stays visible until then. The server saves nothing for it and takes no number.
import { mdiFilePdfBox } from '@mdi/js';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type TemplateError } from '../../api/client';
import type { DocumentPreview } from '../../api/types/document-settings';
import SandboxPreview from '../../components/SandboxPreview.vue';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { type Area, areaOf, areasOfErrors, elementOfField, pageCount, paperDocument, SHEET, type TranslationTexts } from './documentTypes';

const PAUSE_MS = 700;

const props = defineProps<{
  typeId: number;
  /** null: the default shop */
  shopId: number | null;
  /** Changes that are not saved */
  values: object;
  translation: TranslationTexts;
  /** Changes when the stored type or its translation changed */
  version: number;
  /** Gets a frame */
  area: Area;
}>();
const emit = defineEmits<{ show: [error: TemplateError] }>();
const { t } = useI18n();
const session = useSessionStore();

const preview = ref<DocumentPreview | null>(null);
const shown = ref<DocumentPreview | null>(null);
const problem = ref<string | null>(null);
const loading = ref(false);
const multiplePages = ref(false);
const downloading = ref(false);
let request = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

const unsaved = computed(() => Object.keys(props.values).length > 0 || Object.keys(props.translation).length > 0);

/** Stored state with GET (needs only reading), unsaved input with POST. */
function call(name: 'preview' | 'preview-pdf'): [method: 'GET' | 'POST', path: string, body?: object] {
  const path = `/document-types/${props.typeId}/${name}`;
  if (unsaved.value) {
    return ['POST', path, { shopId: props.shopId, multiplePages: multiplePages.value, values: props.values, translation: props.translation }];
  }
  const query = new URLSearchParams({ ...(props.shopId === null ? {} : { shopId: String(props.shopId) }), ...(multiplePages.value ? { multiplePages: '1' } : {}) }).toString();

  return ['GET', query === '' ? path : `${path}?${query}`];
}

function explain(error: unknown): string {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  const areas = error.status === 422 ? areasOfErrors(error.problem).map((name) => t(`documentTypes.area.${name}.title`)) : [];

  return areas.length > 0 ? t('documentTypes.preview.invalid', { areas: areas.join(', ') }) : t(error.problem.code === 'template_error' ? 'documentTypes.error.title' : problemKey(error.problem));
}

async function load(): Promise<void> {
  clearTimeout(timer);
  const current = ++request;
  loading.value = true;
  problem.value = null;
  try {
    const answer = await session.api().request<DocumentPreview>(...call('preview'));
    if (current !== request) {
      return;
    }
    preview.value = answer;
    if (answer.html !== null) {
      shown.value = answer;
    }
  } catch (error) {
    if (current === request) {
      problem.value = explain(error);
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

/** As a file: the page may not show PDFs in a frame (Content-Security-Policy). */
async function download(): Promise<void> {
  downloading.value = true;
  problem.value = null;
  try {
    const url = URL.createObjectURL(await session.api().download(...call('preview-pdf')));
    const link = document.createElement('a');
    link.href = url;
    link.download = t('documentTypes.preview.pdfFile');
    link.click();
    // not at once: the browser still reads the file
    setTimeout(() => URL.revokeObjectURL(url), 60_000);
  } catch (error) {
    problem.value = explain(error);
  } finally {
    downloading.value = false;
  }
}

watch(() => JSON.stringify([props.values, props.translation]), () => {
  clearTimeout(timer);
  timer = setTimeout(() => void load(), PAUSE_MS);
});
watch([() => props.version, () => props.shopId, multiplePages], () => void load());
watch(() => props.typeId, () => {
  preview.value = null;
  shown.value = null;
  void load();
}, { immediate: true });

// The sheet is as wide as the column
const stage = ref<HTMLElement | null>(null);
const width = ref(600);
let observer: ResizeObserver | null = null;
onMounted(() => {
  observer = new ResizeObserver(([entry]) => {
    // in steps, as every change loads the frame again
    width.value = Math.max(240, Math.floor((entry?.contentRect.width ?? 600) / 20) * 20);
  });
  if (stage.value) {
    observer.observe(stage.value);
  }
});
onBeforeUnmount(() => {
  request += 1;
  clearTimeout(timer);
  observer?.disconnect();
});
const zoom = computed(() => width.value / (SHEET.width + 2 * SHEET.gap + 20));
const paper = computed(() => (shown.value?.html ? paperDocument(shown.value.html, shown.value.margins, zoom.value, props.area) : ''));
const height = computed(() => Math.ceil((Math.min(2, pageCount(shown.value?.html ?? '')) * (SHEET.height + SHEET.gap) + SHEET.gap) * zoom.value) + 4);

const failed = computed(() => {
  const error = preview.value?.error;
  if (!error) {
    return null;
  }
  const element = elementOfField(error.field)?.element ?? null;
  const reason = element === null ? t('documentTypes.error.template') : t(`documentTypes.error.${error.code}`, { area: t(`documentTypes.area.${areaOf(element)}.title`) });

  return { error, element, text: [reason, ...(error.line === null ? [] : [`${t('documentTypes.error.line', { line: error.line })}.`])].join(' ') };
});
const images = (reason: 'host' | 'missing'): string => (preview.value?.unavailableImages ?? []).filter((image) => image.reason === reason).map(({ url }) => url).join(', ');
const translated = computed(() => [...new Set((preview.value?.translatedFields ?? []).map((field) => t(`documentTypes.area.${areaOf(field.replace(/_(?:Value|Style)$/, ''))}.title`)))].join(', '));
</script>

<template>
  <section aria-labelledby="document-preview" class="preview">
    <div class="d-flex flex-wrap align-center ga-2 mb-1">
      <h2 id="document-preview" class="flex-grow-1 my-0">{{ t('documentTypes.preview.title') }}</h2>
      <v-btn size="small" variant="tonal" :prepend-icon="mdiFilePdfBox" :loading="downloading" @click="download">{{ t('documentTypes.preview.pdf') }}</v-btn>
    </div>
    <p class="text-body-2 mb-1">{{ t('documentTypes.preview.sample') }} <template v-if="unsaved">{{ t('documentTypes.preview.unsaved') }}</template></p>
    <v-switch v-model="multiplePages" color="primary" density="compact" hide-details :label="t('documentTypes.preview.multiple')" />

    <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mb-3" role="alert">
      {{ problem }}
      <v-btn size="small" variant="text" @click="load">{{ t('documentTypes.preview.refresh') }}</v-btn>
    </v-alert>
    <v-alert v-if="failed" type="warning" variant="tonal" class="mb-3" role="alert" :title="t('documentTypes.error.title')">
      <p>{{ failed.text }}</p>
      <p class="text-body-2 break">{{ t('documentTypes.error.details', { message: failed.error.message }) }}</p>
      <v-btn v-if="failed.element !== null" size="small" variant="tonal" @click="emit('show', failed.error)">{{ t('documentTypes.error.show') }}</v-btn>
    </v-alert>
    <v-alert v-if="images('host') !== ''" type="warning" variant="tonal" density="compact" class="mb-3 break">{{ t('documentTypes.preview.imageHost', { urls: images('host') }) }}</v-alert>
    <v-alert v-if="images('missing') !== ''" type="warning" variant="tonal" density="compact" class="mb-3 break">{{ t('documentTypes.preview.imageMissing', { urls: images('missing') }) }}</v-alert>
    <v-alert v-if="preview && preview.hiddenSettings.length > 0" type="info" variant="tonal" density="compact" class="mb-3">{{ t('documentTypes.preview.hidden', { names: preview.hiddenSettings.join(', ') }) }}</v-alert>
    <p v-if="translated !== ''" class="text-body-2 mb-2">{{ t('documentTypes.preview.translated', { fields: translated }) }}</p>

    <div class="progress"><v-progress-linear v-if="loading" indeterminate :aria-label="t('documentTypes.preview.loading')" /></div>
    <div ref="stage" :class="{ outdated: failed !== null }">
      <SandboxPreview v-if="paper !== ''" :html="paper" :title="t('documentTypes.preview.frame')" :height="height" :devices="false" />
    </div>
    <p class="text-body-2 text-medium-emphasis mt-2">{{ t('documentTypes.preview.accuracy') }}</p>
  </section>
</template>

<style scoped>
/* next to the form it stays in view */
@media (min-width: 1280px) {
  .preview {
    position: sticky;
    top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 8px);
  }
}
.progress {
  height: 4px;
}
.outdated {
  opacity: 0.6;
}
.break {
  overflow-wrap: anywhere;
}
</style>
