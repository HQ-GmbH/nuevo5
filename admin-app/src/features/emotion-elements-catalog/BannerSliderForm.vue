<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Form of the banner slider: pictures in their order, each with texts and a link, and how they move.
import { computed, defineAsyncComponent, nextTick, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldValue, Medium } from '../../api/types/common';
import ConfigForm from '../../components/ConfigForm.vue';
import MediaPreview from '../../components/MediaPreview.vue';
import SortableList from '../../components/SortableList.vue';
import { focusAfterRemoval } from '../../focus';
import { initialMedia } from '../emotion-designer/media';
import type { EmotionFormProps } from '../emotion-designer/registry';
import type { ElementValue, JsonRow } from '../emotion-designer/types';
import { linkError } from './bannerLinks';
import { addSlides, isPicture, numberSlides, readSlides, repeatedSlides, slideText } from './bannerSlides';
import { configFields, furtherFields } from './formFields';
import LinkField from './LinkField.vue';
import { useBannerMedia } from './useBannerMedia';

const MediaPicker = defineAsyncComponent(() => import('../../components/MediaPicker.vue'));

const MOVEMENT = ['banner_slider_arrows', 'banner_slider_numbers', 'banner_slider_rotation', 'banner_slider_rotatespeed', 'banner_slider_scrollspeed'];
const MAX = 100;

const props = defineProps<EmotionFormProps>();
const emit = defineEmits<{ 'update:modelValue': [values: Record<string, ElementValue>] }>();
const { t, te } = useI18n();
const id = useId();
const root = ref<HTMLElement | null>(null);

function change(changes: Record<string, ElementValue>): void {
  emit('update:modelValue', { ...props.modelValue, ...changes });
}

const titleField = computed(() => configFields(props.fields, ['banner_slider_title'], props.modelValue));
const movement = computed(() => configFields(props.fields, MOVEMENT, props.modelValue));
const further = computed(() => furtherFields(props.fields, ['banner_slider_title', 'banner_slider', ...MOVEMENT], props.modelValue));
const field = computed(() => props.fields.find(({ name }) => name === 'banner_slider'));
const editable = computed(() => !props.readonly && field.value?.readOnly !== true);
const slides = computed(() => ('banner_slider' in props.modelValue ? readSlides(props.modelValue.banner_slider ?? []) : null));

/** Keys for the page: a slide keeps its key while its texts change, so the focus stays */
interface Entry { key: number; row: JsonRow }
let nextKey = 0;
const entries = shallowRef<readonly Entry[]>([]);
watch(slides, (rows) => {
  const old = entries.value;
  const used = new Set<number>();
  const known = (rows ?? []).map((row) => {
    const entry = old.find((candidate) => candidate.row === row && !used.has(candidate.key));
    if (entry !== undefined) {
      used.add(entry.key);
    }
    return entry;
  });
  entries.value = (rows ?? []).map((row, index) => {
    if (known[index] !== undefined) {
      return known[index];
    }
    // changed in place
    const before = old.length === rows?.length ? old[index] : undefined;
    const key = before !== undefined && !used.has(before.key) ? before.key : nextKey++;
    used.add(key);
    return { key, row };
  });
}, { immediate: true, flush: 'sync' });

function set(next: readonly Entry[]): void {
  const rows = numberSlides(next.map(({ row }) => row));
  entries.value = next.map(({ key }, index) => ({ key, row: rows[index] ?? {} }));
  change({ banner_slider: rows });
}

const { mediumOf, learn } = useBannerMedia(() => entries.value.map(({ row }) => slideText(row, 'path')), () => props.media);

const NOTHING = { type: 'UNKNOWN', path: null, previewPath: null };
function nameOf({ row }: Entry): string {
  const path = slideText(row, 'path');
  const medium = mediumOf(path);
  const name = medium?.name || path.split('/').pop() || t('emotionBanner.slider.noFile');
  return medium === null ? t('emotionBanner.slider.missing', { name }) : name;
}
const repeated = computed(() => new Set(repeatedSlides(entries.value.map(({ row }) => row))));

// One picture

const selected = ref<number | null>(null);
const current = computed(() => entries.value.find(({ key }) => key === selected.value) ?? null);

