<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Form of the banner: picture, text, link or clickable areas, visible part. Another picture is taken over together with
// the areas that belong to it, so it is one step to undo.
import { computed, defineAsyncComponent, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldValue, Medium } from '../../api/types/common';
import ConfigForm from '../../components/ConfigForm.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import MediaField from '../../components/MediaField.vue';
import { initialMedia } from '../emotion-designer/media';
import type { EmotionFormProps } from '../emotion-designer/registry';
import type { ElementValue } from '../emotion-designer/types';
import { adjustAreas, type BannerArea, type ImageSize, needsDecision, readAreas } from './bannerAreas';
import { isPicture, isVectorGraphic } from './bannerSlides';
import { configFields, furtherFields } from './formFields';
import LinkField from './LinkField.vue';
import { useBannerMedia } from './useBannerMedia';

const BannerAreaEditor = defineAsyncComponent(() => import('./BannerAreaEditor.vue'));

const props = defineProps<EmotionFormProps>();
const emit = defineEmits<{ 'update:modelValue': [values: Record<string, ElementValue>] }>();
const { t, te } = useI18n();

function change(changes: Record<string, ElementValue>): void {
  emit('update:modelValue', { ...props.modelValue, ...changes });
}

const fieldOf = (name: string) => props.fields.find((field) => field.name === name && name in props.modelValue);
const texts = computed(() => configFields(props.fields, ['title'], props.modelValue));
const others = computed(() => configFields(props.fields, ['banner_link_target', 'bannerPosition'], props.modelValue));
/** The title is the alternative text of the picture and the name of its link (WCAG 1.1.1, 2.4.4) */
const withoutText = computed(() => path.value !== '' && fieldOf('title') !== undefined && String(props.modelValue.title ?? '').trim() === '');
const further = computed(() => furtherFields(props.fields, ['file', 'title', 'link', 'banner_link_target', 'bannerPosition', 'bannerMapping'], props.modelValue));
const errorText = (name: string): string[] => {
  const code = props.errors[name];
  return code === undefined ? [] : [/\s/.test(code) ? code : te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid')];
};

// Picture

const file = computed(() => fieldOf('file'));
const path = computed(() => (typeof props.modelValue.file === 'string' ? props.modelValue.file : ''));
const { mediumOf, learn, srcOf, sizeOf } = useBannerMedia(() => (path.value === '' ? [] : [path.value]), () => props.media);
const medium = computed(() => mediumOf(path.value));
const initial = computed(() => (medium.value ? [medium.value] : []));
const isVector = computed(() => isVectorGraphic(path.value));
const wrongFile = ref(false);

/** Size the areas belong to while no picture is chosen */
let lastSize: Promise<ImageSize | null> = Promise.resolve(null);
/** Counts the choices: finding out a size takes time, only the last choice counts */
let picks = 0;

async function pick(items: readonly Medium[]): Promise<void> {
  const next = items[0];
  wrongFile.value = next !== undefined && !isPicture(next);
  if (wrongFile.value || next?.file === path.value) {
    return;
  }
  const turn = ++picks;
  const before = path.value === '' ? lastSize : sizeOf(medium.value);
  if (next === undefined || next.file === null) {
    lastSize = before;
    change({ file: null });
    return;
  }
  const from = await before;
  if (turn !== picks) {
    return;
  }
  learn([next]);
  const changes: Record<string, ElementValue> = { file: next.file };
  if ('bannerPosition' in props.modelValue && isVectorGraphic(next.file) !== isVector.value) {
    // The shop cannot cut vector graphics
    changes.bannerPosition = isVectorGraphic(next.file) ? '' : props.modelValue.bannerPosition === '' && isVector.value ? 'center' : props.modelValue.bannerPosition ?? null;
  }
  if (areas.value !== null && areas.value.length > 0) {
    const to = isVectorGraphic(next.file) ? null : await sizeOf(next);
    if (turn !== picks) {
      return;
    }
    if (needsDecision(areas.value, from, to)) {
      const decision = await decide(from !== null && to !== null, isVectorGraphic(next.file));
      if (decision === null) {
        return;
      }
      if (decision === 'remove') {
        changes.bannerMapping = [];
      } else if (decision === 'adjust' && from !== null && to !== null) {
        changes.bannerMapping = adjustAreas(areas.value, from, to);
      }
    }
  }
  change(changes);
}

// What happens to the areas with another picture

type Decision = 'adjust' | 'keep' | 'remove';
const deciding = ref(false);
const canAdjust = ref(false);
const reason = ref<'text' | 'textUnknown' | 'textVector'>('text');
const decision = ref<Decision>('adjust');
let resolveDecision: ((value: Decision | null) => void) | null = null;

function decide(adjustable: boolean, vector: boolean): Promise<Decision | null> {
  canAdjust.value = adjustable;
  reason.value = adjustable ? 'text' : vector ? 'textVector' : 'textUnknown';
  decision.value = adjustable ? 'adjust' : 'keep';
  deciding.value = true;
  return new Promise((resolve) => { resolveDecision = resolve; });
}

function answer(value: Decision | null): void {
  deciding.value = false;
  resolveDecision?.(value);
  resolveDecision = null;
}

// Areas

const areas = computed(() => ('bannerMapping' in props.modelValue ? readAreas(props.modelValue.bannerMapping) : null));
const editor = ref(false);
/** The editor is only loaded when it is needed */
const editorUsed = ref(false);
const editorSize = shallowRef<ImageSize | null>(null);
const opening = ref(false);

async function edit(): Promise<void> {
  opening.value = true;
  editorSize.value = await sizeOf(medium.value);
  opening.value = false;
  editorUsed.value = true;
  editor.value = true;
}

const link = computed(() => (typeof props.modelValue.link === 'string' ? props.modelValue.link : ''));
const areasHint = computed(() => (path.value === '' ? t('emotionBanner.areas.needsPicture') : isVector.value ? t('emotionBanner.areas.noVector') : t('emotionBanner.areas.hint')));
</script>

<template>
  <div>
    <div v-if="file" class="mb-4" data-field="file">
      <!-- the value only changes after the question what happens to the areas -->
      <MediaField
        :model-value="path === '' ? null : path"
        :label="file.required ? `${file.label} *` : file.label"
        :hint="file.help ?? undefined"
        :error-messages="wrongFile ? [t('emotionBanner.noPicture')] : errorText('file')"
        :disabled="file.readOnly"
        accept="any"
        :album-id="file.media?.albumId ?? null"
        store="path"
        :initial="initial"
        @update:model-value="() => undefined"
        @picked="pick"
      />
    </div>
    <ConfigForm :model-value="(modelValue as Record<string, FieldValue>)" :fields="texts" :errors="errors" :reset="new Set()" :resettable="false" hide-inherited @update:model-value="change" />
    <v-alert v-if="withoutText" type="warning" variant="tonal" density="compact" class="mb-4" data-test="banner-without-text">{{ t(link === '' ? 'emotionBanner.noText' : 'emotionBanner.noTextLink') }}</v-alert>
    <div v-if="fieldOf('link')" class="mb-4" data-field="link">
      <LinkField :model-value="link" use="banner" :invalid="errors.link !== undefined" :disabled="fieldOf('link')?.readOnly" @update:model-value="(value: string) => change({ link: value })" />
      <v-alert v-if="link !== '' && areas !== null && areas.length > 0" type="info" variant="tonal" density="compact" class="mt-2">{{ t('emotionBanner.areas.insteadOfLink') }}</v-alert>
    </div>
    <ConfigForm :model-value="(modelValue as Record<string, FieldValue>)" :fields="others" :errors="errors" :reset="new Set()" :resettable="false" hide-inherited @update:model-value="change" />
    <div v-if="areas !== null" class="mb-4" data-field="bannerMapping">
      <div class="d-flex flex-wrap ga-2">
        <v-btn variant="outlined" :loading="opening" :disabled="path === '' || isVector" @click="edit">{{ t(readonly ? 'emotionBanner.areas.show' : 'emotionBanner.areas.edit', { n: areas.length }) }}</v-btn>
        <v-btn v-if="isVector && areas.length > 0 && !readonly" variant="text" @click="change({ bannerMapping: [] })">{{ t('emotionBanner.areas.removeAll') }}</v-btn>
      </div>
      <p class="text-body-2 text-medium-emphasis mt-1">{{ areasHint }}</p>
      <p v-if="errors.bannerMapping" class="text-body-2 text-error" role="alert">{{ errors.bannerMapping === 'format' ? t('emotionBanner.areas.wrongLink') : errorText('bannerMapping')[0] }}</p>
    </div>
    <ConfigForm v-if="further.length > 0" :model-value="(modelValue as Record<string, FieldValue>)" :fields="further" :errors="errors" :reset="new Set()" :resettable="false" hide-inherited :initial-media="initialMedia(further, modelValue, media)" @update:model-value="change" />

    <BannerAreaEditor
      v-if="editorUsed && areas !== null"
      v-model:open="editor"
      :areas="areas"
      :src="srcOf(medium)"
      :size="editorSize"
      :name="medium?.name ?? path"
      :readonly="readonly"
      @apply="(next: readonly BannerArea[]) => change({ bannerMapping: next })"
    />
    <ConfirmDialog
      :open="deciding"
      :title="t('emotionBanner.change.title')"
      :text="t(`emotionBanner.change.${reason}`, areas?.length ?? 0)"
      :confirm-label="t('emotionBanner.change.confirm')"
      @update:open="(value: boolean) => { if (!value) answer(null); }"
      @confirm="answer(decision)"
    >
      <v-radio-group v-model="decision" :label="t('emotionBanner.change.label')" hide-details class="mt-3">
        <v-radio v-if="canAdjust" value="adjust" :label="t('emotionBanner.change.adjust')" />
        <v-radio value="keep" :label="t('emotionBanner.change.keep')" />
        <v-radio value="remove" :label="t('emotionBanner.change.remove')" />
      </v-radio-group>
    </ConfirmDialog>
  </div>
</template>
