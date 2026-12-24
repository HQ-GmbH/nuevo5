<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Page "free areas" of a shopping world: where the articles come from, how large they are, and what that looks like
// (docs/backend/emotion-autofill.md). Sends the settings only if something changed, never the elements.
import { computed, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Emotion, EmotionAutofill, EmotionComponent, EmotionFormOptions, EmotionPreview, SavedEmotion } from '../../api/types/emotions';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { focusFirstError, focusHeading } from '../../focus';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import '../emotion-designer/coreElements';
import { type Components, openEmotion } from '../emotion-designer/document';
import { emotionRegistry } from '../emotion-designer/registry';
import { type Alias, DEVICES, VIEWS } from '../emotion-designer/types';
import { EMPTY_STATE } from '../emotion-designer/useDesigner';
import { useElementTexts } from '../emotion-designer/useElementTexts';
import PreviewButton from '../emotion-preview/PreviewButton.vue';
import { usePagePreview } from '../emotion-preview/usePagePreview';
import EmotionPages from '../emotions/EmotionPages.vue';
import { pageSubtitle } from '../emotions/pageHead';
import { useSavedNote } from '../emotions/useSavedNote';
import { type AutofillEdit, autofillState, errorKey, randomSource, rowsOf, sameAutofill } from './autofill';
import AutofillForm from './AutofillForm.vue';
import AutofillPreviewGrid from './AutofillPreviewGrid.vue';
import AutofillResult from './AutofillResult.vue';
import { useGridAutofill } from './useGridAutofill';
import { useSourceNames } from './useSourceNames';

const props = defineProps<{ id: string }>();
const { t, te } = useI18n();
const session = useSessionStore();
const noteMissing = useMissingRecord();

const data = shallowRef<Emotion | null>(null);
const components = shallowRef<Components>(new Map());
const options = shallowRef<EmotionFormOptions | null>(null);
/** Only replaced as a whole, so what was sent stays as it was */
const edit = shallowRef<AutofillEdit | null>(null);
const loading = ref(false);
const loadError = ref<string | null>(null);

const readonly = computed(() => !session.can('emotion', 'update'));
const classicModule = computed(() => findMenuItemByController(session.menu, 'Emotion'));
const state = computed(() => (data.value === null ? EMPTY_STATE : openEmotion(data.value, components.value, emotionRegistry.rules)));
const stateOf = (emotion: Emotion): AutofillEdit => autofillState(emotion.autofill, emotion.settings);
const dirty = computed(() => data.value !== null && edit.value !== null && !sameAutofill(edit.value, stateOf(data.value)));
useUnsavedChanges(() => dirty.value);

const subtitle = computed(() => (data.value === null ? undefined : pageSubtitle(data.value, t)));

// Preview

const { label } = useElementTexts({ state: () => state.value, components: () => components.value, emotion: () => data.value, registry: emotionRegistry });
const names = useSourceNames(() => edit.value?.sources ?? []);
const filling = useGridAutofill({ emotion: () => data.value, state: () => state.value, components: () => components.value, autofill: () => edit.value });
const { overlays, errors: previewErrors, loading: previewLoading } = filling;
const view = ref<Alias>('xl');
const viewItems = computed(() => [...VIEWS].reverse().map((entry) => ({ value: entry, title: t(`designer.view.${entry}`) })));

// Saving

/** The form as it was sent: what is typed during the request stays */
let sent: AutofillEdit | null = null;
const { saving, conflict, errors, message, save, clear } = useSave<{ autofill: EmotionAutofill }, SavedEmotion>({
  path: () => `/emotions/${props.id}`,
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    if (answer.id !== Number(props.id)) {
      // the page shows another shopping world by now
      return;
    }
    if (sent === null || edit.value === null || sameAutofill(sent, edit.value)) {
      edit.value = stateOf(answer);
    }
    data.value = answer;
  },
});
const messages = ref<HTMLElement | null>(null);
const note = useSavedNote(messages);
const { open: noteOpen, text: noteText } = note;

const isKnown = (key: string): boolean => te(key) || te(key, 'de');
function fieldTexts(field: string): string[] {
  if (field === 'rows' && edit.value !== null && rowsOf(edit.value) === null) {
    return [t('autofill.error.rows')];
  }
  const name = ['autofill', field].join('.');

  // the preview refuses the same as saving, but earlier; until its next answer the sources may stand in other places
  return [...new Set([...errors.value, ...(previewLoading.value ? [] : previewErrors.value)].filter((error) => error.field === name).map((error) => t(errorKey(error, isKnown))))];
}
// what was refused may be right after the next input
watch(edit, () => {
  errors.value = [];
  if (message.value?.text === t('save.invalid')) {
    message.value = null;
  }
});
const form = ref<HTMLElement | null>(null);

