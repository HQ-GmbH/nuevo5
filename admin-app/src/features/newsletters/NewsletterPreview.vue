<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The newsletter as recipients get it, with invented data. Also with input that is not saved yet; nothing is saved for it.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { NewsletterPreview } from '../../api/types/newsletters';
import SandboxPreview from '../../components/SandboxPreview.vue';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import type { NewsletterBody } from './newsletters';
import TextError from './TextError.vue';

const PAUSE_MS = 700;

const props = defineProps<{
  /** null for a new newsletter */
  newsletterId: number | null;
  /** Fields that are not saved yet */
  values: NewsletterBody;
  /** Shown with the stored fields only: without the right to write there is nothing else */
  readonly: boolean;
}>();
const { t } = useI18n();
const session = useSessionStore();

const preview = ref<NewsletterPreview | null>(null);
/** Last one without a mistake */
const shown = ref<NewsletterPreview | null>(null);
const problem = ref<string | null>(null);
const loading = ref(false);
const kind = ref<'html' | 'text'>('html');
const text = computed(() => kind.value === 'text' || shown.value?.html === null);
let request = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

async function load(): Promise<void> {
  clearTimeout(timer);
  const current = ++request;
  loading.value = true;
  problem.value = null;
  try {
    const answer = props.readonly
      ? await session.api().get<NewsletterPreview>(`/newsletters/${props.newsletterId}/preview`)
      : await session.api().post<NewsletterPreview>('/newsletters/preview', { id: props.newsletterId, values: props.values });
    if (current !== request) {
      return;
    }
    preview.value = answer;
    if (answer.error === null) {
      shown.value = answer;
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (current === request) {
      problem.value = t(problemKey(error.problem));
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

watch(() => JSON.stringify([props.newsletterId, props.values]), () => {
  clearTimeout(timer);
  timer = setTimeout(() => void load(), PAUSE_MS);
});
void load();
onBeforeUnmount(() => {
  request += 1;
  clearTimeout(timer);
});
</script>

<template>
  <div class="d-flex flex-wrap align-center ga-3 mb-3">
    <v-btn-toggle v-if="shown && shown.html !== null" v-model="kind" mandatory density="compact" variant="outlined" :aria-label="t('newsletters.preview.kind')">
      <v-btn value="html">{{ t('newsletters.preview.html') }}</v-btn>
      <v-btn value="text">{{ t('newsletters.preview.text') }}</v-btn>
    </v-btn-toggle>
    <span class="text-body-2">{{ t('newsletters.preview.sample') }}</span>
  </div>
  <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mb-3" role="alert">
    {{ problem }}
    <v-btn size="small" variant="text" @click="load">{{ t('newsletters.preview.retry') }}</v-btn>
  </v-alert>
  <TextError v-if="preview?.error" :error="preview.error" class="mb-3" />
  <v-alert v-if="preview && preview.hiddenSettings.length > 0" type="info" variant="tonal" density="compact" class="mb-3">{{ t('newsletters.preview.hidden', { names: preview.hiddenSettings.join(', ') }) }}</v-alert>
  <div class="progress"><v-progress-linear v-if="loading" indeterminate :aria-label="t('newsletters.preview.loading')" /></div>
  <div v-if="shown" :class="{ outdated: preview?.error }">
    <dl class="head mb-3">
      <dt>{{ t('newsletters.preview.from') }}</dt>
      <dd>{{ shown.fromName }} &lt;{{ shown.fromMail }}&gt;</dd>
      <dt>{{ t('newsletters.field.subject') }}</dt>
      <dd class="font-weight-medium">{{ shown.subject }}</dd>
    </dl>
    <pre v-if="text" class="plain" tabindex="0" role="region" :aria-label="t('newsletters.preview.frame')">{{ shown.text }}</pre>
    <SandboxPreview v-else :html="shown.html ?? ''" :title="t('newsletters.preview.frame')" :height="620" />
  </div>
</template>

<style scoped>
.progress {
  height: 4px;
}
.outdated {
  opacity: 0.6;
}
.head {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
}
.head dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.plain {
  max-height: 620px;
  overflow: auto;
  padding: 16px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 0.8125rem;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
