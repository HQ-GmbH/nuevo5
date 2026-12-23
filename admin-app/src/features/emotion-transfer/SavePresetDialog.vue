<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Saves a shopping world as a new preset or over an own one; without a shopping world: name, text and picture of a preset.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { EmotionPreset, EmotionPresetDetail, PresetSource } from '../../api/types/emotion-transfer';
import MediaField from '../../components/MediaField.vue';
import { useDialogClose } from '../../composables/useDialogClose';
import { focusFirstError, focusIfLost, returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { transferProblem } from './transfer';

const props = defineProps<{
  /** Name of the shopping world */
  name?: string;
  /** Current state of the shopping world, asked for when saving */
  source?: () => PresetSource;
  /** Preset whose texts and picture are changed */
  preset?: EmotionPreset | null;
}>();
const open = defineModel<boolean>('open', { required: true });
returnFocus(open);
const emit = defineEmits<{ saved: [preset: EmotionPresetDetail] }>();
const { t } = useI18n();
const session = useSessionStore();
const id = useId();
const content = (): HTMLElement | null => document.getElementById(`${id}-content`);

const mode = ref<'new' | 'overwrite'>('new');
const own = ref<EmotionPreset[]>([]);
const chosen = ref<number | null>(null);
/** Preset to be changed, with the value for the comparison */
const stored = ref<EmotionPresetDetail | null>(null);
const label = ref('');
const description = ref('');
const thumbnail = ref<string | null>(null);
const labelError = ref('');
const chosenError = ref('');
const problem = ref<string | null>(null);
const conflict = ref(false);
const busy = ref(false);

const editing = computed(() => props.source === undefined);
const canOverwrite = computed(() => session.can('emotion', 'update') && own.value.length > 0);
const title = computed(() => (editing.value ? t('emotionTransfer.save.edit', { name: props.preset?.label ?? '' }) : t('emotionTransfer.save.title', { name: props.name ?? '' })));

function show(error: unknown): void {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  const { errors = [], status, code } = error.problem;
  conflict.value = status === 409 && code === undefined;
  const wrong = errors.find(({ field }) => field === 'label');
  labelError.value = wrong === undefined ? '' : t(wrong.code === 'exists' ? 'emotionTransfer.save.exists' : wrong.code === 'required' ? 'emotionTransfer.save.nameRequired' : 'emotionTransfer.save.nameInvalid');
  problem.value = conflict.value || wrong !== undefined ? null : errors.some(({ field }) => field.startsWith('source')) ? t('emotionTransfer.save.draftInvalid') : t(...transferProblem(error.problem));
}

async function load(presetId: number): Promise<void> {
  stored.value = null;
  try {
    const detail = await session.api().get<EmotionPresetDetail>(`/emotion-presets/${presetId}`);
    stored.value = detail;
    label.value = detail.label;
    description.value = detail.description;
    thumbnail.value = detail.thumbnailPath;
    keep();
  } catch (error) {
    show(error);
  }
}

watch(open, async (value) => {
  if (!value) {
    return;
  }
  mode.value = 'new';
  chosen.value = null;
  stored.value = null;
  labelError.value = '';
  chosenError.value = '';
  problem.value = null;
  conflict.value = false;
  label.value = props.name ?? '';
  description.value = '';
  thumbnail.value = null;
  if (props.preset) {
    await load(props.preset.id);
    return;
  }
  try {
    own.value = (await session.api().get<{ data: EmotionPreset[] }>('/emotion-presets')).data.filter(({ editable }) => editable);
  } catch {
    // only overwriting is not offered
    own.value = [];
  }
});
const { changed, close, onEscape, keep } = useDialogClose(open, () => [mode.value, chosen.value, label.value.trim(), description.value, thumbnail.value], () => busy.value);
watch(mode, (value) => {
  labelError.value = '';
  problem.value = null;
  conflict.value = false;
  if (value === 'new') {
    chosen.value = null;
    stored.value = null;
    label.value = props.name ?? '';
    description.value = '';
    thumbnail.value = null;
  }
});
watch(label, () => { labelError.value = ''; });
watch(chosen, (value) => {
  chosenError.value = '';
  if (value !== null) {
    void load(value);
  }
});

async function submit(force = false): Promise<void> {
  if (busy.value) {
    return;
  }
  const change = editing.value || mode.value === 'overwrite';
  labelError.value = label.value.trim() === '' ? t('emotionTransfer.save.nameRequired') : '';
  chosenError.value = change && stored.value === null ? t('emotionTransfer.save.chooseRequired') : '';
  if (labelError.value !== '' || chosenError.value !== '') {
    void focusFirstError(content);
    return;
  }
  busy.value = true;
  problem.value = null;
  // A picture of a plugin has no path in the media manager: it is only sent if it was changed
  const picture = stored.value !== null && thumbnail.value === stored.value.thumbnailPath ? {} : { thumbnail: thumbnail.value };
  const body = { label: label.value.trim(), description: description.value, ...picture, ...(props.source === undefined ? {} : { source: props.source() }) };
  try {
    const saved = stored.value !== null && change
      ? await session.api().put<EmotionPresetDetail>(`/emotion-presets/${stored.value.id}`, { ...body, changed: stored.value.changed, ...(force ? { force: true } : {}) })
      : await session.api().post<EmotionPresetDetail>('/emotion-presets', body);
    open.value = false;
    emit('saved', saved);
  } catch (error) {
    show(error);
  } finally {
    busy.value = false;
  }
  if (labelError.value !== '') {
    void focusFirstError(content);
  }
}

/** The button that asked for it is gone afterwards */
async function reload(): Promise<void> {
  conflict.value = false;
  if (stored.value !== null) {
    await load(stored.value.id);
    await focusIfLost(() => content()?.querySelector<HTMLElement>('input'));
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="600" scrollable :persistent="changed" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => value || close()" @keydown.esc="onEscape">
    <v-card tag="form" novalidate @submit.prevent="submit()">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ title }}</v-card-title>
      <v-card-text :id="`${id}-content`">
        <template v-if="!editing && canOverwrite">
          <v-radio-group v-model="mode" :label="t('emotionTransfer.save.mode')" :disabled="busy" hide-details class="mb-3">
            <v-radio value="new" :label="t('emotionTransfer.save.new')" />
            <v-radio value="overwrite" :label="t('emotionTransfer.save.overwrite')" />
          </v-radio-group>
          <v-select
            v-if="mode === 'overwrite'"
            v-model="chosen"
            :items="own"
            item-title="label"
            item-value="id"
            :label="t('emotionTransfer.save.choose')"
            :disabled="busy"
            :error-messages="chosenError ? [chosenError] : []"
            class="mb-2"
          />
        </template>
        <v-text-field v-model="label" :label="t('emotionTransfer.save.name')" maxlength="255" required :disabled="busy" :error-messages="labelError ? [labelError] : []" class="mb-2" />
        <v-textarea v-model="description" :label="t('emotionTransfer.save.description')" rows="2" auto-grow maxlength="10000" :disabled="busy" class="mb-2" />
        <MediaField
          :model-value="thumbnail"
          :label="t('emotionTransfer.save.picture')"
          accept="image"
          store="path"
          :disabled="busy"
          @update:model-value="(value) => { thumbnail = typeof value === 'string' && value !== '' ? value : null; }"
        />
        <p v-if="!editing" class="mt-4">{{ t('emotionTransfer.save.note') }}</p>
        <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mt-4" role="alert">
          <p>{{ t('emotionTransfer.save.conflict') }}</p>
          <div class="d-flex flex-wrap ga-2 mt-3">
            <v-btn variant="outlined" @click="reload">{{ t('save.reload') }}</v-btn>
            <v-btn variant="text" @click="submit(true)">{{ t('save.force') }}</v-btn>
          </div>
        </v-alert>
        <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mt-4" role="alert">{{ problem }}</v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="busy" @click="close">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" color="primary" variant="flat" :loading="busy">{{ t(editing ? 'emotionTransfer.save.saveTexts' : 'emotionTransfer.save.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