async function edit(key: number): Promise<void> {
  selected.value = selected.value === key ? null : key;
  if (selected.value !== null) {
    await nextTick();
    root.value?.querySelector<HTMLElement>('[data-part="slide"] input:not([type="hidden"])')?.focus();
  }
}

function update(changes: JsonRow): void {
  // without numbering: only this slide changes
  const next = entries.value.map((entry) => (entry.key === selected.value ? { key: entry.key, row: { ...entry.row, ...changes } } : entry));
  entries.value = next;
  change({ banner_slider: next.map(({ row }) => row) });
}

function remove(key: number): void {
  const index = entries.value.findIndex((entry) => entry.key === key);
  if (selected.value === key) {
    selected.value = null;
  }
  set(entries.value.filter((entry) => entry.key !== key));
  message.value = t('emotionBanner.slider.removed', { n: index + 1 });
  void focusAfterRemoval(() => root.value, index);
}

// Files

const picker = ref(false);
/** The dialog is only loaded when it is needed */
const pickerUsed = ref(false);
/** Another file for the chosen slide instead of new slides */
const replacing = ref(false);
const message = ref('');
const room = computed(() => Math.max(0, MAX - entries.value.length));

function openPicker(replace: boolean): void {
  if (replace || room.value > 0) {
    replacing.value = replace;
    pickerUsed.value = true;
    picker.value = true;
  }
}

function choose(media: Medium[]): void {
  learn(media);
  const wrong = media.some((medium) => !isPicture(medium)) ? [t('emotionBanner.noPicture')] : [];
  if (replacing.value) {
    const medium = media.find(isPicture);
    const taken = medium !== undefined && entries.value.some(({ key, row }) => key !== selected.value && String(row.mediaId) === String(medium.mediaId));
    if (medium !== undefined && !taken) {
      update({ path: medium.file, mediaId: medium.mediaId });
    }
    message.value = [...wrong, ...(taken ? [t('emotionBanner.slider.twice', { names: medium.name })] : [])].join(' ');
    return;
  }
  const result = addSlides(entries.value.map(({ row }) => row), media, MAX);
  message.value = [
    ...wrong,
    ...(result.twice.length > 0 ? [t('emotionBanner.slider.twice', { names: result.twice.map(({ name }) => name).join(', ') })] : []),
    ...(result.left > 0 ? [t('emotionBanner.slider.full', { max: MAX })] : []),
  ].join(' ');
  if (result.slides.length > entries.value.length) {
    set([...entries.value, ...result.slides.slice(entries.value.length).map((row) => ({ key: nextKey++, row }))]);
  }
}

const error = computed(() => {
  const code = props.errors.banner_slider;
  return code === undefined ? null : code === 'format' ? t('emotionBanner.slider.wrongLink') : /\s/.test(code) ? code : te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid');
});
const linkOf = (row: JsonRow): string => slideText(row, 'link');
</script>