/** What cannot be sent at all: no number of rows, or more articles of a random order */
function isUnfit(): boolean {
  return edit.value === null || rowsOf(edit.value) === null || (edit.value.loadMore && randomSource(edit.value, options.value?.sortings ?? []));
}
function refuse(): void {
  clear();
  message.value = { type: 'error', text: t('save.invalid') };
}
async function showRefusal(): Promise<void> {
  messages.value?.scrollIntoView({ block: 'nearest' });
  await focusFirstError(() => form.value);
}

const send = usePagePreview(() => props.id, () => {
  if (isUnfit()) {
    refuse();
    return null;
  }
  return dirty.value && edit.value !== null ? { autofill: { ...edit.value, rows: rowsOf(edit.value) } } : {};
}, { errors, message });
async function preview(): Promise<EmotionPreview | null> {
  note.close();
  const answer = await send();
  if (answer === null) {
    await showRefusal();
  }
  return answer;
}

async function submit(force = false): Promise<void> {
  const rows = edit.value === null ? null : rowsOf(edit.value);
  if (edit.value === null || saving.value || options.value === null) {
    return;
  }
  note.close();
  if (rows === null || isUnfit()) {
    refuse();
  } else {
    sent = edit.value;
    const { id } = props;
    const saved = await save({ autofill: { ...sent, rows } }, force);
    if (id !== props.id) {
      // the message belongs to the page that was left
      clear();
      return;
    }
    if (saved) {
      await note.show(message.value?.text ?? '');
      return;
    }
  }
  await showRefusal();
}

// Loading

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  note.close();
  data.value = null;
  edit.value = null;
  loading.value = true;
  try {
    const api = session.api();
    const [emotion, list, choices] = await Promise.all([api.get<Emotion>(`/emotions/${id}`), api.get<{ data: EmotionComponent[] }>('/emotions/components'), api.get<EmotionFormOptions>('/emotions/form-options')]);
    if (id === props.id) {
      components.value = new Map(list.data.map((component) => [component.id, component]));
      options.value = choices;
      data.value = emotion;
      edit.value = stateOf(emotion);
      view.value = [...VIEWS].reverse().find((entry) => emotion.settings.devices.includes(DEVICES[entry])) ?? 'xl';
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (id === props.id) {
      loadError.value = t(error.status === 403 ? 'emotionHints.forbidden' : problemKey(error.problem));
    }
  } finally {
    if (id === props.id) {
      loading.value = false;
    }
  }
}
watch(() => props.id, () => void load(), { immediate: true });
/** The button that asked for it is gone afterwards */
async function reload(): Promise<void> {
  await load();
  await focusHeading();
}
</script>

<template>
  <PageHeader :title="data?.settings.name || t('autofill.title')" :subtitle="subtitle" :part="data ? t('emotionHints.pages.autofill') : undefined" preview :preview-label="t('page.newView')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'emotions' }">{{ t('emotions.settings.all') }}</v-btn>
      <PreviewButton v-if="data && !readonly" :id="data.id" :key="data.id" :name="data.settings.name" :changed="dirty" :devices="data.settings.devices" :streams="data.settings.customerStreamIds.length > 0" :create="preview" :disabled="saving" />
      <v-btn v-if="data && !readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="submit()">{{ t('emotions.settings.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('emotions.settings.loading')" />

  <template v-if="data && edit && options">
    <EmotionPages :id="data.id" current="autofill" />
    <div ref="messages" class="messages">
      <SaveMessages :message="message" :conflict="conflict" @reload="reload" @force="submit(true)" />
      <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-3">{{ t('emotions.settings.readonly') }}</v-alert>
    </div>

    <div class="columns">
      <div ref="form">
        <v-form :readonly="readonly" @submit.prevent>
          <AutofillForm v-model="edit" :grid="data.settings" :devices="data.settings.devices" :has-categories="data.settings.categoryIds.length > 0" :sortings="options.sortings" :names="names" :readonly="readonly" :errors="fieldTexts" />
        </v-form>
      </div>
      <v-card tag="section">
        <v-card-title tag="h2">{{ t('autofill.preview.title') }}</v-card-title>
        <v-card-text>
          <AutofillResult :filling="filling" :settings="data.settings" :sources="edit.sources" :names="names" />
          <v-select v-model="view" :items="viewItems" :label="t('designer.view.label')" density="compact" hide-details class="mt-3 mb-3" />
          <AutofillPreviewGrid :layout="state.layout" :view="view" :overlays="overlays" :label="label" />
          <p class="text-body-2 text-medium-emphasis mt-2 mb-0">{{ [t('autofill.preview.legend'), ...(edit.active && edit.loadMore ? [t('autofill.preview.loadMore')] : [])].join(' ') }}</p>
        </v-card-text>
      </v-card>
    </div>
  </template>
  <v-snackbar v-model="noteOpen" :timeout="8000" location="bottom right">{{ noteText }}</v-snackbar>
</template>

<style scoped>
.columns {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  align-items: start;
  gap: 24px;
}
/* what covers the top of the window, for useSavedNote(): the header, the open tasks and the head of the page */
.messages {
  scroll-margin-top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 72px);
}
@media (max-width: 759.98px) {
  .messages {
    scroll-margin-top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 8px);
  }
}
</style>