<template>
  <div ref="root">
    <ConfigForm :model-value="(modelValue as Record<string, FieldValue>)" :fields="titleField" :errors="errors" :reset="new Set()" :resettable="false" hide-inherited @update:model-value="change" />
    <section v-if="slides !== null" class="mb-6" data-field="banner_slider" :aria-labelledby="`${id}-pictures`">
      <h3 :id="`${id}-pictures`" class="mb-1">{{ t('emotionBanner.slider.pictures', { n: entries.length }) }}</h3>
      <p v-if="entries.length === 0" class="mb-2">{{ t('emotionBanner.slider.none') }}</p>
      <div v-else class="slides">
        <SortableList :items="[...entries]" item-key="key" :item-label="nameOf" :label="t('emotionBanner.slider.list')" :disabled="!editable" @update:items="set">
          <template #item="{ item, index }">
            <div class="d-flex align-center ga-3">
              <MediaPreview :medium="mediumOf(slideText(item.row, 'path')) ?? NOTHING" />
              <div>
                <div>{{ nameOf(item) }}</div>
                <div class="text-body-2 text-medium-emphasis">{{ slideText(item.row, 'altText') || t('emotionBanner.slider.noAltText') }}</div>
                <div v-if="linkOf(item.row) !== ''" class="text-body-2" :class="linkError(linkOf(item.row), 'slide') === null ? 'text-medium-emphasis' : 'text-error'">{{ linkError(linkOf(item.row), 'slide') === null ? linkOf(item.row) : t('emotionBanner.slider.checkLink', { link: linkOf(item.row) }) }}</div>
                <div v-if="repeated.has(index)" class="text-body-2">{{ t('emotionBanner.slider.repeated') }}</div>
              </div>
            </div>
          </template>
          <template #actions="{ item }">
            <v-btn size="small" variant="text" color="primary" :aria-expanded="selected === item.key" :aria-label="t(editable ? 'emotionBanner.slider.editOne' : 'emotionBanner.slider.showOne', { name: nameOf(item) })" @click="edit(item.key)">{{ t(editable ? 'emotionBanner.slider.edit' : 'emotionBanner.slider.show') }}</v-btn>
            <v-btn v-if="editable" size="small" variant="text" data-action="remove" :aria-label="t('emotionBanner.slider.removeOne', { name: nameOf(item) })" @click="remove(item.key)">{{ t('emotionBanner.slider.remove') }}</v-btn>
          </template>
        </SortableList>
      </div>

      <div v-if="current !== null" class="slide mt-3" role="group" data-part="slide" :aria-label="nameOf(current)">
        <h4 class="text-body-1 font-weight-medium mb-3">{{ nameOf(current) }}</h4>
        <v-text-field
          :model-value="slideText(current.row, 'altText')"
          :label="t('emotionBanner.slider.altText')"
          :hint="t('emotionBanner.slider.altTextHint')"
          :disabled="!editable"
          maxlength="1000"
          persistent-hint
          class="mb-3"
          @update:model-value="(value: string | null) => update({ altText: value ?? '' })"
        />
        <v-text-field
          :model-value="slideText(current.row, 'title')"
          :label="t('emotionBanner.slider.titleField')"
          :hint="t('emotionBanner.slider.titleHint')"
          :disabled="!editable"
          maxlength="1000"
          persistent-hint
          class="mb-3"
          @update:model-value="(value: string | null) => update({ title: value ?? '' })"
        />
        <LinkField :key="current.key" use="slide" :model-value="linkOf(current.row)" :invalid="error !== null" :disabled="!editable" @update:model-value="(value: string) => update({ link: value })" />
        <div class="d-flex flex-wrap ga-2 mt-3">
          <v-btn v-if="editable" size="small" variant="tonal" @click="openPicker(true)">{{ t('emotionBanner.slider.replace') }}</v-btn>
          <v-btn size="small" variant="text" @click="edit(current.key)">{{ t('confirm.close') }}</v-btn>
        </div>
      </div>

      <v-btn v-if="editable" class="mt-3" variant="outlined" :aria-disabled="room === 0 || undefined" :class="{ 'opacity-50': room === 0 }" @click="openPicker(false)">{{ t('emotionBanner.slider.add') }}</v-btn>
      <p v-if="room === 0" class="text-body-2 mt-1">{{ t('emotionBanner.slider.full', { max: MAX }) }}</p>
      <p v-if="error" class="text-body-2 text-error mt-1" role="alert">{{ error }}</p>
      <p class="text-body-2 mt-1" role="status">{{ message }}</p>
    </section>
    <ConfigForm :model-value="(modelValue as Record<string, FieldValue>)" :fields="movement" :errors="errors" :reset="new Set()" :resettable="false" hide-inherited @update:model-value="change" />
    <ConfigForm v-if="further.length > 0" :model-value="(modelValue as Record<string, FieldValue>)" :fields="further" :errors="errors" :reset="new Set()" :resettable="false" hide-inherited :initial-media="initialMedia(further, modelValue, media)" @update:model-value="change" />
    <MediaPicker v-if="pickerUsed" v-model:open="picker" accept="any" :album-id="field?.media?.albumId ?? -3" :multiple="!replacing" :max-items="replacing ? 1 : room" @chosen="choose" />
  </div>
</template>

<style scoped>
/* the form is narrow: the buttons go below the texts */
.slides :deep(.sortable__row) {
  flex-wrap: wrap;
}
.slides :deep(.sortable__content) {
  flex-basis: calc(100% - 72px);
}
.slides :deep(.sortable__buttons) {
  flex: 1 1 100%;
}
.slide {
  padding: 12px;
  border: 1px solid rgb(var(--v-theme-primary));
  border-radius: 4px;
}
</style>
